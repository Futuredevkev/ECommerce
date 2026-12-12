<?php

namespace Webkul\Checkout\Repositories;

use Illuminate\Support\Facades\DB;
use Webkul\Checkout\Contracts\Cart;
use Webkul\Core\Eloquent\Repository;

class CartRepository extends Repository
{
    /**
     * Specify the model class name.
     */
    public function model(): string
    {
        return Cart::class;
    }

    /**
     * Serialize checkout payment and mutations against the same cart row.
     */
    public function lockForPayment(int $id): ?Cart
    {
        return $this->model->newQuery()->lockForUpdate()->find($id);
    }

    /**
     * Run a cart operation with exclusive access to the saved cart.
     */
    public function withLockedPaymentCart(int $id, callable $operation): mixed
    {
        return DB::transaction(fn () => $operation($this->lockForPayment($id)));
    }

    /**
     * Restore a carrier's quoted price before the promotion engine applies discounts.
     */
    public function updateShippingQuote(Cart $cart, float $basePrice, float $price): void
    {
        $rate = $cart->selected_shipping_rate;
        $rate->fill([
            'base_price' => $basePrice,
            'price' => $price,
            'base_price_incl_tax' => $basePrice,
            'price_incl_tax' => $price,
        ]);

        if ($rate->isDirty()) {
            $rate->save();
        }
    }
}
