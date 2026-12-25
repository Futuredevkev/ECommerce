<?php

namespace Webkul\Shipping;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Webkul\Checkout\Contracts\Cart as CartContract;
use Webkul\Checkout\Facades\Cart;

class Shipping
{
    /**
     * Rates.
     *
     * @var array
     */
    protected $rates = [];

    /**
     * Collects rate from available shipping methods.
     *
     * @return array|bool
     */
    public function collectRates()
    {
        if (! $cart = Cart::getCart()) {
            return false;
        }

        $this->removeAllShippingRates();

        $ratesList = [];

        foreach ($this->carriersFor($cart) as $carrier) {
            if (! $rates = $carrier->calculate()) {
                continue;
            }

            $rates = is_array($rates) ? $rates : [$rates];

            $ratesList[] = $cart->isPickup()
                ? array_filter($rates, fn ($rate) => $carrier->isPickupMethod($rate->method))
                : $rates;
        }

        $this->rates = array_merge(...$ratesList);

        $this->saveAllShippingRates();

        return [
            'shippingMethods' => $this->getGroupedAllShippingRates(),
        ];
    }

    /**
     * Whether the shopper can collect this cart, which also needs the store's own address to tax it by.
     */
    public function offersPickup(?CartContract $cart): bool
    {
        return $cart?->haveStockableItems()
            && $this->pickupAddress()
            && collect($this->carriersFor($cart))->contains(fn ($carrier) => $carrier->offersPickup());
    }

    /**
     * The store's address as the address of an order collected there, or null until it is filled in.
     * A language it was not filled in for takes the one of the channel's default language.
     */
    public function pickupAddress(): ?array
    {
        $origin = fn (string $field) => core()->getConfigData('sales.shipping.origin.'.$field)
            ?: core()->getConfigData('sales.shipping.origin.'.$field, null, core()->getCurrentChannel()->default_locale?->code);

        if (
            ! $origin('address')
            || ! $origin('city')
            || ! $origin('country')
        ) {
            return null;
        }

        return [
            'address' => [trans('shop::app.checkout.onepage.address.pickup-address'), $origin('address')],
            'city' => $origin('city'),
            'state' => $origin('state'),
            'country' => $origin('country'),
            'postcode' => $origin('zipcode'),
        ];
    }

    /**
     * The carriers that take part in a cart, after any package narrowed them down.
     */
    protected function carriersFor(CartContract $cart): array
    {
        $carriers = Config::get('carriers');

        $carriers = Event::until('checkout.shipping.carriers', [$cart, $carriers]) ?? $carriers;

        return array_map(fn (array $carrier) => new $carrier['class'], $carriers);
    }

    /**
     * Remove all shipping rates.
     *
     * @return void
     */
    public function removeAllShippingRates()
    {
        if (! $cart = Cart::getCart()) {
            return;
        }

        $cart->shipping_rates()->delete();

        $this->rates = [];
    }

    /**
     * Save all shipping rates.
     *
     * @return void
     */
    public function saveAllShippingRates()
    {
        if (! $cart = Cart::getCart()) {
            return;
        }

        $shippingAddress = $cart->shipping_address;

        if (! $shippingAddress) {
            return;
        }

        foreach ($this->rates as $rate) {
            $rate->cart_id = $cart->id;
            $rate->cart_address_id = $shippingAddress->id;
            $rate->price_incl_tax = $rate->price;
            $rate->base_price_incl_tax = $rate->base_price;

            $rate->save();
        }
    }

    /**
     * Returns shipping rates, grouped by shipping method.
     *
     * @return array
     */
    public function getGroupedAllShippingRates()
    {
        $rates = [];

        foreach ($this->rates as $rate) {
            if (! isset($rates[$rate->carrier])) {
                $rates[$rate->carrier] = [
                    'carrier_title' => $rate->carrier_title,
                    'rates' => [],
                ];
            }

            $rate['base_formatted_price'] = core()->currency($rate->base_price);

            $rates[$rate->carrier]['rates'][] = $rate;
        }

        return $rates;
    }

    /**
     * Returns active shipping methods.
     *
     * @return array
     */
    public function getShippingMethods()
    {
        $methods = [];

        foreach (Config::get('carriers') as $shippingMethod) {
            $object = new $shippingMethod['class'];

            if (! $object->isAvailable()) {
                continue;
            }

            $methods[] = [
                'code' => $object->getCode(),
                'method' => $object->getMethod(),
                'method_title' => $object->getTitle(),
                'description' => $object->getDescription(),
            ];
        }

        return $methods;
    }

    /**
     * Is method exist in active shipping methods.
     *
     * @param  string  $shippingMethodCode
     * @return bool
     */
    public function isMethodCodeExists($shippingMethodCode)
    {
        $shippingMethods = $this->collectRates()['shippingMethods'] ?? [];

        if (
            empty($shippingMethods)
            || ! $shippingMethods
        ) {
            return false;
        }

        foreach ($shippingMethods as $shippingMethod) {
            foreach ($shippingMethod['rates'] as $rate) {
                if ($rate->method === $shippingMethodCode) {
                    return true;
                }
            }
        }

        return false;
    }
}
