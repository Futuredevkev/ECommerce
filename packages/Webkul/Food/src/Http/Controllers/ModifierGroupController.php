<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Webkul\Food\DataGrids\IngredientDataGrid;
use Webkul\Food\Fulfillment;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Product\Repositories\ProductRepository;

class ModifierGroupController
{
    /**
     * Show the modifier library and a form for the selected group.
     */
    public function index(Request $request, ModifierGroupRepository $groups, IngredientRepository $stock): View|JsonResponse
    {
        $request->validate(['group' => 'nullable|integer|min:1', 'channel' => 'nullable|string|exists:channels,code', 'pagination.per_page' => 'sometimes|integer|min:1|max:100']);

        if (
            $request->boolean('stock')
            && $request->ajax()
        ) {
            return app(IngredientDataGrid::class)->process();
        }

        $channel = app(Fulfillment::class)->inventoryChannel();
        $channels = core()->getAllChannels();
        $summary = $stock->summary($channel->id);
        $group = $request->filled('group') ? $groups->findOrFail($request->integer('group')) : null;
        $library = $request->boolean('stock') ? null : $groups->orderBy('name')->paginate(25);

        $locales = core()->getAllLocales()->count() > 1 ? core()->getAllLocales() : collect();

        return view('food::admin.modifiers', compact('group', 'library', 'summary', 'channel', 'channels', 'locales'));
    }

    /**
     * Search reusable menu references without hydrating the full catalog.
     */
    public function search(Request $request, ModifierGroupRepository $groups): JsonResponse
    {
        $request->validate([
            'kind' => 'required|in:groups,ingredients,dishes,sizes',
            'term' => 'nullable|string|max:120',
            'page' => 'sometimes|integer|min:1|max:100000',
            'ids' => 'sometimes|array|max:100',
            'ids.*' => $request->input('kind') === 'sizes' ? 'required|string|max:64' : 'required|integer|min:1',
            'except' => 'nullable|integer|min:1',
            'assignment' => 'nullable|integer|min:1',
        ]);

        return response()->json($groups->references($request->kind, (string) $request->term, $request->integer('page', 1), $request->input('ids', []), $request->integer('except') ?: null, $request->integer('assignment') ?: null));
    }

