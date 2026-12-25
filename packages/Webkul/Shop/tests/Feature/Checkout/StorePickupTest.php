<?php

use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Models\Order;
use Webkul\Shipping\Facades\Shipping;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * Offer pickup at a store with an address, beside delivery by flat rate.
 */
function offerStorePickup(array $settings = []): void
{
    test()->setConfig([
        'sales.carriers.pickup.active' => '1',
        'sales.carriers.pickup.title' => 'Store pickup',
        'sales.shipping.origin.address' => '18 de Julio 1234',
        'sales.shipping.origin.city' => 'Montevideo',
        'sales.shipping.origin.country' => 'UY',
        'sales.shipping.origin.state' => 'MO',
        'sales.shipping.origin.zipcode' => '11200',
        ...$settings,
    ]);
}

/**
 * Leave only contact details for an order to be collected.
 */
function collectOrder(array $contact = [])
{
    return postJson(route('shop.checkout.onepage.addresses.store'), [
        'pickup' => true,
        'billing' => $contact + ['first_name' => 'Ana', 'last_name' => 'Silva', 'email' => 'ana@example.com', 'phone' => '099123456'],
    ]);
}

// ============================================================================
// Collecting An Order
// ============================================================================

it('should place an order to collect with contact details only', function () {
    offerStorePickup();

    postJson(route('shop.api.checkout.cart.store'), ['product_id' => $this->createSimpleProduct()->id, 'quantity' => 1])->assertOk();

    getJson(route('shop.checkout.onepage.summary'))->assertJsonPath('data.can_pick_up', true)->assertJsonPath('data.is_pickup', false);

    expect(array_keys(collectOrder()->assertOk()->json('data.shippingMethods')))->toBe(['pickup']);

    postJson(route('shop.checkout.onepage.shipping_methods.store'), ['shipping_method' => 'flatrate_flatrate'])->assertForbidden();
    postJson(route('shop.checkout.onepage.shipping_methods.store'), ['shipping_method' => 'pickup_pickup'])->assertOk();
    postJson(route('shop.checkout.onepage.payment_methods.store'), ['payment' => ['method' => 'cashondelivery']])->assertOk();

    getJson(route('shop.checkout.onepage.summary'))->assertJsonPath('data.is_pickup', true);

    $cartId = Cart::getCart()->id;

    postJson(route('shop.checkout.onepage.orders.store'))->assertOk();

    $order = Order::query()->where('cart_id', $cartId)->firstOrFail();

    expect($order->shipping_method)->toBe('pickup_pickup')
        ->and((float) $order->base_shipping_amount)->toBePrice(0)
        ->and($order->billing_address)
        ->first_name->toBe('Ana')
        ->city->toBe('Montevideo')
        ->address->toBe(trans('shop::app.checkout.onepage.address.pickup-address').PHP_EOL.'18 de Julio 1234');
});

it('should offer every shipping method again once the shopper gives an address', function () {
    offerStorePickup();

    postJson(route('shop.api.checkout.cart.store'), ['product_id' => $this->createSimpleProduct()->id, 'quantity' => 1])->assertOk();

    collectOrder()->assertOk();

    $methods = postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => array_merge($this->storefrontAddress(), ['use_for_shipping' => true, 'is_pickup' => true]),
    ])->assertOk()->json('data.shippingMethods');

    expect(array_keys($methods))->toContain('flatrate', 'pickup')
        ->and(Cart::getCart()->isPickup())->toBeFalse();
});

it('should offer pickup in a language the store address was not filled in for', function () {
    offerStorePickup();

    app()->setLocale('es');

    expect(Shipping::pickupAddress())->city->toBe('Montevideo');
});

it('should still ask for the contact details of an order to collect', function () {
    offerStorePickup();

    postJson(route('shop.api.checkout.cart.store'), ['product_id' => $this->createSimpleProduct()->id, 'quantity' => 1])->assertOk();

    collectOrder(['first_name' => '', 'phone' => ''])->assertJsonValidationErrors(['billing.first_name', 'billing.phone'])->assertJsonMissingValidationErrors('billing.address');
});

it('should ask for the whole address where the store cannot hand orders over', function (array $settings) {
    offerStorePickup($settings);

    postJson(route('shop.api.checkout.cart.store'), ['product_id' => $this->createSimpleProduct()->id, 'quantity' => 1])->assertOk();

    getJson(route('shop.checkout.onepage.summary'))->assertJsonPath('data.can_pick_up', false);

    collectOrder()->assertJsonValidationErrors(['billing.address', 'billing.city']);
})->with([
    'pickup switched off' => [['sales.carriers.pickup.active' => '0']],
    'store without an address' => [['sales.shipping.origin.address' => '']],
]);
