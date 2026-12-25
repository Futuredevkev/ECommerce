<?php

use Webkul\Food\Fulfillment;

return [
    [
        'visible' => Fulfillment::class.'::availableToAdmin',
        'key' => 'sales.kitchen',
        'name' => 'food::app.kitchen',
        'route' => 'admin.sales.kitchen.index',
        'sort' => 10,
        'icon' => '',
    ],
    [
        'visible' => Fulfillment::class.'::availableToAdmin',
        'key' => 'catalog.food_modifiers',
        'name' => 'food::app.modifiers',
        'route' => 'admin.catalog.food_modifiers.index',
        'sort' => 6,
        'icon' => '',
    ],
];
