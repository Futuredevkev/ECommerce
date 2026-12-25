<?php

namespace Webkul\Food\Carriers;

use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\CartShippingRateProxy;
use Webkul\Food\Fulfillment;
use Webkul\Food\Repositories\DishScheduleRepository;
use Webkul\Shipping\Carriers\AbstractShipping;

class Meal extends AbstractShipping
{
    /**
     * Carrier key used by the shop and the order.
     */
    protected $code = Fulfillment::CARRIER;

    /**
     * Offer pickup and delivery as standard shipping rates for available times.
     */
    public function calculate(): array|false
    {
        $cart = Cart::getCart();

        if (
            ! $cart?->channel
            || ! $cart->shipping_address
            || ! $cart->haveStockableItems()
        ) {
            return false;
        }

        $fulfillment = app(Fulfillment::class);
        $channel = $cart->channel->code;

        if (! $fulfillment->serves($channel, $cart->items)) {
            return false;
        }

        $modes = $fulfillment->modes($channel, $cart->shipping_address->toArray(), (float) $cart->base_sub_total);
        $schedules = app(DishScheduleRepository::class);
        $menu = $schedules->forDishes($cart->items->where('type', 'dish')->pluck('product_id')->all());
        $rates = [];

        foreach ($fulfillment->available($cart->channel_id, $channel, (int) $cart->items->where('type', 'dish')->sum('quantity')) as $slot) {
            if (! $schedules->permits($menu, $slot)) {
                continue;
            }

            foreach ($modes as $mode => $price) {
                $rates[] = app(CartShippingRateProxy::modelClass())->newInstance([
                    'carrier' => $this->getCode(),
                    'carrier_title' => trans('food::app.title'),
                    'method' => $fulfillment->method($mode, $slot),
                    'method_title' => trans('food::app.'.$mode).' · '.$slot->locale(app()->getLocale())->isoFormat('ddd D MMM HH:mm z'),
                    'method_description' => $slot->format('Y-m-d H:i T'),
                    'base_price' => $price,
                    'price' => core()->convertPrice($price),
                ]);
            }
        }

        return $rates;
    }

    /**
     * Whether the channel hands meals over at the counter.
     */
    public function offersPickup(): bool
    {
        return $this->isAvailable() && $this->getConfigData('pickup');
    }

    /**
     * Whether a slot is to be collected rather than delivered.
     */
    public function isPickupMethod(string $method): bool
    {
        return (app(Fulfillment::class)->selection($method)[0] ?? null) === 'pickup';
    }
}
