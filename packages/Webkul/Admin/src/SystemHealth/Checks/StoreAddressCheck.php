<?php

namespace Webkul\Admin\SystemHealth\Checks;

use Webkul\Core\Contracts\Channel;

class StoreAddressCheck extends ChannelSetupCheck
{
    /**
     * The translation key segment naming what this check looks after.
     */
    public function name(): string
    {
        return 'store-address';
    }

    /**
     * Whether a channel's address, printed on invoices and used for tax and pickup, is incomplete.
     */
    protected function missingIn(Channel $channel): bool
    {
        foreach (['address', 'city', 'country'] as $field) {
            if (! core()->getConfigData('sales.shipping.origin.'.$field, $channel->code, $channel->default_locale?->code)) {
                return true;
            }
        }

        return false;
    }
}
