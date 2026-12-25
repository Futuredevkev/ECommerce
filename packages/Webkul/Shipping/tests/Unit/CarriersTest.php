<?php

use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\Cart as CartModel;
use Webkul\Checkout\Models\CartAddress;
use Webkul\Checkout\Models\CartItem;
use Webkul\Core\Models\Currency;
use Webkul\Core\Models\CurrencyExchangeRate;
use Webkul\Shipping\Carriers\FlatRate;
use Webkul\Shipping\Carriers\Free;
use Webkul\Shipping\Carriers\StorePickup;
use Webkul\Shipping\Carriers\TableRate;
use Webkul\Shipping\Facades\Shipping;

/**
 * Save the given settings of a carrier, keyed without their `sales.carriers.{code}.` prefix.
 */
function configureCarrier(string $code, array $settings): void
{
    test()->setConfig(collect($settings)->mapWithKeys(fn ($value, $key) => ["sales.carriers.{$code}.{$key}" => $value])->all());
}

/**
 * Make a cart holding the given products and quantities the current one.
 */
function currentCartHolding(array $lines): CartModel
{
    $cart = CartModel::factory()->create();

    CartAddress::factory()->create([
        'cart_id' => $cart->id,
        'address_type' => CartAddress::ADDRESS_TYPE_SHIPPING,
    ]);

    foreach ($lines as [$product, $quantity]) {
        CartItem::factory()->adjustProduct()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'type' => $product->type,
            'quantity' => $quantity,
            'additional' => ['product_id' => $product->id, 'quantity' => $quantity],
        ]);
    }

    Cart::setCart($cart->fresh());

    return $cart;
}

beforeEach(function () {
    configureCarrier('flatrate', [
        'active' => '1',
        'title' => 'Flat Rate',
        'description' => 'Flat Rate Shipping',
        'default_rate' => '10',
        'type' => 'per_unit',
    ]);

    configureCarrier('free', [
        'active' => '1',
        'title' => 'Free Shipping',
        'description' => 'Free Shipping',
    ]);
});

// ============================================================================
// Flat Rate
// ============================================================================

it('should charge the flat rate once per unit of every item that ships', function () {
    currentCartHolding([
        [$this->createSimpleProduct(), 3],
        [$this->createVirtualProduct(), 2],
    ]);

    $rate = (new FlatRate)->calculate();

    expect($rate)
        ->carrier->toBe('flatrate')
        ->method->toBe('flatrate_flatrate')
        ->carrier_title->toBe('Flat Rate')
        ->and((float) $rate->base_price)->toBePrice(30)
        ->and((float) $rate->price)->toBePrice(30);
});

it('should charge the flat rate once per order when it is set up that way', function () {
    configureCarrier('flatrate', ['type' => 'per_order']);

    currentCartHolding([
        [$this->createSimpleProduct(), 3],
    ]);

    expect((float) (new FlatRate)->calculate()->base_price)->toBePrice(10);
});

it('should convert the flat rate into the currency the shopper browses in', function () {
    $product = $this->createSimpleProduct();

    $currency = Currency::factory()->create();

    CurrencyExchangeRate::factory()->create([
        'target_currency' => $currency->id,
        'rate' => 2,
    ]);

    core()->getCurrentChannel()->currencies()->attach($currency->id);

    core()->setCurrentCurrency($currency->code);

    currentCartHolding([
        [$product, 1],
    ]);

    $rate = (new FlatRate)->calculate();

    expect((float) $rate->base_price)->toBePrice(10)
        ->and((float) $rate->price)->toBePrice(20);
});

it('should offer no flat rate while the carrier is switched off', function () {
    configureCarrier('flatrate', ['active' => '0']);

    currentCartHolding([
        [$this->createSimpleProduct(), 1],
    ]);

    expect((new FlatRate)->calculate())->toBeFalse();
});

// ============================================================================
// Free Shipping
// ============================================================================

it('should ship for nothing with the free carrier', function () {
    currentCartHolding([
        [$this->createSimpleProduct(), 3],
    ]);

    $rate = (new Free)->calculate();

    expect($rate)
        ->carrier->toBe('free')
        ->method->toBe('free_free')
        ->and((float) $rate->price)->toBePrice(0)
        ->and((float) $rate->base_price)->toBePrice(0);
});

it('should offer no free shipping while the carrier is switched off', function () {
    configureCarrier('free', ['active' => '0']);

    currentCartHolding([
        [$this->createSimpleProduct(), 1],
    ]);

    expect((new Free)->calculate())->toBeFalse();
});

