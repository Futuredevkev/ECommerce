<?php

use Webkul\Razorpay\Payment\RazorpayPayment;

return [
    'razorpay' => [
        'class' => RazorpayPayment::class,
        'code' => 'razorpay',
        'title' => 'Razorpay',
        'description' => 'Razorpay',
        'active' => false,
        'sandbox' => true,
        'sort' => 2,
    ],
];
