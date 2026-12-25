<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Webkul\Food\Models\MealReservation;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;

class MealStatusController
{
    /**
     * Advance the kitchen workflow without changing the Bagisto payment or shipment state.
     */
    public function __invoke(Request $request, int $orderId, OrderRepository $orders, MealReservationRepository $reservations): RedirectResponse
    {
        $order = $orders->findOrFail($orderId);
        $reservation = $reservations->findOneWhere(['order_id' => $orderId]);

        abort_unless($reservation, 404);

        $next = $this->nextStatus($reservation->mode, $reservation->status);
        $expected = $request->input('status');

        abort_if(
            in_array($order->status, [Order::STATUS_CANCELED, Order::STATUS_CLOSED], true)
            || ! $next
            || $expected !== $reservation->status
            || ! $reservations->advance($orderId, $expected, $next),
            409,
        );

        return redirect()->route('admin.sales.orders.view', $orderId);
    }

    /**
     * Find the next step for this order's fulfillment mode.
     */
    protected function nextStatus(string $mode, string $status): ?string
    {
        $allowed = MealReservation::NEXT_STATUS[$status] ?? [];

        return $status === 'ready'
            ? ($mode === 'pickup' ? 'collected' : 'delivered')
            : ($allowed[0] ?? null);
    }
}