// ============================================================================
// Rates By Zone, Weight And Amount
// ============================================================================

it('should charge the first row that covers the address, the weight and the subtotal', function (string $country, string $postcode, float $weight, float $subtotal, ?float $price) {
    configureCarrier('tablerate', [
        'active' => '1',
        'title' => 'Courier',
        'rates' => "UY;11*, 20000;;100;0\nUY;11*, 20000;5;0;4.5\nUY;11*;;0;30\nUY;*;5;0;9\n*;*;1;0;50",
    ]);

    $cart = currentCartHolding([
        [$this->createSimpleProduct(), 1],
        [$this->createVirtualProduct(), 1],
    ]);

    $cart->shipping_address->update(['country' => $country, 'postcode' => $postcode]);

    $cart->items->firstWhere('type', 'simple')->update(['total_weight' => $weight, 'base_total' => $subtotal]);
    $cart->items->firstWhere('type', 'virtual')->update(['total_weight' => 900, 'base_total' => 900]);

    Cart::setCart($cart->fresh());

    $rate = (new TableRate)->calculate();

    if ($price === null) {
        expect($rate)->toBeFalse();

        return;
    }

    expect($rate)
        ->method->toBe('tablerate_tablerate')
        ->method_title->toBe('Courier')
        ->and((float) $rate->base_price)->toBePrice($price);
})->with([
    'a light order in the zone' => ['UY', '11 200', 5, 10, 4.5],
    'a heavy order in the zone' => ['UY', '11200', 5.1, 10, 30],
    'an order above the free amount' => ['UY', '20000', 40, 100, 0],
    'the rest of the country' => ['UY', '60000', 5, 10, 9],
    'no row for that weight' => ['UY', '60000', 6, 10, null],
    'any other country' => ['AR', '1425', 1, 10, 50],
    'an address without a postcode' => ['AE', '', 1, 10, 50],
]);

it('should offer no rate by zone while the carrier is switched off or its table is empty', function (array $settings) {
    configureCarrier('tablerate', $settings);

    currentCartHolding([
        [$this->createSimpleProduct(), 1],
    ]);

    expect((new TableRate)->calculate())->toBeFalse();
})->with([
    'switched off' => [['active' => '0', 'rates' => '*;*;;0;5']],
    'empty table' => [['active' => '1', 'rates' => '']],
    'broken row' => [['active' => '1', 'rates' => '*;*;0;5']],
]);

// ============================================================================
// Store Pickup
// ============================================================================

it('should offer no store pickup until the store switches it on', function () {
    expect((new StorePickup)->calculate())->toBeFalse();
});

it('should let the shopper collect the order for nothing', function () {
    configureCarrier('pickup', ['active' => '1', 'title' => 'Main street', 'description' => 'Monday to Friday']);

    expect((new StorePickup)->calculate())
        ->method->toBe('pickup_pickup')
        ->method_title->toBe('Main street')
        ->method_description->toBe('Monday to Friday')
        ->and((float) (new StorePickup)->calculate()->base_price)->toBePrice(0);
});

// ============================================================================
// Rate Collection
// ============================================================================

it('should collect and store the rates of every active carrier for the cart', function () {
    $cart = currentCartHolding([
        [$this->createSimpleProduct(), 2],
    ]);

    $methods = collect(Shipping::collectRates()['shippingMethods']);

    expect($methods->keys()->all())->toContain('flatrate', 'free');

    foreach (['flatrate_flatrate', 'free_free'] as $method) {
        $this->assertDatabaseHas('cart_shipping_rates', [
            'cart_id' => $cart->id,
            'method' => $method,
        ]);
    }

    expect(Shipping::isMethodCodeExists('flatrate_flatrate'))->toBeTrue()
        ->and(Shipping::isMethodCodeExists('courier_overnight'))->toBeFalse();
});

it('should leave a switched off carrier out of the collected rates', function () {
    configureCarrier('flatrate', ['active' => '0']);

    currentCartHolding([
        [$this->createSimpleProduct(), 1],
    ]);

    $methods = collect(Shipping::collectRates()['shippingMethods']);

    expect($methods->keys()->all())->toBe(['free']);
});

it('should collect nothing without a cart', function () {
    expect(Shipping::collectRates())->toBeFalse();
});

it('should list the active shipping methods with their titles', function () {
    $methods = collect(Shipping::getShippingMethods());

    expect($methods->firstWhere('code', 'flatrate'))
        ->method->toBe('flatrate_flatrate')
        ->method_title->toBe('Flat Rate')
        ->and($methods->firstWhere('code', 'free'))
        ->method->toBe('free_free');
});
