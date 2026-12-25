<?php

namespace Webkul\Shipping\Carriers;

use Webkul\Checkout\Models\CartShippingRate;

class StorePickup extends AbstractShipping
{
    /**
     * Shipping method carrier code.
     *
     * @var string
     */
    protected $code = 'pickup';

    /**
     * Shipping method code.
     *
     * @var string
     */
    protected $method = 'pickup_pickup';

    /**
     * Offer to collect the order at the store at no charge.
     */
    public function calculate(): CartShippingRate|false
    {
        if (! $this->isAvailable()) {
            return false;
        }

        $rate = new CartShippingRate;

        $rate->carrier = $this->getCode();
        $rate->carrier_title = $this->getConfigData('title');
        $rate->method = $this->getMethod();
        $rate->method_title = $this->getConfigData('title');
        $rate->method_description = $this->getConfigData('description');
        $rate->price = 0;
        $rate->base_price = 0;

        return $rate;
    }

    /**
     * Whether the store has switched pickup on.
     */
    public function offersPickup(): bool
    {
        return (bool) $this->isAvailable();
    }

    /**
     * Its only method is a pickup.
     */
    public function isPickupMethod(string $method): bool
    {
        return true;
    }
}