    /**
     * Save a reusable group, its purchasable choices and the assigned dishes.
     */
    public function store(Request $request, ModifierGroupRepository $groups, ProductRepository $products): RedirectResponse
    {
        $validated = $request->validate([
            'group_id' => 'nullable|integer|min:1',
            'name' => 'required|string|max:120',
            'names' => 'sometimes|array',
            'names.*' => 'nullable|string|max:120',
            'minimum' => 'required|integer|min:0|max:20|lte:maximum',
            'maximum' => 'required|integer|min:1|max:20',
            'skus' => 'nullable|string|max:4000',
            'changes' => 'required_if:selection,changes|string|json',
            'dishes' => 'sometimes|array',
            'dishes.*' => 'integer|distinct',
            'choices' => 'required|array|min:1|max:30',
            'choices.*.id' => 'nullable|uuid|distinct',
            'choices.*.label' => 'nullable|string|max:120',
            'choices.*.labels' => 'sometimes|array',
            'choices.*.labels.*' => 'nullable|string|max:120',
            'choices.*.price' => 'nullable|numeric|min:0|max:99999999|decimal:0,4',
            'choices.*.active' => 'nullable|boolean',
            'choices.*.ingredient_id' => 'nullable|integer|exists:food_ingredients,id',
            'choices.*.ingredient_units' => 'nullable|integer|min:1|max:100',
            'choices.*.requires_choice' => 'nullable|uuid',
        ]);

        $groupId = $validated['group_id'] ?? null;
        $saved = $groupId ? $groups->findOrFail($groupId) : null;
        $existing = collect($saved?->choices)->keyBy('id');
        $baseChoices = $groups->baseChoices(collect($validated['choices'])->pluck('requires_choice')->filter()->all(), $groupId);
        $choices = collect($validated['choices'])
            ->filter(fn ($choice) => filled($choice['label'] ?? null))
            ->map(fn ($choice) => [
                'id' => $existing->has($choice['id'] ?? '') ? $choice['id'] : (string) Str::uuid(),
                'label' => $choice['label'],
                'labels' => $this->translations($existing->get($choice['id'] ?? '')['labels'] ?? null, $choice['labels'] ?? []),
                'price' => (float) ($choice['price'] ?? 0),
                'active' => (bool) ($choice['active'] ?? false),
                'ingredient_id' => isset($choice['ingredient_id']) ? (int) $choice['ingredient_id'] : null,
                'ingredient_units' => isset($choice['ingredient_id']) ? (int) ($choice['ingredient_units'] ?? 1) : 0,
                'requires_choice' => $choice['requires_choice'] ?? null,
                'removable' => $existing->get($choice['id'] ?? '')['removable'] ?? false,
            ])->values()->all();

        if (
            ! $choices
            || ($validated['minimum'] > 0 && ! collect($choices)->contains('active', true))
        ) {
            throw ValidationException::withMessages(['choices' => trans('product::app.checkout.cart.missing-options')]);
        }

        if (collect($choices)->pluck('requires_choice')->filter()->contains(fn ($id) => ! $baseChoices->has($id))) {
            throw ValidationException::withMessages(['choices' => trans('food::app.invalid-size-rule')]);
        }

        $data = [
            'name' => $validated['name'],
            'names' => $this->translations($saved?->names, $validated['names'] ?? []) ?: null,
            'minimum' => $validated['minimum'],
            'maximum' => $validated['maximum'],
            'choices' => $choices,
        ];

        if ($request->input('selection') === 'changes') {
            $changes = json_decode($validated['changes'], true);

            if (
                ! is_array($changes)
                || collect($changes)->contains(fn ($value, $key) => ! is_int($key) || $key < 1 || ! is_bool($value))
            ) {
                throw ValidationException::withMessages(['changes' => trans('food::app.invalid-dishes')]);
            }

            $group = $groups->editAssignments($groupId, $data, $changes);
        } else {
            $skus = array_unique(preg_split('/[\r\n,]+/', $validated['skus'] ?? '', -1, PREG_SPLIT_NO_EMPTY));
            $skus = array_values(array_filter(array_map('trim', $skus), fn ($sku) => $sku !== ''));
            $assignments = $products->findWhereIn('sku', $skus)->where('type', 'dish')->keyBy('sku');

            if (array_diff($skus, $assignments->keys()->all())) {
                throw ValidationException::withMessages(['skus' => trans('food::app.invalid-dishes')]);
            }

            if ($request->has('selection')) {
                $ids = $validated['dishes'] ?? [];
                $assignments = $products->findWhereIn('id', $ids)->where('type', 'dish');

                if (count($ids) !== $assignments->count()) {
                    throw ValidationException::withMessages(['dishes' => trans('food::app.invalid-dishes')]);
                }
            }

            $group = $groups->saveGroup($groupId, $data, $assignments->pluck('id')->all());
        }

        Event::dispatch('food.menu.update.after', $group);

        return redirect()->route('admin.catalog.food_modifiers.index', ['group' => $group->id])
            ->with('success', trans('admin::app.catalog.products.update-success'));
    }

    /**
     * Delete a group that no dish offers.
     */
    public function destroy(int $id, ModifierGroupRepository $groups): RedirectResponse
    {
        $groups->remove($id);

        Event::dispatch('food.menu.update.after', $id);

        return redirect()->route('admin.catalog.food_modifiers.index')
            ->with('success', trans('admin::app.customers.groups.index.edit.delete-success'));
    }

    /**
     * Create a shared ingredient or correct its current stock level.
     */
    public function saveIngredient(Request $request, IngredientRepository $stock): RedirectResponse
    {
        $validated = $request->validate([
            'id' => 'nullable|integer|min:1',
            'previous' => 'required_with:id|nullable|integer|min:0',
            'channel' => 'required|string|exists:channels,code',
            'name' => 'required|string|max:120',
            'stock' => 'required|integer|min:0|max:1000000000',
        ]);

        $channel = core()->getAllChannels()->firstWhere('code', $validated['channel']);
        $data = ['channel_id' => $channel->id, 'name' => $validated['name'], 'stock' => $validated['stock']];

        $ingredient = isset($validated['id'])
            ? $stock->correct($validated['id'], $channel->id, $validated['previous'], $data)
            : $stock->create($data);

        Event::dispatch('food.menu.update.after', $ingredient);

        return redirect()->route('admin.catalog.food_modifiers.index', ['stock' => 1, 'channel' => $channel->code])->with('success', trans('admin::app.catalog.products.update-success'));
    }

    /**
     * Apply the names given for the store's locales, dropping the emptied ones and keeping any other locale's.
     */
    protected function translations(?array $saved, array $given): array
    {
        $given = array_intersect_key($given, core()->getAllLocales()->keyBy('code')->all());

        return array_filter(array_merge($saved ?? [], $given), 'filled');
    }
}
