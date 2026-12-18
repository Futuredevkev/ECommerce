<?php

namespace Webkul\Food\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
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
     * Count stock states in a single channel query.
     */
    public function summary(int $channelId): object
    {
        return $this->model->newQuery()->where('channel_id', $channelId)
            ->selectRaw('count(*) as total, count(case when stock = 0 then 1 end) as empty_count, count(case when stock between 1 and 5 then 1 end) as low_count')->first();
    }

    /**
     * Reject stale corrections when a checkout changed the balance.
     */
    public function correct(int $id, int $channelId, int $previous, array $data): Ingredient
    {
        return DB::transaction(function () use ($id, $channelId, $previous, $data) {
            $ingredient = $this->model->newQuery()->where('channel_id', $channelId)->lockForUpdate()->findOrFail($id);

            if ($ingredient->stock !== $previous) {
                throw ValidationException::withMessages(['stock' => trans('food::app.ingredient-stock').' · '.$ingredient->stock]);
            }

            $ingredient->update($data);

            return $ingredient;
        }, 3);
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
    public function stock(array $ids, ?int $channelId = null): Collection
    {
        return $this->model->newQuery()->where('channel_id', $channelId ?? core()->getCurrentChannel()->id)->whereIn('id', $ids)->pluck('stock', 'id');
    }

    /**
     * Decrement ingredient quantities atomically within the parent order transaction.
     */
    public function consume(array $quantities, int $channelId): void
    {
        foreach ($quantities as $id => $quantity) {
            $adjusted = $this->model->newQuery()->where('channel_id', $channelId)->whereKey($id)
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
    public function restore(array $quantities, int $channelId): void
    {
        foreach ($quantities as $id => $quantity) {
            $this->model->newQuery()->where('channel_id', $channelId)->whereKey($id)->increment('stock', $quantity);
        }

        if ($quantities) {
            DB::afterCommit(fn () => Event::dispatch('food.menu.update.after'));
        }
    }
}
