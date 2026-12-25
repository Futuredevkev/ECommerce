<?php

namespace Webkul\Shipping\Carriers;

use Illuminate\Support\Collection;
use Webkul\Checkout\Contracts\CartAddress;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\CartShippingRate;
use Webkul\Shipping\PostcodeList;

class TableRate extends AbstractShipping
{
    /**
     * Shipping method carrier code.
     *
     * @var string
     */
    protected $code = 'tablerate';

    /**
     * Shipping method code.
     *
     * @var string
     */
    protected $method = 'tablerate_tablerate';

    /**
     * Charge the first row that covers the address, the weight and the subtotal of what ships.
     */
    public function calculate(): CartShippingRate|false
    {
        if (
            ! $this->isAvailable()
            || ! $address = Cart::getCart()?->shipping_address
        ) {
            return false;
        }

        $items = Cart::getCart()->items->filter(fn ($item) => $item->getTypeInstance()->isStockable());

        $price = $this->priceFor($address, (float) $items->sum('total_weight'), (float) $items->sum('base_total'));

        if ($price === null) {
            return false;
        }

        $rate = new CartShippingRate;

        $rate->carrier = $this->getCode();
        $rate->carrier_title = $this->getConfigData('title');
        $rate->method = $this->getMethod();
        $rate->method_title = $this->getConfigData('title');
        $rate->method_description = $this->getConfigData('description');
        $rate->price = core()->convertPrice($price);
        $rate->base_price = $price;

        return $rate;
    }

    /**
     * The price of the first matching row in the base currency, or null when the table covers none.
     */
    protected function priceFor(CartAddress $address, float $weight, float $subtotal): ?float
    {
        $row = $this->rows()->first(fn (array $row) => in_array(strtoupper($row[0]), ['*', strtoupper((string) $address->country)], true)
            && PostcodeList::matches($row[1], (string) $address->postcode)
            && ($row[2] === '' || $weight <= (float) $row[2])
            && $subtotal >= (float) $row[3]);

        return $row ? (float) $row[4] : null;
    }

    /**
     * The table, one row per line: country, postcodes, weight limit, minimum subtotal and price.
     */
    protected function rows(): Collection
    {
        return collect(preg_split('/\R/', (string) $this->getConfigData('rates')))
            ->map(fn (string $line) => array_map('trim', explode(';', $line)))
            ->filter(fn (array $row) => count($row) === 5 && is_numeric($row[4]));
    }
}
