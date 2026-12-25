<?php

use Webkul\PayGlocal\Payment\PayGlocal;

return [
    'payglocal' => [
        'code' => 'payglocal',
        'title' => 'PayGlocal',
        'description' => 'PayGlocal',
        'class' => PayGlocal::class,
        'active' => false,
        'sandbox' => true,
        'accepted_currencies' => 'USD',
        'sort' => 9,
    ],
];
