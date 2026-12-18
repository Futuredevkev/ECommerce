<?php

namespace Webkul\Food;

use Webkul\Checkout\Contracts\Cart;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Sales\Contracts\Order;
use Webkul\Sales\Models\Order as OrderModel;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;

class ReservedCheckout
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
     * Reserve the resources and persist the provider reference before returning its URL.
     */
    public function start(Cart $cart, string $method, callable $validate, callable $create): Order
    {
        return $this->carts->withLockedPaymentCart($cart->id, function (?Cart $cart) use ($method, $validate, $create) {
            if (! $cart || (! $cart->is_active && ! $cart->is_buy_now)) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $this->reservations->lockChannel($cart->channel_id);

            if ($reservation = $this->reservations->forCart($cart->id)) {
                $order = $this->orders->findOrFail($reservation->order_id);

                if (
                    $reservation->status === 'awaiting'
                    && $order->payment->method === $method
                ) {
                    return $order;
                }

                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $cart = $validate();

            if (
                ! $cart
                || $cart->payment?->method !== $method
                || ! $this->fulfillment->allowsPayment($method, $cart->channel->code)
            ) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $order = $this->orders->createPaymentReservation((new OrderResource($cart))->jsonSerialize());
            $payment = $create($order);
            $order->payment->additional = $order->payment->additional + [
                'checkout_reference' => $payment['reference'],
                'checkout_amount' => $payment['amount'],
                'checkout_currency' => $payment['currency'],
            ];
            $order->payment->save();

            $this->reservations->setPaymentDeadline($this->reservations->forOrder($order->id), $payment['expires_at']);

            return $order;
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
     * Match an authenticated provider response to the exact pending order it belongs to.
     */
    protected function matchingOrder(int $orderId, string $channel, string $method, string $reference): ?Order
    {
        $order = $this->orders->find($orderId);
        $payment = $order?->payment;

        return $payment?->method === $method
            && $order->channel?->code === $channel
            && ($payment->additional['checkout_reference'] ?? null) === $reference
            ? $order
            : null;
    }
}
