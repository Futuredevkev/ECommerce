<?php

namespace Webkul\Food\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Core\Eloquent\Repository;
use Webkul\Food\Contracts\ModifierGroup;

class ModifierGroupRepository extends Repository
{
    /**
     * Specify the group contract.
     */
    public function model(): string
    {
        return ModifierGroup::class;
    }

    /**
     * Find the groups assigned to a dish.
     */
    public function forDish(int $dishId): Collection
    {
        return $this->model->newQuery()
            ->whereHas('products', fn ($products) => $products->where('products.id', $dishId))
            ->orderBy('id')
            ->get();
    }

    /**
     * The ids of the dishes offering at least one extra the given condition accepts.
     */
    public function dishesWithChoice(callable $condition): array
    {
        $groups = $this->model->newQuery()->get(['id', 'choices'])
            ->filter(fn ($group) => collect($group->choices)->contains($condition))
            ->pluck('id');

        return DB::table('food_product_modifiers')->whereIn('group_id', $groups)->distinct()->pluck('product_id')->all();
    }

    /**
     * Load the modifier groups for each distinct dish in a checkout batch.
     */
    public function forDishes(array $dishIds): Collection
    {
        $groups = collect();

        foreach (array_chunk(array_unique($dishIds), 200) as $batch) {
            $rows = $this->model->newQuery()
                ->join('food_product_modifiers as links', 'links.group_id', '=', 'food_modifier_groups.id')
                ->whereIn('links.product_id', $batch)
                ->orderBy('food_modifier_groups.id')
                ->get(['food_modifier_groups.*', 'links.product_id']);

            foreach ($rows->groupBy('product_id') as $id => $assigned) {
                $groups->put($id, $assigned->keyBy('id'));
            }
        }

        return $groups;
    }

    /**
     * List base choices that can determine which extras appear for a size.
     */
    public function baseChoices(array $ids, ?int $exceptGroup = null): Collection
    {
        return DB::table('food_base_choices')->whereIn('id', $ids)
            ->when($exceptGroup, fn ($query) => $query->where('group_id', '!=', $exceptGroup))
            ->pluck('label', 'id');
    }

