<?php

namespace Webkul\Food\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
     * List base choices that can determine which extras appear for a size.
     */
    public function baseChoices(?int $exceptGroup = null): Collection
    {
        return $this->model->newQuery()->orderBy('name')->get()
            ->reject(fn ($group) => $group->id === $exceptGroup)
            ->flatMap(fn ($group) => collect($group->choices)
                ->filter(fn ($choice) => empty($choice['requires_choice']))
                ->mapWithKeys(fn ($choice) => [$choice['id'] => $group->name.' · '.$choice['label']]));
    }

    /**
     * Save a group and replace its assignments together.
     */
    public function saveGroup(?int $groupId, array $group, array $products): ModifierGroup
    {
        return DB::transaction(function () use ($groupId, $group, $products) {
            $group = $groupId ? $this->update($group, $groupId) : $this->create($group);
            $group->products()->sync($products);

            return $group;
        }, 3);
    }
}
