<?php

namespace Webkul\Admin\SystemHealth\Checks;

use Webkul\Core\Contracts\Channel;

class PaymentMethodsCheck extends ChannelSetupCheck
{
    /**
     * The translation key segment naming what this check looks after.
     */
    public function name(): string
    {
        return 'payments';
    }

    /**
     * Whether a channel offers no payment method.
     */
    protected function missingIn(Channel $channel): bool
    {
        return ! $this->active('payment_methods', array_keys(config('payment_methods', [])), $channel);
    }
}
