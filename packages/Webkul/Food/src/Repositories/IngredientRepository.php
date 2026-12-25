<?php

namespace Webkul\Food\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Webkul\Core\Eloquent\Repository;
use Webkul\Food\Contracts\Ingredient;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Fulfillment;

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
     * Add an ingredient with its first balance, in the current channel unless another one is given.
     */
    public function create(array $attributes): Ingredient
    {
        return DB::transaction(function () use ($attributes) {
            $ingredient = parent::create(Arr::only($attributes, ['name']));

            $this->setStock($ingredient->id, $attributes['channel_id'] ?? core()->getCurrentChannel()->id, $attributes['stock'] ?? 0);

            return $ingredient;
        }, 3);
    }

    /**
     * List every ingredient with its balance in a channel, which is zero until the channel stocks it.
     */
    public function balances(int $channelId): Builder
    {
        $stock = DB::getTablePrefix().'food_ingredient_stocks.stock';

        return DB::table('food_ingredients')
            ->leftJoin('food_ingredient_stocks', fn ($join) => $join->on('food_ingredient_stocks.ingredient_id', '=', 'food_ingredients.id')
                ->where('food_ingredient_stocks.channel_id', $channelId))
            ->select('food_ingredients.id', 'food_ingredients.name')
            ->selectRaw('COALESCE('.$stock.', 0) as stock');
    }

    /**
     * Count stock states in one channel.
     */
    public function summary(int $channelId): object
    {
        $total = $this->model->newQuery()->count();

        return (object) [
            'total' => $total,
            'low_count' => $this->stocks($channelId)->whereBetween('stock', [1, $this->lowStock($channelId)])->count(),
            'empty_count' => $total - $this->stocks($channelId)->where('stock', '>', 0)->count(),
        ];
    }

    /**
     * Reject stale corrections when a checkout changed the balance.
     */
    public function correct(int $id, int $channelId, int $previous, array $data): Ingredient
    {
        return DB::transaction(function () use ($id, $channelId, $previous, $data) {
            $ingredient = $this->model->newQuery()->lockForUpdate()->findOrFail($id);
            $current = (int) $this->stocks($channelId)->where('ingredient_id', $id)->lockForUpdate()->value('stock');

            if ($current !== $previous) {
                throw ValidationException::withMessages(['stock' => trans('food::app.ingredient-stock').' · '.$current]);
            }

            $ingredient->update(Arr::only($data, ['name']));

            $this->setStock($id, $channelId, $data['stock'] ?? $current);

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
        return $this->stocks($channelId ?? core()->getCurrentChannel()->id)->whereIn('ingredient_id', $ids)->pluck('stock', 'ingredient_id');
    }

    /**
     * Decrement ingredient quantities atomically within the parent order transaction.
     */
    public function consume(array $quantities, int $channelId): void
    {
        foreach ($quantities as $id => $quantity) {
            $adjusted = $this->stocks($channelId)->where('ingredient_id', $id)
                ->where('stock', '>=', $quantity)
                ->decrement('stock', $quantity);

            if (! $adjusted) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }
        }

        $this->warnLowStock($quantities, $channelId);

        $this->announceAvailability($quantities, $channelId, 1);
    }

    /**
     * Return whole ingredient portions after a cancellation.
     */
    public function restore(array $quantities, int $channelId): void
    {
        foreach ($quantities as $id => $quantity) {
            $this->stocks($channelId)->where('ingredient_id', $id)->increment('stock', $quantity);
        }

        $this->announceAvailability($quantities, $channelId, -1);
    }

    /**
     * The low stock limit of a channel.
     */
    public function lowStock(int $channelId): int
    {
        return app(Fulfillment::class)->lowStock(core()->getAllChannels()->find($channelId)->code ?? '');
    }

    /**
     * Announce, once the balances are saved, the dishes with an extra that ran out or came back. The sign
     * undoes the change just made to know the balance there was before it.
     */
    protected function announceAvailability(array $quantities, int $channelId, int $sign): void
    {
        if (! $quantities) {
            return;
        }

        $stock = $this->stock(array_keys($quantities), $channelId);

        $dishes = app(ModifierGroupRepository::class)->dishesWithChoice(function (array $choice) use ($quantities, $stock, $sign) {
            $id = $choice['ingredient_id'] ?? null;

            if (! isset($quantities[$id])) {
                return false;
            }

            $current = $stock->get($id, 0);

            return ($current >= $choice['ingredient_units']) !== ($current + $sign * $quantities[$id] >= $choice['ingredient_units']);
        });

        if ($dishes) {
            DB::afterCommit(fn () => Event::dispatch('food.dish.availability.update.after', [$dishes]));
        }
    }

    /**
     * Announce, once the order is saved, each ingredient whose balance has just reached the low stock limit.
     */
    protected function warnLowStock(array $quantities, int $channelId): void
    {
        $limit = $this->lowStock($channelId);

        foreach ($this->stock(array_keys($quantities), $channelId) as $id => $stock) {
            if (
                $stock <= $limit
                && $stock + $quantities[$id] > $limit
            ) {
                DB::afterCommit(fn () => Event::dispatch('food.ingredient.low', [[
                    'ingredient_id' => $id,
                    'channel_id' => $channelId,
                    'stock' => (int) $stock,
                ]]));
            }
        }
    }

    /**
     * Read the balances one channel holds.
     */
    protected function stocks(int $channelId): Builder
    {
        return DB::table('food_ingredient_stocks')->where('channel_id', $channelId);
    }

    /**
     * Set the balance of an ingredient in one channel.
     */
    protected function setStock(int $id, int $channelId, int $stock): void
    {
        DB::table('food_ingredient_stocks')->upsert(
            ['ingredient_id' => $id, 'channel_id' => $channelId, 'stock' => $stock],
            ['ingredient_id', 'channel_id'],
            ['stock'],
        );
    }
}
