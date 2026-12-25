<?php

namespace Webkul\Food;

use Carbon\CarbonImmutable;
use Webkul\Core\Contracts\Channel;
use Webkul\Food\Repositories\MealReservationRepository;

class MealReport
{
    /**
     * Create a report over the meals of a store.
     */
    public function __construct(
        protected MealReservationRepository $reservations,
        protected Fulfillment $fulfillment
    ) {}

    /**
     * What a channel's kitchen was asked for between two dates, both included, by time of day, dish and
     * extra. Meals cancelled or still unpaid do not count.
     *
     * @return array{slots: array, dishes: array, extras: array}
     */
    public function between(Channel $channel, string $start, string $end): array
    {
        $timezone = $this->fulfillment->timezone($channel->code);
        $slots = $dishes = $extras = [];

        $reservations = $this->reservations->served(
            $channel->id,
            CarbonImmutable::parse($start, $timezone)->startOfDay(),
            CarbonImmutable::parse($end, $timezone)->addDay()->startOfDay(),
        );

        foreach ($reservations as $reservation) {
            $time = $reservation->localSlot()->format('H:i');
            $slots[$time]['orders'] = ($slots[$time]['orders'] ?? 0) + 1;

            foreach ($reservation->order->items as $item) {
                $quantity = (int) $item->qty_ordered;
                $slots[$time]['dishes'] = ($slots[$time]['dishes'] ?? 0) + $quantity;
                $dishes[$item->name] = ($dishes[$item->name] ?? 0) + $quantity;

                foreach (collect($item->additional['food_snapshot'] ?? [])->collapse() as $choice) {
                    $name = $choice['group'].': '.$choice['label'];
                    $extras[$name] = ($extras[$name] ?? 0) + $choice['quantity'] * $quantity;
                }
            }
        }

        ksort($slots);
        arsort($dishes);
        arsort($extras);

        return ['slots' => $slots, 'dishes' => array_slice($dishes, 0, 20, true), 'extras' => array_slice($extras, 0, 20, true)];
    }
}
