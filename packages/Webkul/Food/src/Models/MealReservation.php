<?php

namespace Webkul\Food\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Food\Contracts\MealReservation as MealReservationContract;

class MealReservation extends Model implements MealReservationContract
{
    /**
     * Fulfillment status changes permitted from each operational state.
     */
    public const NEXT_STATUS = [
        'received' => ['preparing'],
        'preparing' => ['ready'],
        'ready' => ['collected', 'delivered'],
    ];

    /**
     * Values captured when the order is created.
     */
    protected $fillable = ['order_id', 'cart_id', 'channel_id', 'slot_at', 'mode', 'status'];

    /**
     * Keep slot comparisons in UTC.
     */
    protected $casts = ['slot_at' => 'immutable_datetime'];
}
