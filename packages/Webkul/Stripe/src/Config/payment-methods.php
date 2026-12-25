<?php

use Webkul\Stripe\Payment\Stripe;

return [
    'stripe' => [
        'class' => Stripe::class,
        'code' => 'stripe',
        'title' => 'Stripe',
        'description' => 'Stripe',
        'active' => false,
        'sandbox' => true,
        'sort' => 1,
    ],
];
