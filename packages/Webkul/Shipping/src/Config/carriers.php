<?php

use Webkul\Shipping\Carriers\FlatRate;
use Webkul\Shipping\Carriers\Free;
use Webkul\Shipping\Carriers\StorePickup;
use Webkul\Shipping\Carriers\TableRate;

return [
    'flatrate' => [
        'code' => 'flatrate',
        'title' => 'Flat Rate',
        'description' => 'Flat Rate Shipping',
        'active' => true,
        'default_rate' => '10',
        'type' => 'per_unit',
        'class' => FlatRate::class,
    ],

    'free' => [
        'code' => 'free',
        'title' => 'Free Shipping',
        'description' => 'Free Shipping',
        'active' => true,
        'default_rate' => '0',
        'class' => Free::class,
    ],

    'tablerate' => [
        'code' => 'tablerate',
        'title' => 'Shipping',
        'description' => 'Delivery to your address',
        'active' => false,
        'rates' => '',
        'class' => TableRate::class,
    ],

    'pickup' => [
        'code' => 'pickup',
        'title' => 'Store Pickup',
        'description' => 'Collect your order at the store',
        'active' => false,
        'class' => StorePickup::class,
    ],
];
