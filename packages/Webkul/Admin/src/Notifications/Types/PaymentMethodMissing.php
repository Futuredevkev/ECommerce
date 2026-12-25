<?php

namespace Webkul\Admin\Notifications\Types;

class PaymentMethodMissing extends SetupProblem
{
    /**
     * The screen where it is set up.
     */
    public function url(array $data): ?string
    {
        return route('admin.configuration.index', ['slug' => 'sales', 'slug2' => 'payment_methods']);
    }

    /**
     * The translation key segment holding this problem's title.
     */
    protected function name(): string
    {
        return 'payment-method-missing';
    }
}
