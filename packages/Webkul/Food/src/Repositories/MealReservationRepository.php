<?php

namespace Webkul\Food\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Webkul\Core\Eloquent\Repository;
use Webkul\Food\Contracts\MealReservation;
use Webkul\Food\Models\MealReservationProxy;

class MealReservationRepository extends Repository
{
    /**
     * Specify the reservation contract.
     */
    public function model(): string
    {
        return MealReservation::class;
    }

    /**
     * Apply a local reservation transition with retries for conflicting row locks.
     */
    public function transaction(callable $operation): mixed
    {
        return DB::transaction($operation, 3);
    }

    /**
     * Lock the channel's agenda to serialize bookings even for a previously unused slot.
     */
    public function lockAgenda(int $channelId): void
    {
        $agenda = DB::table('meal_agendas')->where('channel_id', $channelId);

        if ($agenda->clone()->lockForUpdate()->first()) {
            return;
        }

        $this->openAgenda($channelId);

        $agenda->lockForUpdate()->first();
    }

    /**
     * Give a channel the row its bookings are serialized on.
     */
    public function openAgenda(int $channelId): void
    {
        DB::table('meal_agendas')->insertOrIgnore(['channel_id' => $channelId]);
    }

    /**
     * Count the orders each slot holds, or the dishes they add up to, without loading each reservation.
     */
    public function occupancy(int $channelId, CarbonImmutable $first, CarbonImmutable $last, bool $dishes = false): Collection
    {
        return $this->model->newQuery()
            ->where('channel_id', $channelId)
            ->whereBetween('slot_at', [$this->utc($first), $this->utc($last)])
            ->where('status', '!=', 'cancelled')
            ->groupBy('slot_at')
            ->toBase()
            ->selectRaw('slot_at, '.($dishes ? 'sum(dishes)' : 'count(*)').' as reserved_count')
            ->get()
            ->mapWithKeys(fn ($row) => [
                CarbonImmutable::parse($row->slot_at, 'UTC')->timestamp => (int) $row->reserved_count,
            ]);
    }

    /**
     * Read the dishes of each reservation in a slot while holding the agenda lock.
     */
    public function occupied(int $channelId, CarbonImmutable $slot): Collection
    {
        return $this->model->newQuery()
            ->where('channel_id', $channelId)
            ->where('slot_at', $this->utc($slot))
            ->where('status', '!=', 'cancelled')
            ->lockForUpdate()
            ->pluck('dishes');
    }

    /**
     * Check whether the cart has already consumed a reservation.
     */
    public function hasCart(int $cartId): bool
    {
        return $this->forCart($cartId) !== null;
    }

    /**
     * Read the current reservation under the checkout lock.
     */
    public function forCart(int $cartId): ?MealReservation
    {
        return $this->model->newQuery()->where('cart_id', $cartId)->lockForUpdate()->first();
    }

    /**
     * Serialize changes to an existing payment hold inside a database transaction.
     */
    public function forOrder(int $orderId): ?MealReservation
    {
        return $this->model->newQuery()->where('order_id', $orderId)->lockForUpdate()->first();
    }

    /**
     * Process due payment holds in bounded batches.
     */
    public function eachDuePayment(callable $callback): void
    {
        $this->model->newQuery()->where('status', 'awaiting')
            ->where('payment_expires_at', '<=', $this->utc(CarbonImmutable::now()))
            ->eachById($callback, 100);
    }

    /**
     * Save the provider's deadline as a UTC timestamp.
     */
    public function setPaymentDeadline(MealReservation $reservation, int $timestamp): void
    {
        $reservation->payment_expires_at = $this->utc(CarbonImmutable::createFromTimestampUTC($timestamp));
        $reservation->save();
    }

    /**
     * Store the chosen fulfillment mode and slot with the order.
     */
    public function reserve(int $orderId, ?int $cartId, int $channelId, CarbonImmutable $slot, string $mode, string $status = 'received', int $dishes = 0): MealReservation
    {
        return $this->create([
            'order_id' => $orderId,
            'cart_id' => $cartId,
            'channel_id' => $channelId,
            'slot_at' => $this->utc($slot),
            'mode' => $mode,
            'dishes' => $dishes,
            'status' => $status,
        ]);
    }

    /**
     * Save the next fulfillment stage only if the order is still at the expected stage.
     */
    public function advance(int $orderId, string $current, string $next): bool
    {
        return (bool) $this->model->newQuery()->where('order_id', $orderId)
            ->where('status', $current)
            ->update(['status' => $next]);
    }

    /**
     * List the paid or offline meals the kitchen still has to hand over, earliest slot first.
     */
    public function kitchen(int $channelId): Collection
    {
        return $this->model->newQuery()
            ->with(['order.items', 'order.channel'])
            ->where('channel_id', $channelId)
            ->whereIn('status', array_keys(MealReservationProxy::modelClass()::NEXT_STATUS))
            ->orderBy('slot_at')
            ->orderBy('id')
            ->limit(200)
            ->get();
    }

    /**
     * Walk the confirmed meals of a channel whose slot falls between two moments, the last one excluded.
     */
    public function served(int $channelId, CarbonImmutable $from, CarbonImmutable $until): LazyCollection
    {
        return $this->model->newQuery()
            ->with(['order.items', 'order.channel'])
            ->where('channel_id', $channelId)
            ->where('slot_at', '>=', $this->utc($from))
            ->where('slot_at', '<', $this->utc($until))
            ->whereNotIn('status', ['awaiting', 'cancelled'])
            ->lazyById(200);
    }

    /**
     * Release a reservation when its order is cancelled before handoff.
     */
    public function release(int $orderId, callable $returnIngredients): void
    {
        DB::transaction(function () use ($orderId, $returnIngredients) {
            $reservation = $this->model->newQuery()->where('order_id', $orderId)->lockForUpdate()->first();

            if (! in_array($reservation?->status, ['awaiting', 'received', 'preparing', 'ready'], true)) {
                return;
            }

            if (in_array($reservation->status, ['awaiting', 'received'], true)) {
                $returnIngredients();
            }

            if ($reservation->status === 'awaiting') {
                $reservation->cart_id = null;
            }

            $reservation->status = 'cancelled';
            $reservation->save();
        }, 3);
    }

    /**
     * Format the UTC instant without relying on the application timezone.
     */
    protected function utc(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s');
    }
}
