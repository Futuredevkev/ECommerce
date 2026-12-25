<?php

namespace Webkul\Food;

use Illuminate\Support\Facades\Cache;
use Webkul\Checkout\Contracts\Cart;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Payment\Contracts\CheckoutReservations;
use Webkul\Sales\Contracts\Order;
use Webkul\Sales\Models\Order as OrderModel;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;

class ReservedCheckout implements CheckoutReservations
{
    /**
     * Reuse the native order and fulfillment transactions for redirect-based payment.
     */
    public function __construct(
        protected Fulfillment $fulfillment,
        protected MealReservationRepository $reservations,
        protected OrderRepository $orders,
        protected CartRepository $carts,
    ) {}

    /**
     * Identify carts subject to the restaurant's fulfillment rules.
     */
    public function applies(Cart $cart): bool
    {
        return $cart->haveStockableItems()
            && ($this->fulfillment->serves($cart->channel->code, $cart->items) || $this->fulfillment->selection($cart->shipping_method));
    }

    /**
     * Read when the kitchen has to have the order ready.
     */
    public function startsAt(?string $shippingMethod): ?int
    {
        return $this->fulfillment->selection($shippingMethod)[1] ?? null;
    }

    /**
     * Reserve the resources first and open the provider's payment with no row locked, undoing the
     * reservation when the provider fails.
     */
    public function start(Cart $cart, string $method, int $expiresAt, callable $validate, callable $create): Order
    {
        return Cache::lock('checkout.reservation.'.$cart->id, 60)->block(15, function () use ($cart, $method, $expiresAt, $validate, $create) {
            $order = $this->hold($cart->id, $method, $expiresAt, $validate);

            if ($this->reference($order)) {
                return $order;
            }

            try {
                return $this->attach($order->id, $create($order));
            } catch (\Throwable $exception) {
                $this->abandon($order->id);

                throw $exception;
            }
        });
    }

