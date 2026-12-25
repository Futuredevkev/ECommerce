<?php

use Webkul\Paypal\Payment\SmartButton;
use Webkul\Paypal\Payment\Standard;

return [
    'paypal_smart_button' => [
        'class' => SmartButton::class,
        'code' => 'paypal_smart_button',
        'title' => 'PayPal Smart Button',
        'description' => 'PayPal',
        'active' => false,
        'accepted_currencies' => 'USD',
        'sandbox' => true,
        'sort' => 5,
    ],

    'paypal_standard' => [
        'class' => Standard::class,
        'code' => 'paypal_standard',
        'title' => 'PayPal Standard',
        'description' => 'PayPal Standard',
        'active' => false,
        'sandbox' => true,
        'sort' => 6,
    ],
];
