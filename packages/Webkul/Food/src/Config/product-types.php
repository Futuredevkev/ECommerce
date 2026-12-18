<?php

use Webkul\Food\Fulfillment;
use Webkul\Food\Type\Dish;

return [
    'dish' => [
        'visible' => [Fulfillment::class, 'availableToAdmin'],
        'key' => 'dish',
        'name' => 'food::app.dish',
        'class' => Dish::class,
        'sort' => 8,
    ],
];
