<?php

use Webkul\PayU\Payment\PayU;

return [
    'payu' => [
        'class' => PayU::class,
        'code' => 'payu',
        'title' => 'PayU',
        'description' => 'PayU',
        'active' => false,
        'sandbox' => true,
        'sort' => 3,
    ],
];
