<?php

namespace Webkul\Checkout\Repositories;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Checkout\Contracts\Cart;
use Webkul\Core\Eloquent\Repository;

class CartRepository extends Repository
{
    /**
     * Specify the model class name.
     */
    public function model(): string
    {
        return Cart::class;
    }

    /**
     * Serialize checkout payment and mutations against the same cart row.
     */
    public function lockForPayment(int $id): ?Cart
    {
        return $this->model->newQuery()->lockForUpdate()->find($id);
    }

    /**
     * Run a cart operation with exclusive access to the saved cart.
     */
    public function withLockedPaymentCart(int $id, callable $operation): mixed
    {
        return DB::transaction(fn () => $operation($this->lockForPayment($id)));
    }

    /**
     * Whether the saved cart can still be ordered, read past any copy of it already in memory.
     */
    public function isOpen(int $id): bool
    {
        return $this->model->newQuery()->whereKey($id)->where('is_active', true)->exists();
    }

    /**
     * The carts of a channel left untouched since a moment, but not for more than a week, by customers
     * who agreed to receive its emails and were not reminded of that cart yet.
     */
    public function abandoned(int $channelId, DateTimeInterface $untouchedSince): Collection
    {
        return $this->model->newQuery()
            ->with(['customer', 'channel'])
            ->where('channel_id', $channelId)
            ->where('is_active', true)
            ->where('is_buy_now', false)
            ->where('items_count', '>', 0)
            ->whereNull('reminded_at')
            ->whereBetween('updated_at', [CarbonImmutable::instance($untouchedSince)->subWeek(), $untouchedSince])
            ->whereHas('customer', fn ($customer) => $customer
                ->where('status', 1)
                ->where('is_suspended', 0)
                ->whereHas('subscription', fn ($subscription) => $subscription->where('is_subscribed', true)->where('channel_id', $channelId)))
            ->limit(200)
            ->get();
    }

    /**
     * Mark a cart as reminded, keeping its last activity, and tell whether this call was the one that did.
     */
    public function claimReminder(int $id): bool
    {
        return (bool) $this->model->newQuery()->toBase()
            ->where('id', $id)
            ->whereNull('reminded_at')
            ->update(['reminded_at' => now()]);
    }

    /**
     * Restore a carrier's quoted price before the promotion engine applies discounts.
     */
    public function updateShippingQuote(Cart $cart, float $basePrice, float $price): void
    {
        $rate = $cart->selected_shipping_rate;
        $rate->fill([
            'base_price' => $basePrice,
            'price' => $price,
            'base_price_incl_tax' => $basePrice,
            'price_incl_tax' => $price,
        ]);

        if ($rate->isDirty()) {
            $rate->save();
        }
    }
}
