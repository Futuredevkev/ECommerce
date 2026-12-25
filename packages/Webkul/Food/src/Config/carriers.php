<?php

use Webkul\Food\Carriers\Meal;

return [
    'meal' => [
        'active' => false,
        'pickup' => true,
        'delivery' => false,
        'country' => '',
        'postcodes' => '',
        'delivery_fee' => '0',
        'delivery_minimum' => '0',
        'delivery_zones' => '',
        'opening_time' => '11:00',
        'closing_time' => '21:00',
        'days' => '1,2,3,4,5,6,7',
        'weekly_hours' => '',
        'special_dates' => '',
        'slot_minutes' => '30',
        'capacity' => '8',
        'dish_capacity' => '',
        'low_stock_limit' => '5',
        'notify_status' => true,
        'class' => Meal::class,
    ],
];
