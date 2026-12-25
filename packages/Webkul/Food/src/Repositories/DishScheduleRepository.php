<?php

namespace Webkul\Food\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Webkul\Core\Eloquent\Repository;
use Webkul\Food\Contracts\DishSchedule;

class DishScheduleRepository extends Repository
{
    /**
     * Specify the schedule contract.
     */
    public function model(): string
    {
        return DishSchedule::class;
    }

    /**
     * Load the weekly schedules of all dishes in a basket together.
     */
    public function forDishes(array $productIds): Collection
    {
        return $productIds
            ? $this->model->newQuery()->whereIn('product_id', $productIds)->get()->keyBy('product_id')
            : collect();
    }

    /**
     * Store weekly ranges or remove the restriction when the schedule is empty.
     */
    public function persist(int $productId, array $windows): void
    {
        $query = $this->model->newQuery();

        if (! $windows) {
            $query->where('product_id', $productId)->delete();

            return;
        }

        $query->upsert([
            ['product_id' => $productId, 'windows' => json_encode($windows, JSON_THROW_ON_ERROR)],
        ], ['product_id'], ['windows']);
    }

    /**
     * Test the fulfillment start against the menu schedule of every ordered dish.
     */
    public function permits(Collection $schedules, CarbonImmutable $slot): bool
    {
        $time = $slot->format('H:i');
        $today = $slot->dayOfWeekIso;
        $yesterday = $slot->subDay()->dayOfWeekIso;

        return $schedules->every(fn ($schedule) => collect($this->ranges($schedule->windows, $today))
            ->contains(fn ($range) => $range['opens'] <= $time && ($time < $range['closes'] || $range['closes'] < $range['opens']))
            || collect($this->ranges($schedule->windows, $yesterday))
                ->contains(fn ($range) => $range['closes'] < $range['opens'] && $time < $range['closes']));
    }

    /**
     * The ranges a dish is offered in on a weekday, reading the single range older schedules hold as well.
     */
    public function ranges(array $windows, int $day): array
    {
        $ranges = $windows[$day] ?? [];

        return isset($ranges['opens']) ? [$ranges] : $ranges;
    }
}
