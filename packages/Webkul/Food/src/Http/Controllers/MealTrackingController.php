<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Contracts\View\View;
use Webkul\Food\Repositories\MealReservationRepository;

class MealTrackingController
{
    /**
     * Show the stage of one meal to whoever holds its signed link, without personal details.
     */
    public function __invoke(int $orderId, MealReservationRepository $reservations): View
    {
        $reservation = $reservations->findOneWhere(['order_id' => $orderId]);

        abort_unless($reservation, 404);

        return view('food::shop.status', ['reservation' => $reservation, 'order' => $reservation->order]);
    }
}
