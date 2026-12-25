<?php

namespace Webkul\Stripe\Payment;

use DomainException;
use Illuminate\Http\RedirectResponse;
use Stripe\Checkout\Session;
use Stripe\Exception\InvalidRequestException;
use Webkul\Checkout\Contracts\Cart as CartContract;
use Webkul\Checkout\Facades\Cart;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Fulfillment;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Food\ReservedCheckout;
use Webkul\Sales\Contracts\Order;
use Webkul\Sales\Models\Order as OrderModel;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\OrderTransactionRepository;
use Webkul\Sales\Repositories\UnmatchedPaymentRepository;
use Webkul\Shop\Http\Controllers\API\OnepageController;

class MealCheckout
{
    /**
     * The customer's session stores the order IDs it was redirected to.
     */
    public const SESSION_KEY = 'stripe.meal_checkout';

    /**
     * Provide the provider's minimum thirty-minute session plus time to open it.
     */
    public const SESSION_MINUTES = 31;

    /**
     * Wire Stripe to the gateway-independent meal reservation lifecycle.
     */
    public function __construct(
        protected ReservedCheckout $checkout,
        protected Stripe $stripe,
        protected OrderRepository $orders,
        protected InvoiceRepository $invoices,
        protected OrderTransactionRepository $transactions,
        protected MealReservationRepository $reservations,
    ) {}

    /**
     * Redirect a restaurant cart only after its order, inventory and slot are reserved.
     */
    public function redirect(CartContract $cart): ?RedirectResponse
    {
        if (! $this->checkout->applies($cart)) {
            return null;
        }

        if (
            request()->integer('cart') !== $cart->id
            || ! request()->hasValidSignatureWhileIgnoring(['buy_now'])
        ) {
            throw new FulfillmentUnavailable(trans('food::app.unavailable'));
        }

        $newSession = null;
        $order = $this->checkout->start($cart, 'stripe', function () {
            Cart::refreshCart();
            Cart::collectTotals();
            app(OnepageController::class)->validateOrder();

            return Cart::getCart();
        }, function (Order $order) use (&$newSession) {
            [, $startsAt] = app(Fulfillment::class)->selection($order->shipping_method);
            $expiresAt = now()->addMinutes(self::SESSION_MINUTES)->getTimestamp();

            if ($expiresAt >= $startsAt) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $newSession = $this->stripe->createReservedSession($order, $expiresAt);

            if (
                $newSession->amount_total !== $this->stripe->reservedAmount($order)
                || $newSession->currency !== strtolower($order->base_currency_code)
                || ! $newSession->url
            ) {
                throw new DomainException('Stripe returned an inconsistent reserved checkout.');
            }

            return [
                'reference' => $newSession->id,
                'amount' => $newSession->amount_total,
                'currency' => $newSession->currency,
                'expires_at' => $newSession->expires_at,
            ];
        });

        session()->put(self::SESSION_KEY.'.'.$order->id, $order->payment->additional['checkout_reference']);
        $session = $newSession ?? $this->stripe->reservedSession($order);

        if ($session->status === 'complete') {
            return redirect()->route('stripe.payment.success', ['session_id' => $session->id]);
        }

        if ($session->status === 'expired') {
            $this->expired($session);
        }

        if (! $session->url || $session->status !== 'open') {
            throw new FulfillmentUnavailable(trans('food::app.unavailable'));
        }

        return redirect($session->url);
    }

    /**
     * Read a reserved checkout only when the customer started it in this session.
     */
    public function returningSession(string $reference): ?Session
    {
        $orderId = array_search($reference, session()->get(self::SESSION_KEY, []), true);
        $order = $orderId === false ? null : $this->orders->find($orderId);

        return $order && $this->canReturn($order) ? $this->stripe->reservedSession($order) : null;
    }