    /**
     * Hand the gateway every order past its deadline, releasing those it never opened a payment for.
     */
    public function eachDuePayment(callable $callback): void
    {
        $this->reservations->eachDuePayment(function ($reservation) use ($callback) {
            $order = $this->orders->find($reservation->order_id);

            if (! $order) {
                return;
            }

            try {
                $this->reference($order) ? $callback($order) : $this->abandon($order->id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
    }

    /**
     * Confirm one paid order and expose it to fulfillment after accounting succeeds.
     */
    public function confirm(int $orderId, string $channel, string $method, string $reference, callable $settle): ?Order
    {
        return $this->reservations->transaction(function () use ($orderId, $channel, $method, $reference, $settle) {
            $order = $this->matchingOrder($orderId, $channel, $method, $reference);
            $cart = $order?->cart_id ? $this->carts->lockForPayment($order->cart_id) : null;
            $reservation = $this->reservations->forOrder($orderId);

            if (! $reservation || ! $order || $reservation->status === 'cancelled') {
                return null;
            }

            if ($reservation->status !== 'awaiting') {
                return $order;
            }

            if (! $settle($order)) {
                return null;
            }

            $order->payment->additional += ['checkout_confirmed' => true];
            $order->payment->save();
            $reservation->status = 'received';
            $reservation->save();

            if ($cart) {
                $this->carts->update(['is_active' => false], $cart->id);
            }

            $this->orders->publishPaymentConfirmation($order);

            return $order;
        });
    }

    /**
     * Release an unpaid reservation after the gateway makes payment impossible.
     */
    public function release(int $orderId, string $channel, string $method, string $reference): bool
    {
        return $this->reservations->transaction(function () use ($orderId, $channel, $method, $reference) {
            $reservation = $this->reservations->forOrder($orderId);
            $order = $this->matchingOrder($orderId, $channel, $method, $reference);

            if (! $order || $reservation?->status !== 'awaiting' || $order->status !== OrderModel::STATUS_PENDING_PAYMENT) {
                return false;
            }

            $this->orders->cancelPaymentReservation($order);

            return true;
        });
    }

    /**
     * Release an unpaid reservation the merchant gave up on, whatever the gateway answered.
     */
    public function releaseUnpaid(int $orderId): bool
    {
        return $this->reservations->transaction(function () use ($orderId) {
            $reservation = $this->reservations->forOrder($orderId);
            $order = $this->orders->find($orderId);

            if (
                $reservation?->status !== 'awaiting'
                || $order?->status !== OrderModel::STATUS_PENDING_PAYMENT
            ) {
                return false;
            }

            $this->orders->cancelPaymentReservation($order);

            return true;
        });
    }

    /**
     * Reserve the order, slot, ingredients and coupon in one short transaction, or find the ones this cart holds.
     */
    protected function hold(int $cartId, string $method, int $expiresAt, callable $validate): Order
    {
        return $this->carts->withLockedPaymentCart($cartId, function (?Cart $cart) use ($method, $expiresAt, $validate) {
            if (! $cart || (! $cart->is_active && ! $cart->is_buy_now)) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $this->reservations->lockAgenda($cart->channel_id);

            if ($reservation = $this->reservations->forCart($cart->id)) {
                $order = $this->orders->findOrFail($reservation->order_id);

                if (
                    $reservation->status === 'awaiting'
                    && $order->payment->method === $method
                    && ($this->reference($order) || $this->startsAfter($order->shipping_method, $expiresAt))
                ) {
                    return $order;
                }

                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $cart = $validate();

            if (
                ! $cart
                || $cart->payment?->method !== $method
                || ! $this->startsAfter($cart->shipping_method, $expiresAt)
                || ! $this->fulfillment->allowsPayment($method, $cart->channel->code)
            ) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $order = $this->orders->createPaymentReservation((new OrderResource($cart))->jsonSerialize());

            $this->reservations->setPaymentDeadline($this->reservations->forOrder($order->id), $expiresAt);

            return $order;
        });
    }

    /**
     * Save the provider's payment on the order, unless the reservation was released meanwhile.
     */
    protected function attach(int $orderId, array $payment): Order
    {
        return $this->reservations->transaction(function () use ($orderId, $payment) {
            $reservation = $this->reservations->forOrder($orderId);

            if ($reservation?->status !== 'awaiting') {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $order = $this->orders->findOrFail($orderId);
            $order->payment->additional = $order->payment->additional + [
                'checkout_reference' => $payment['reference'],
                'checkout_amount' => $payment['amount'],
                'checkout_currency' => $payment['currency'],
            ];
            $order->payment->save();

            $this->reservations->setPaymentDeadline($reservation, $payment['expires_at']);

            return $order;
        });
    }

    /**
     * Release a reservation the customer was never given a payment for.
     */
    protected function abandon(int $orderId): void
    {
        $this->reservations->transaction(function () use ($orderId) {
            $reservation = $this->reservations->forOrder($orderId);
            $order = $this->orders->find($orderId);

            if (
                $reservation?->status === 'awaiting'
                && $order?->status === OrderModel::STATUS_PENDING_PAYMENT
                && ! $this->reference($order)
            ) {
                $this->orders->cancelPaymentReservation($order);
            }
        });
    }

    /**
     * The provider's identifier for the payment opened on an order.
     */
    protected function reference(Order $order): ?string
    {
        return $order->payment?->additional['checkout_reference'] ?? null;
    }

    /**
     * Whether the payment closes before the kitchen has to have the order ready.
     */
    protected function startsAfter(?string $shippingMethod, int $expiresAt): bool
    {
        return ($this->startsAt($shippingMethod) ?? 0) > $expiresAt;
    }

    /**
     * Match an authenticated provider response to the exact pending order it belongs to.
     */
    protected function matchingOrder(int $orderId, string $channel, string $method, string $reference): ?Order
    {
        $order = $this->orders->find($orderId);
        $payment = $order?->payment;

        return $payment?->method === $method
            && $order->channel?->code === $channel
            && $this->reference($order) === $reference
            ? $order
            : null;
    }
}
