<?php

namespace Webkul\Food\Listeners;

use Carbon\CarbonImmutable;
use Webkul\CartRule\Repositories\CartRuleRepository;
use Webkul\Checkout\Contracts\Cart;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Fulfillment;
use Webkul\Food\Modifiers;
use Webkul\Food\Repositories\DishScheduleRepository;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Sales\Contracts\Order;
use Webkul\Sales\Models\Order as OrderModel;

class OrderFulfillment
{
    /**
     * Build the order listeners for the optional carrier.
     */
    public function __construct(
        protected ChannelRepository $channels,
        protected Fulfillment $fulfillment,
        protected MealReservationRepository $reservations,
        protected Modifiers $modifiers,
        protected IngredientRepository $ingredients,
        protected DishScheduleRepository $schedules,
    ) {}

    /**
     * Refresh the underlying meal fee before applying the next set of cart rules.
     */
    public function refreshQuote(Cart $cart): void
    {
        $selection = $this->fulfillment->selection($cart->shipping_method);

        if (
            ! $selection
            || $selection[0] !== 'delivery'
            || ! $cart->shipping_address
            || ! $cart->selected_shipping_rate
            || (float) $cart->selected_shipping_rate->base_price > 0
        ) {
            return;
        }

        $fees = $this->fulfillment->modes($cart->channel->code, $cart->shipping_address->toArray(), (float) $cart->base_sub_total);
        if (! empty($fees['delivery'])) {
            $fee = $fees['delivery'];
            app(CartRepository::class)->updateShippingQuote($cart, $fee, core()->convertPrice($fee));
        }
    }

    /**
     * Lock the capacity and validate the selected rate inside the sales transaction.
     */
    public function beforeOrder(array $data): void
    {
        $method = $data['shipping_method'] ?? null;

        if (! $method || empty($data['channel_id'])) {
            return;
        }

        $selection = $this->fulfillment->selection($method);
        $channel = $this->channels->find($data['channel_id']);

        if (! $channel) {
            return;
        }

        $active = $this->fulfillment->serves($channel->code, $data['items'] ?? []);
        $dishes = collect($data['items'] ?? [])->where('type', 'dish');
        $payment = $data['payment']['method'] ?? '';
        $offline = in_array($payment, Fulfillment::PAYMENT_METHODS, true);

        if (! $active && ! $selection && $dishes->isEmpty()) {
            return;
        }

        if (
            ! $active
            || ! $selection
            || (! $offline && ! ($data['payment']['additional']['checkout_reserved'] ?? false))
            || ! $this->fulfillment->allowsPayment($payment, $channel->code, $method)
        ) {
            throw new FulfillmentUnavailable(trans('food::app.unavailable'));
        }

        $this->reservations->lockChannel($channel->id);

        [$mode, $timestamp] = $selection;
        $slot = $this->fulfillment->slot($channel->code, $timestamp);
        $fees = $this->fulfillment->modes($channel->code, $data['shipping_address'] ?? [], (float) $data['base_sub_total']);
        $cartId = $data['cart_id'] ?? null;
        $taxIncluded = core()->getConfigData('sales.taxes.calculation.shipping_prices', $channel->code) === 'including_tax';
        $amount = $taxIncluded ? $data['base_shipping_amount_incl_tax'] : $data['base_shipping_amount'];
        $menu = $this->schedules->forDishes($dishes->pluck('product_id')->all());

        if (
            ! $slot
            || ! $this->schedules->permits($menu, $slot)
            || ! array_key_exists($mode, $fees)
            || ! $this->matchesFee((float) $amount, $fees[$mode], (string) ($data['applied_cart_rule_ids'] ?? ''))
            || ($cartId && $this->reservations->hasCart($cartId))
            || $this->reservations->occupied($channel->id, $slot) >= $this->fulfillment->capacity($channel->code)
        ) {
            throw new FulfillmentUnavailable(trans('food::app.unavailable'));
        }

        foreach ($dishes as $item) {
            $additional = $item['additional'] ?? [];
            $snapshot = $this->modifiers->resolve($item['product_id'], $additional['food_choices'] ?? []);

            if ($snapshot != ($additional['food_snapshot'] ?? [])) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }
        }

        $this->ingredients->consume($this->ingredients->quantities($dishes), $channel->id);
    }

    /**
     * Persist the order's chosen mode and slot in the same transaction.
     */
    public function afterOrder(Order $order): void
    {
        $selection = $this->fulfillment->selection($order->shipping_method);

        if (! $selection) {
            return;
        }

        [$mode, $timestamp] = $selection;

        $this->reservations->reserve(
            $order->id,
            $order->cart_id,
            $order->channel_id,
            CarbonImmutable::createFromTimestampUTC($timestamp),
            $mode,
            $order->isAwaitingCheckoutPayment() ? 'awaiting' : 'received',
        );
    }

    /**
     * Release the fulfillment capacity when sales confirms the cancellation.
     */
    public function afterCancellation(Order $order): void
    {
        if (
            $order->status === OrderModel::STATUS_CANCELED
            && $this->fulfillment->selection($order->shipping_method)
        ) {
            $this->reservations->release(
                $order->id,
                fn () => $this->ingredients->restore($this->ingredients->quantities($order->items), $order->channel_id),
            );
        }
    }

    /**
     * Allow a zero fee from the native promotion engine for an otherwise eligible delivery.
     */
    protected function matchesFee(float $amount, float $fee, string $ruleIds): bool
    {
        return round($amount, 4) === round($fee, 4)
            || ($amount === 0.0 && app(CartRuleRepository::class)->hasFreeShipping($ruleIds));
    }
}
