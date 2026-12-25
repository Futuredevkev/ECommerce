<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Webkul\Checkout\Facades\Cart;
use Webkul\PhonePe\Payment\PhonePe;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\UnmatchedPayment;

beforeEach(function () {
    $this->setConfig([
        'sales.payment_methods.phonepe.active' => '1',
        'sales.payment_methods.phonepe.sandbox' => '1',
        'sales.payment_methods.phonepe.merchant_id' => 'test_merchant',
        'sales.payment_methods.phonepe.client_id' => 'test_client_id',
        'sales.payment_methods.phonepe.client_secret' => 'test_client_secret',
    ]);
});

// ============================================================================
// Redirect
// ============================================================================

it('should redirect to the cart when the PhonePe credentials are missing', function () {
    $this->setConfig([
        'sales.payment_methods.phonepe.client_id' => '',
        'sales.payment_methods.phonepe.client_secret' => '',
    ]);

    $response = $this->get(route('phonepe.redirect'));

    $response->assertRedirect(route('shop.checkout.cart.index'));

    $response->assertSessionHas('error');
});

it('should redirect to the cart when the cart is not found', function () {
    Cart::shouldReceive('getCart')->andReturn(null);

    $response = $this->get(route('phonepe.redirect'));

    $response->assertRedirect(route('shop.checkout.cart.index'));

    $response->assertSessionHas('error');
});

it('should send a guest who has to sign in back to checkout instead of starting a PhonePe payment', function () {
    $this->setConfig('sales.checkout.shopping_cart.allow_guest_checkout', '0');

    $this->createCartWithItems('phonepe', ['base_currency_code' => 'INR']);

    $this->mock(PhonePe::class)->makePartial()->shouldNotReceive('initiatePayment');

    $response = $this->get(route('phonepe.redirect'));

    $response->assertRedirect(route('shop.checkout.onepage.index'));
});

it('should refuse a cart in a currency PhonePe does not settle', function () {
    $this->createCartWithItems('phonepe', ['base_currency_code' => 'USD']);

    $response = $this->get(route('phonepe.redirect'));

    $response->assertRedirect(route('shop.checkout.cart.index'));

    $response->assertSessionHas('error');
});

it('should send the shopper to PhonePe once the payment is started', function () {
    $this->createCartWithItems('phonepe', ['base_currency_code' => 'INR']);

    $this->mock(PhonePe::class)->makePartial()
        ->shouldReceive('initiatePayment')
        ->once()
        ->andReturn('https://phonepe.test/pay/order-1');

    $response = $this->get(route('phonepe.redirect'));

    $response->assertRedirect('https://phonepe.test/pay/order-1');
});

it('should redirect to the cart when PhonePe will not start the payment', function () {
    $this->createCartWithItems('phonepe', ['base_currency_code' => 'INR']);

    $this->mock(PhonePe::class)->makePartial()
        ->shouldReceive('initiatePayment')
        ->andReturn(null);

    $response = $this->get(route('phonepe.redirect'));

    $response->assertRedirect(route('shop.checkout.cart.index'));

    $response->assertSessionHas('error');
});

// ============================================================================
// Payments Without An Order
// ============================================================================

it('should record a completed payment only when no order holds it', function (string $route, int $extra, ?string $reference, int $recorded) {
    $cart = $this->createCartWithItems('phonepe', ['base_currency_code' => 'INR']);

    $amount = (int) round($cart->base_grand_total * 100) + $extra;

    $this->mock(PhonePe::class)->makePartial()->shouldReceive('checkPaymentStatus')->andReturn([
        'data' => [
            'state' => 'COMPLETED',
            'amount' => $amount,
            'metaInfo' => ['udf1' => $cart->id],
            'paymentDetails' => [['transactionId' => $reference]],
        ],
        'raw' => [],
    ]);

    $route === 'webhook'
        ? $this->postJson(route('phonepe.webhook'), ['payload' => ['merchantOrderId' => 'MO-'.$cart->id, 'state' => 'COMPLETED']])->assertOk()
        : $this->get(route('phonepe.callback', ['merchantOrderId' => 'MO-'.$cart->id]))->assertRedirect();

    $payments = UnmatchedPayment::query()->where('cart_id', $cart->id)->get();

    expect(Order::query()->where('cart_id', $cart->id)->count())->toBe(1 - $recorded)
        ->and($payments)->toHaveCount($recorded)
        ->and($payments->every(fn ($payment) => $payment->transaction_id === ($reference ?? 'MO-'.$cart->id)
            && abs($payment->amount - $amount / 100) < 0.01))->toBeTrue();
})->with([
    'matching webhook' => ['webhook', 0, 'T-1', 0],
    'matching callback' => ['callback', 0, 'T-1', 0],
    'matching without a reference' => ['webhook', 0, null, 0],
    'differing webhook' => ['webhook', 500, 'T-1', 1],
    'differing callback' => ['callback', 500, null, 1],
]);

// ============================================================================
// Returning From PhonePe
// ============================================================================

it('should show the shopper the order their return placed', function () {
    $cart = $this->createCartWithItems('phonepe', ['base_currency_code' => 'INR']);

    $this->mock(PhonePe::class)->makePartial()->shouldReceive('checkPaymentStatus')->andReturn([
        'data' => [
            'state' => 'COMPLETED',
            'amount' => (int) round($cart->base_grand_total * 100),
            'metaInfo' => ['udf1' => $cart->id],
            'paymentDetails' => [['transactionId' => 'T-1']],
        ],
        'raw' => [],
    ]);

    $response = $this->get(route('phonepe.callback', ['merchantOrderId' => 'MO-1']));

    $response->assertRedirect(route('shop.checkout.onepage.success'))
        ->assertSessionHas('order_id', Order::query()->where('cart_id', $cart->id)->sole()->id);
});

it('should not settle a payment while another report of it is being settled', function () {
    $cart = $this->createCartWithItems('phonepe', ['base_currency_code' => 'INR']);

    $this->mock(PhonePe::class)->makePartial()->shouldReceive('checkPaymentStatus')->andReturn([
        'data' => [
            'state' => 'COMPLETED',
            'amount' => (int) round($cart->base_grand_total * 100),
            'metaInfo' => ['udf1' => $cart->id],
        ],
        'raw' => [],
    ]);

    Sleep::fake(syncWithCarbon: true);

    $lock = Cache::lock('phonepe.order.'.$cart->id, 60);
    $lock->get();

    $this->postJson(route('phonepe.webhook'), ['payload' => ['merchantOrderId' => 'MO-1', 'state' => 'COMPLETED']])->assertServerError();

    $lock->release();

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse();
});
