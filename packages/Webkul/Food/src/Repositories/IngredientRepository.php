<?php

namespace Webkul\Food\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Core\Eloquent\Repository;
use Webkul\Food\Contracts\Ingredient;
use Webkul\Food\Exceptions\FulfillmentUnavailable;

class IngredientRepository extends Repository
{
    /**
     * Specify the ingredient model contract.
     */
    public function model(): string
    {
        return Ingredient::class;
    }

    /**
     * Add the ingredient quantities used by all line units in the order.
     */
    public function quantities(iterable $lines): array
    {
        $quantities = [];

        foreach ($lines as $line) {
            if (($line['type'] ?? null) !== 'dish') {
                continue;
            }

            $extras = $line['additional']['food_snapshot'] ?? [];

            foreach (array_merge(...array_values($extras)) as $choice) {
                if ($id = $choice['ingredient_id'] ?? null) {
                    $units = (int) ($line['qty_ordered'] ?? $line['quantity']);
                    $quantities[$id] = ($quantities[$id] ?? 0) + $units * $choice['quantity'] * $choice['ingredient_units'];
                }
            }
        }

        ksort($quantities);

        return $quantities;
    }

    /**
     * Return the current stock counts for the requested ingredients.
     */
    public function stock(array $ids): Collection
    {
        return $this->model->newQuery()->whereIn('id', $ids)->pluck('stock', 'id');
    }

    /**
     * Decrement ingredient quantities atomically within the parent order transaction.
     */
    public function consume(array $quantities): void
    {
        foreach ($quantities as $id => $quantity) {
            $adjusted = $this->model->newQuery()->whereKey($id)
                ->where('stock', '>=', $quantity)
                ->decrement('stock', $quantity);

            if (! $adjusted) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }
        }

        if ($quantities) {
            DB::afterCommit(fn () => Event::dispatch('food.menu.update.after'));
        }
    }

    /**
     * Return whole ingredient portions after a cancellation.
     */
    public function restore(array $quantities): void
    {
        foreach ($quantities as $id => $quantity) {
            $this->model->newQuery()->whereKey($id)->increment('stock', $quantity);
        }

        if ($quantities) {
            DB::afterCommit(fn () => Event::dispatch('food.menu.update.after'));
        }
    }
}
