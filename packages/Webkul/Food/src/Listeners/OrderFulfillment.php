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
use Webkul\Sales\Contracts\Refund;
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

        $this->reservations->lockAgenda($channel->id);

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
            || ! $this->fulfillment->fits($channel->code, $this->reservations->occupied($channel->id, $slot), (int) $dishes->sum('qty_ordered'))
        ) {
            throw new FulfillmentUnavailable(trans('food::app.unavailable'));
        }

        $this->modifiers->validateOrder($dishes);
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
            (int) $order->items->where('type', 'dish')->sum('qty_ordered'),
        );
    }

    /**
     * Release the fulfillment capacity when sales confirms the cancellation.
     */
    public function afterCancellation(Order $order): void
    {
        if ($order->status === OrderModel::STATUS_CANCELED) {
            $this->release($order);
        }
    }

    /**
     * Release the fulfillment capacity once every item of the order has been refunded.
     */
    public function afterRefund(Refund $refund): void
    {
        $order = $refund->order()->first();

        if ($order?->status === OrderModel::STATUS_CLOSED) {
            $this->release($order);
        }
    }

    /**
     * Free the slot, returning the ingredients the kitchen has not started on.
     */
    protected function release(Order $order): void
    {
        if (! $this->fulfillment->selection($order->shipping_method)) {
            return;
        }

        $this->reservations->release(
            $order->id,
            fn () => $this->ingredients->restore($this->ingredients->quantities($order->items), $order->channel_id),
        );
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