    /**
     * Confirm the exact reservation reported paid by Stripe.
     */
    public function settle(object $session): ?Order
    {
        $orderId = (int) ($session->metadata->food_order_id ?? 0);

        if (
            ($session->status ?? null) !== 'complete'
            || ! in_array($session->payment_status, ['paid', 'no_payment_required'], true)
        ) {
            return null;
        }

        return app(UnmatchedPaymentRepository::class)->guard(
            'stripe',
            $session->payment_intent ?? null,
            $this->orders->find($orderId)?->cart_id,
            fn () => $this->stripe->paidAmount($session),
            fn () => $this->confirm($orderId, $session),
        );
    }

    /**
     * Release the slot only after Stripe has definitively closed the unpaid session.
     */
    public function expired(object $session): bool
    {
        return isset($session->metadata->food_order_id)
            && ($session->status ?? null) === 'expired'
            && ($session->payment_status ?? null) === 'unpaid'
            && $this->checkout->release((int) $session->metadata->food_order_id, (string) ($session->metadata->food_channel ?? ''), 'stripe', $session->id);
    }

    /**
     * Expire a checkout explicitly cancelled by the customer who started it.
     */
    public function cancel(int $id): ?Order
    {
        $order = $this->orders->find($id);

        if (
            $order?->isAwaitingCheckoutPayment()
            && $order->payment->method === 'stripe'
            && $this->canReturn($order)
            && session()->get(self::SESSION_KEY.'.'.$id) === $order->payment->additional['checkout_reference']
        ) {
            return $this->reconcileOrder($order);
        }

        return null;
    }

    /**
     * Reconcile missed Stripe webhooks without releasing a payable session.
     */
    public function reconcile(): void
    {
        $this->reservations->eachDuePayment(function ($reservation) {
            $order = $this->orders->find($reservation->order_id);

            if ($order?->payment?->method === 'stripe') {
                try {
                    $this->reconcileOrder($order);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        });
    }

    /**
     * Record the payment on the reserved order and hand it to fulfillment.
     */
    protected function confirm(int $orderId, object $session): ?Order
    {
        return $this->checkout->confirm($orderId, (string) ($session->metadata->food_channel ?? ''), 'stripe', $session->id, function (Order $order) use ($session) {
            if (
                $session->currency !== $order->payment->additional['checkout_currency']
                || $session->amount_total !== $order->payment->additional['checkout_amount']
                || ($session->payment_status === 'paid' && ! $session->payment_intent)
                || ($session->payment_status === 'no_payment_required' && $session->amount_total !== 0)
            ) {
                throw new DomainException('The Stripe payment differs from the reserved order.');
            }

            $order->status = OrderModel::STATUS_PROCESSING;
            $order->save();
            $paymentData = [
                'stripe_session_id' => $session->id,
                'stripe_payment_intent_id' => $session->payment_intent,
                'stripe_payment_status' => $session->payment_status,
            ];
            $order->payment->additional += $paymentData;
            $order->payment->save();

            $invoice = $this->invoices->create([
                'order_id' => $order->id,
                'invoice' => ['items' => $order->items->pluck('qty_to_invoice', 'id')->all()],
            ]);

            if ($session->payment_intent) {
                $this->transactions->create([
                    'transaction_id' => $session->payment_intent,
                    'status' => $session->payment_status,
                    'type' => 'stripe',
                    'payment_method' => 'stripe',
                    'order_id' => $order->id,
                    'invoice_id' => $invoice->id,
                    'amount' => $order->base_grand_total,
                    'data' => json_encode($paymentData),
                ]);
            }

            return true;
        });
    }

    /**
     * Keep a signed-in order bound to the customer who started payment.
     */
    protected function canReturn(Order $order): bool
    {
        return ! $order->customer_id || (int) auth('customer')->id() === (int) $order->customer_id;
    }

    /**
     * Resolve the provider's final state, including a payment racing with expiration.
     */
    protected function reconcileOrder(Order $order): ?Order
    {
        $session = $this->stripe->reservedSession($order);

        if ($session->status === 'open') {
            try {
                $session = $session->expire();
            } catch (InvalidRequestException) {
                $session = $this->stripe->reservedSession($order);
            }
        }

        if ($session->status === 'complete') {
            return $this->settle($session);
        }

        if ($session->status === 'expired') {
            $this->expired($session);
        }

        return null;
    }
}
