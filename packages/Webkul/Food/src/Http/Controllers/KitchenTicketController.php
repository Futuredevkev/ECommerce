<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Contracts\View\View;
use Webkul\Food\Repositories\MealReservationRepository;

class KitchenTicketController
{
    /**
     * Show a meal order as a ticket to print for the kitchen.
     */
    public function __invoke(int $orderId, MealReservationRepository $reservations): View
    {
        $meal = $reservations->with(['order.items', 'order.channel'])->findOneByField('order_id', $orderId);

        abort_unless((bool) $meal, 404);

        return view('food::admin.kitchen-ticket', compact('meal'));
    }
}