    /**
     * Return a bounded page of menu references or resolve existing selections. Dishes go by their name in
     * the panel's language, and are also found by their code.
     */
    public function references(string $kind, string $term, int $page, array $ids, ?int $except, ?int $assignment = null): Collection
    {
        [$query, $label] = match ($kind) {
            'groups' => [DB::table('food_modifier_groups'), 'name'],
            'ingredients' => [DB::table('food_ingredients'), 'name'],
            'dishes' => [DB::table('products')->where('products.type', 'dish'), 'details.name'],
            'sizes' => [DB::table('food_base_choices')->when($except, fn ($query) => $query->where('group_id', '!=', $except)), 'label'],
        };

        if ($kind === 'dishes') {
            $query->leftJoin('food_product_modifiers as assignment', function ($join) use ($assignment) {
                $join->on('assignment.product_id', '=', 'products.id')
                    ->where('assignment.group_id', $assignment ?? 0);
            })->leftJoin('product_flat as details', fn ($join) => $join->on('details.product_id', '=', 'products.id')
                ->where('details.locale', app()->getLocale())
                ->where('details.channel', core()->getDefaultChannelCode()))
                ->select('products.id', 'assignment.group_id as assigned')
                ->selectRaw('COALESCE('.DB::getTablePrefix().'details.name, '.DB::getTablePrefix().'products.sku) as label')
                ->orderByRaw('CASE WHEN '.DB::getTablePrefix().'assignment.group_id IS NULL THEN 1 ELSE 0 END');
        } else {
            $query->select('id', $label.' as label');
        }

        $id = $kind === 'dishes' ? 'products.id' : 'id';

        return $query->when($ids, fn ($query) => $query->whereIn($id, $ids))
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike($label, '%'.$term.'%')
                ->when($kind === 'dishes', fn ($query) => $query->orWhereLike('products.sku', '%'.$term.'%'))))
            ->orderBy($label)->orderBy($id)->forPage($page, $ids ? count($ids) : 20)->get();
    }

    /**
     * Save a dish's group selection and create its new groups in the product transaction.
     */
    public function saveDishOptions(int $productId, array $options): void
    {
        $current = $this->forDish($productId)->keyBy('id');
        $selected = $this->model->newQuery()->whereKey($options['groups'] ?? [])->get()->keyBy('id');

        foreach ($current->diffKeys($selected) as $group) {
            $group->products()->detach($productId);
        }

        foreach ($selected->diffKeys($current) as $group) {
            $this->attachDishes($group->id, [$productId]);
        }

        foreach ($options['new'] ?? [] as $draft) {
            $removable = $draft['kind'] === 'removable';
            $created = $this->create([
                'name' => $draft['name'],
                'minimum' => $draft['kind'] === 'single' ? 1 : 0,
                'maximum' => $draft['kind'] === 'multiple' ? 20 : ($removable ? count($draft['choices']) : 1),
                'choices' => collect($draft['choices'])->map(fn ($choice) => [
                    'id' => (string) Str::uuid(),
                    'label' => $removable ? trans('food::app.without').' '.$choice['label'] : $choice['label'],
                    'price' => $removable ? 0 : (float) ($choice['price'] ?? 0),
                    'active' => true,
                    'ingredient_id' => $removable ? null : ($choice['ingredient_id'] ?? null),
                    'ingredient_units' => ! $removable && ! empty($choice['ingredient_id']) ? 1 : 0,
                    'requires_choice' => null,
                    'removable' => $removable,
                ])->values()->all(),
            ]);
            $this->indexChoices($created);
            $created->products()->attach($productId);
        }

        $this->checkDependencies([$productId]);
        DB::afterCommit(fn () => event('food.menu.update.after'));
    }

    /**
     * Apply only explicit dish changes and check every affected recipe in bounded batches.
     */
    public function editAssignments(?int $id, array $data, array $changes): ModifierGroup
    {
        return DB::transaction(function () use ($id, $data, $changes) {
            $group = $id ? $this->model->newQuery()->lockForUpdate()->findOrFail($id) : $this->model->newInstance();
            $group->fill($data)->save();
            $this->indexChoices($group);

            foreach (array_chunk($changes, 200, true) as $batch) {
                $ids = array_keys($batch);

                if (DB::table('products')->where('type', 'dish')->whereIn('id', $ids)->count() !== count($ids)) {
                    throw ValidationException::withMessages(['dishes' => trans('food::app.invalid-dishes')]);
                }

                $removed = array_keys($batch, false, true);

                if ($removed) {
                    $group->products()->detach($removed);
                    $this->checkDependencies($removed);
                }

                $added = array_keys($batch, true, true);

                if ($added) {
                    $this->attachDishes($group->id, $added);
                }
            }

            DB::table('food_product_modifiers')->where('group_id', $group->id)
                ->chunkById(200, fn ($rows) => $this->checkDependencies($rows->pluck('product_id')->all()), 'product_id');

            return $group;
        }, 3);
    }

    /**
     * Save a group and replace its assignments together.
     */
    public function saveGroup(?int $groupId, array $group, array $products): ModifierGroup
    {
        return DB::transaction(function () use ($groupId, $group, $products) {
            $previous = $groupId ? $this->findOrFail($groupId)->products()->pluck('products.id')->all() : [];
            $group = $groupId ? $this->update($group, $groupId) : $this->create($group);
            $this->indexChoices($group);
            $group->products()->sync($products);
            $this->checkDependencies(array_unique(array_merge($previous, $products)));

            return $group;
        }, 3);
    }

    /**
     * Delete a group no dish offers, so nothing on the menu or in a cart loses its choices.
     */
    public function remove(int $id): void
    {
        DB::transaction(function () use ($id) {
            $group = $this->model->newQuery()->lockForUpdate()->findOrFail($id);

            if ($group->products()->exists()) {
                throw ValidationException::withMessages(['group' => trans('food::app.group-in-use')]);
            }

            DB::table('food_base_choices')->where('group_id', $id)->delete();

            $group->delete();
        }, 3);
    }

    /**
     * Whether an extra in these lists of choices needs a size that none of them offers.
     */
    public function missesBaseChoice(Collection $sets): bool
    {
        $choices = $sets->collapse();
        $base = $choices->filter(fn ($choice) => empty($choice['requires_choice']))->pluck('id');

        return $choices->pluck('requires_choice')->filter()->diff($base)->isNotEmpty();
    }

    /**
     * Add assignments without loading other dishes that share the group.
     */
    protected function attachDishes(int $groupId, array $productIds): void
    {
        $rows = array_map(fn ($productId) => ['group_id' => $groupId, 'product_id' => $productId], $productIds);
        DB::table('food_product_modifiers')->upsert($rows, ['group_id', 'product_id'], ['product_id']);
    }

    /**
     * Refresh the searchable options inside the group transaction.
     */
    protected function indexChoices(ModifierGroup $group): void
    {
        DB::table('food_base_choices')->where('group_id', $group->id)->delete();
        $rows = collect($group->choices)->filter(fn ($choice) => empty($choice['requires_choice']))
            ->map(fn ($choice) => ['id' => $choice['id'], 'group_id' => $group->id, 'label' => $group->name.' · '.($choice['label'] ?? '')])->values()->all();
        DB::table('food_base_choices')->insert($rows);
    }

    /**
     * Reject a size dependency when its required option is absent from the same dish.
     */
    protected function checkDependencies(array $productIds): void
    {
        if (! $productIds) {
            return;
        }

        $groups = $this->model->newQuery()
            ->whereHas('products', fn ($query) => $query->whereIn('products.id', $productIds))
            ->with(['products' => fn ($query) => $query->whereIn('products.id', $productIds)->select('products.id')])
            ->get();

        $choices = [];
        foreach ($groups as $group) {
            foreach ($group->products as $product) {
                $choices[$product->id][] = $group->choices;
            }
        }

        foreach ($choices as $sets) {
            if ($this->missesBaseChoice(collect($sets))) {
                throw ValidationException::withMessages(['dish_options' => trans('food::app.invalid-size-rule')]);
            }
        }
    }
}
