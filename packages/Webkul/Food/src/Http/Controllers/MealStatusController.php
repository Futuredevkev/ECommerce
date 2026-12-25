<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Webkul\Food\MealProgress;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Sales\Repositories\OrderRepository;

class MealStatusController
{
    /**
     * Advance the kitchen workflow and return to the board or the order it was advanced from.
     */
    public function __invoke(Request $request, int $orderId, OrderRepository $orders, MealReservationRepository $reservations, MealProgress $progress): RedirectResponse
    {
        abort_unless($reservations->findOneWhere(['order_id' => $orderId]), 404);

        $advanced = $progress->advance($orderId, (string) $request->input('status'));

        abort_if(! $advanced && ! $request->filled('kitchen'), 409);

        $response = $request->filled('kitchen')
            ? redirect()->route('admin.sales.kitchen.index', ['channel' => (string) $request->input('kitchen')])
            : redirect()->route('admin.sales.orders.view', $orderId);

        if (! $advanced) {
            return $response->with('warning', trans('food::app.stale-status'));
        }

        $handedOver = ! $reservations->findOneWhere(['order_id' => $orderId])->nextStatus();

        return $handedOver && $orders->findOrFail($orderId)->canShip()
            ? $response->with('warning', trans('food::app.handoff-open'))
            : $response;
    }
}
