<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Webkul\Food\ReservedCheckout;
use Webkul\Sales\Repositories\OrderRepository;

class MealHoldController
{
    /**
     * Release an unpaid reservation by hand, asking the gateway to close its payment first.
     */
    public function __invoke(int $orderId, OrderRepository $orders, ReservedCheckout $checkout): RedirectResponse
    {
        abort_unless(bouncer()->hasPermission('sales.orders.cancel'), 401);

        $order = $orders->findOrFail($orderId);

        abort_unless($order->isAwaitingCheckoutPayment(), 409);

        try {
            event('food.checkout.payment.close', [$order->payment->method, $order]);
        } catch (\Throwable $exception) {
            report($exception);
        }

        $released = $checkout->releaseUnpaid($orderId) || $orders->findOrFail($orderId)->status === 'canceled';

        return redirect()->route('admin.sales.orders.view', $orderId)
            ->with($released ? 'success' : 'info', trans($released ? 'food::app.hold-released' : 'food::app.hold-paid'));
    }
}
