<?php

namespace Webkul\Food\SystemHealth;

use Webkul\Admin\SystemHealth\Checks\ChannelSetupCheck;
use Webkul\Core\Contracts\Channel;
use Webkul\Food\Fulfillment;

class MealServiceCheck extends ChannelSetupCheck
{
    /**
     * Create a new check instance.
     */
    public function __construct(protected Fulfillment $fulfillment) {}

    /**
     * The translation key segment naming what this check looks after.
     */
    public function name(): string
    {
        return 'meal-service';
    }

    /**
     * Whether any channel serves meals.
     */
    public function applies(): bool
    {
        return core()->getAllChannels()->contains(fn (Channel $channel) => $this->fulfillment->enabled($channel->code));
    }

    /**
     * Whether a channel that serves meals has no way to hand them over or to be paid for them.
     */
    protected function missingIn(Channel $channel): bool
    {
        if (! $this->fulfillment->enabled($channel->code)) {
            return false;
        }

        $setting = fn (string $field) => core()->getConfigData('sales.carriers.meal.'.$field, $channel->code);

        $delivers = $setting('delivery')
            && (
                ($setting('country') && $setting('postcodes'))
                || $setting('delivery_zones')
            );

        return (! $setting('pickup') && ! $delivers)
            || ! array_filter(
                $this->active('payment_methods', array_keys(config('payment_methods', [])), $channel),
                fn (string $method) => $this->fulfillment->allowsPayment($method, $channel->code),
            );
    }
}
