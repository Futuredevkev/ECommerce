<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Stripe\Exception\UnknownApiErrorException;
use Webkul\CartRule\Models\CartRule;
use Webkul\CartRule\Models\CartRuleCoupon;
use Webkul\Checkout\Facades\Cart as CartFacade;
use Webkul\Checkout\Models\Cart;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\CoreConfig;
use Webkul\Food\Fulfillment;
use Webkul\Food\Models\MealReservation;
use Webkul\Notification\Models\Notification;
use Webkul\Payment\Contracts\CheckoutReservations;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\OrderTransaction;
use Webkul\Sales\Models\Refund;
use Webkul\Sales\Models\UnmatchedPayment;
use Webkul\Sales\Repositories\RefundRepository;
use Webkul\Stripe\Payment\MealCheckout;
use Webkul\Stripe\Payment\Stripe;
use Webkul\User\Models\Admin;

/**
 * Post an event to the webhook, signed the way Stripe signs it with the given secret.
 */
function postStripeWebhookEvent(string $type, array $object, string $secret = 'whsec_test_bagisto'): TestResponse
{
    $payload = json_encode([
        'id' => 'evt_'.Str::random(14),
        'object' => 'event',
        'type' => $type,
        'data' => ['object' => $object],
    ]);

    $timestamp = time();

    return test()->call('POST', route('stripe.webhook'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret),
    ], $payload);
}

/**
 * Build the checkout session Stripe reports once the payment for a cart has gone through.
 */
function paidStripeCheckoutSession(Cart $cart, array $overrides = []): array
{
    return array_merge([
        'id' => 'cs_test_'.$cart->id,
        'currency' => strtolower($cart->base_currency_code),
        'amount_total' => (int) round($cart->base_grand_total * 10 ** core()->getBaseCurrency()->decimal),
        'object' => 'checkout.session',
        'payment_intent' => 'pi_test_'.$cart->id,
        'payment_status' => 'paid',
        'metadata' => [
            'cart_id' => (string) $cart->id,
            'base_grand_total' => (string) $cart->base_grand_total,
        ],
    ], $overrides);
}

/**
 * Build the list Stripe answers a search for checkout sessions with.
 */
function stripeCheckoutSessionList(array $sessions = []): array
{
    return [
        'object' => 'list',
        'data' => $sessions,
        'has_more' => false,
        'url' => '/v1/checkout/sessions',
    ];
}

/**
 * Place an order through the webhook for a new cart paid with Stripe.
 */
function placeStripeOrderByWebhook(): Order
{
    $cart = test()->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart))->assertOk();

    return Order::query()->where('cart_id', $cart->id)->firstOrFail();
}

/**
 * Build the charge Stripe reports once some or all of an order's payment is refunded.
 */
function refundedStripeCharge(Order $order, float $refunded): array
{
    $unit = 10 ** (core()->getBaseCurrency()->decimal ?? 2);

    return [
        'id' => 'ch_test_'.$order->id,
        'object' => 'charge',
        'payment_intent' => 'pi_test_'.$order->cart_id,
        'currency' => strtolower($order->base_currency_code),
        'amount' => (int) round($order->base_grand_total * $unit),
        'amount_refunded' => (int) round($refunded * $unit),
        'refunded' => round($refunded, 2) >= round((float) $order->base_grand_total, 2),
    ];
}

/**
 * Prepare a delivered restaurant cart using the native promotion and shipping APIs.
 */
function stripeMealCart(): array
{
    test()->travelTo(now()->startOfDay()->addHours(10));
    $cart = test()->createCartWithItems('stripe', [], ['price' => ['float_value' => 20]]);
    $address = $cart->shipping_address;

    test()->setConfig([
        'sales.carriers.meal.active' => '1',
        'sales.carriers.meal.capacity' => '1',
        'sales.carriers.meal.delivery' => '1',
        'sales.carriers.meal.delivery_fee' => '4.25',
        'sales.carriers.meal.country' => $address->country,
        'sales.carriers.meal.postcodes' => $address->postcode,
        'sales.carriers.meal.opening_time' => '12:00',
        'sales.carriers.meal.closing_time' => '12:30',
    ]);
    test()->actingAs($cart->customer, 'customer');

    $rule = CartRule::factory()->create([
        'coupon_type' => 1, 'action_type' => 'by_percent', 'discount_amount' => 25,
        'status' => 1, 'usage_per_customer' => 1, 'times_used' => 0,
    ]);
    $rule->cart_rule_channels()->attach($cart->channel_id);
    $rule->cart_rule_customer_groups()->attach($cart->customer->customer_group_id);
    $coupon = CartRuleCoupon::factory()->create([
        'cart_rule_id' => $rule->id, 'code' => 'MEALSTRIPE', 'usage_limit' => 1,
        'usage_per_customer' => 1, 'times_used' => 0, 'is_primary' => 1,
    ]);

    $food = app(Fulfillment::class);
    $slot = $food->available($cart->channel_id, $cart->channel->code)->first();
    $method = $food->method('delivery', $slot);

    test()->postJson(route('shop.checkout.onepage.shipping_methods.store'), ['shipping_method' => $method])->assertOk();
    test()->postJson(route('shop.api.checkout.cart.coupon.apply'), ['code' => $coupon->code])->assertOk();
    CartFacade::collectTotals();

    return [$cart->fresh(), $coupon, $slot];
}

/**
 * Create the Stripe Checkout fixture with the cart's expected total.
 */
function stripeMealSession(Cart $cart): array
{
    return [
        'id' => 'cs_test_meal',
        'object' => 'checkout.session',
        'url' => 'https://checkout.stripe.test/pay/cs_test_meal',
        'status' => 'open',
        'payment_status' => 'unpaid',
        'payment_intent' => null,
        'amount_total' => (int) round($cart->base_grand_total * 10 ** core()->getBaseCurrency()->decimal),
        'currency' => strtolower($cart->base_currency_code),
        'expires_at' => now()->addMinutes(31)->timestamp,
    ];
}

/**
 * Take a meal order through a reserved checkout to the moment Stripe reports it paid.
 */
function paidStripeMealOrder(): array
{
    [$cart, , $slot] = stripeMealCart();
    $session = stripeMealSession($cart);

    test()->fakeStripeApi(['POST /v1/checkout/sessions' => [200, $session]]);
    test()->get(test()->postJson(route('shop.checkout.onepage.orders.store'))->json('data.redirect_url'));

    $order = Order::query()->where('cart_id', $cart->id)->sole();
    $paid = array_merge($session, [
        'status' => 'complete',
        'payment_status' => 'paid',
        'payment_intent' => 'pi_test_meal',
        'metadata' => ['food_order_id' => (string) $order->id, 'food_channel' => $cart->channel->code],
    ]);

    return [$order, $paid, $slot];
}

beforeEach(function () {
    $this->setConfig([
        'sales.payment_methods.stripe.active' => '1',
        'sales.payment_methods.stripe.sandbox' => '1',
        'sales.payment_methods.stripe.api_test_key' => 'sk_test_fake_key',
        'sales.payment_methods.stripe.api_test_publishable_key' => 'pk_test_fake_key',
        'sales.payment_methods.stripe.webhook_test_secret' => 'whsec_test_bagisto',
    ]);

    $this->fakeStripeApi([
        'GET /v1/checkout/sessions' => [200, stripeCheckoutSessionList()],
    ]);
});

// ============================================================================
// Reserved Meal Payments
// ============================================================================

it('reserves the last meal slot and a limited coupon before redirecting to Stripe and settles it once', function () {
    [$cart, $coupon, $slot] = stripeMealCart();
    $session = stripeMealSession($cart);
    $client = $this->fakeStripeApi([
        'POST /v1/checkout/sessions' => [200, $session],
        'GET /v1/checkout/sessions/cs_test_meal' => [200, $session],
    ]);
    $this->get(route('stripe.standard.redirect'))->assertRedirect(route('shop.checkout.cart.index'));
    expect($client->requestsTo('POST', '/v1/checkout/sessions'))->toBeEmpty();

    $redirect = $this->postJson(route('shop.checkout.onepage.orders.store'))->assertOk()->json('data.redirect_url');
    $this->get($redirect)->assertRedirect($session['url']);
    $order = Order::query()->where('cart_id', $cart->id)->sole();
    $request = $client->requestsTo('POST', '/v1/checkout/sessions')[0]['params'];
    $session['metadata'] = $request['metadata'];

    expect($order->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($order->coupon_code)->toBe($coupon->code)
        ->and((float) $order->base_discount_amount)->toBePrice(5)
        ->and((float) $order->base_shipping_amount)->toBePrice(4.25)
        ->and($request['line_items'][0]['price_data']['unit_amount'])->toBe(1925)
        ->and($order->canCancel())->toBeFalse()
        ->and($order->canInvoice())->toBeFalse()
        ->and($order->canShip())->toBeFalse()
        ->and($coupon->fresh()->times_used)->toBe(1)
        ->and(app(Fulfillment::class)->available($cart->channel_id, $cart->channel->code)->has($slot->timestamp))->toBeFalse();

    $this->assertDatabaseHas('meal_reservations', ['order_id' => $order->id, 'status' => 'awaiting']);

    $this->deleteJson(route('shop.api.checkout.cart.coupon.remove'))->assertConflict();
    $retry = $this->postJson(route('shop.checkout.onepage.orders.store'))->assertOk()->json('data.redirect_url');
    $this->get($retry)->assertRedirect($session['url']);
    expect($client->requestsTo('POST', '/v1/checkout/sessions'))->toHaveCount(1);

    $paid = array_replace($session, ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_test_meal']);
    postStripeWebhookEvent('checkout.session.completed', $paid, 'incorrect')->assertStatus(400);
    postStripeWebhookEvent('checkout.session.completed', array_replace($paid, ['amount_total' => 100]))->assertStatus(500);
    $invoiceAttempt = 0;
    Event::listen('sales.invoice.save.before', function () use (&$invoiceAttempt) {
        if (++$invoiceAttempt === 1) {
            throw new RuntimeException('Test invoice interruption');
        }
    });
    postStripeWebhookEvent('checkout.session.completed', $paid)->assertStatus(500);
    expect($order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
    $this->assertDatabaseHas('meal_reservations', ['order_id' => $order->id, 'status' => 'awaiting']);
    postStripeWebhookEvent('checkout.session.completed', $paid)->assertOk()->assertJsonPath('status', 'order_placed');
    postStripeWebhookEvent('checkout.session.completed', $paid)->assertOk()->assertJsonPath('status', 'order_placed');
    postStripeWebhookEvent('checkout.session.expired', array_replace($session, ['status' => 'expired']))
        ->assertOk()->assertJsonPath('status', 'ignored');

    expect(OrderTransaction::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and($order->invoices()->count())->toBe(1)
        ->and($cart->fresh()->is_active)->toBeFalsy()
        ->and($coupon->fresh()->times_used)->toBe(1);
    $this->assertDatabaseHas('meal_reservations', ['order_id' => $order->id, 'status' => 'received']);

    $this->fakeStripeApi(['GET /v1/checkout/sessions/cs_test_meal' => [200, $paid]]);
    $this->get(route('stripe.payment.success', ['session_id' => $paid['id']]))
        ->assertRedirect(route('shop.checkout.onepage.success'));
});

it('releases the reservation of a failed gateway request and releases a closed meal checkout without consuming a coupon', function (bool $abandoned) {
    [$cart, $coupon, $slot] = stripeMealCart();
    $session = stripeMealSession($cart);
    $this->fakeStripeApi(['POST /v1/checkout/sessions' => [500, ['error' => ['message' => 'Expected test failure']]]]);

    $redirect = $this->postJson(route('shop.checkout.onepage.orders.store'))->assertOk()->json('data.redirect_url');
    $this->get($redirect)->assertRedirect(route('shop.checkout.cart.index'));
    $failed = Order::query()->where('cart_id', $cart->id)->sole();
    expect($failed->status)->toBe(Order::STATUS_CANCELED)
        ->and(app(Fulfillment::class)->available($cart->channel_id, $cart->channel->code)->has($slot->timestamp))->toBeTrue()
        ->and($coupon->fresh()->times_used)->toBe(0);

    $client = $this->fakeStripeApi(['POST /v1/checkout/sessions' => [200, $session]]);
    $this->get($redirect)->assertRedirect($session['url']);
    $order = Order::query()->where('cart_id', $cart->id)->whereKeyNot($failed->id)->sole();
    $session['metadata'] = $client->requestsTo('POST', '/v1/checkout/sessions')[0]['params']['metadata'];
    $expired = array_replace($session, ['status' => 'expired', 'url' => null]);
    $this->fakeStripeApi([
        'GET /v1/checkout/sessions/cs_test_meal' => [200, $abandoned ? $expired : $session],
        'POST /v1/checkout/sessions/cs_test_meal/expire' => [200, $expired],
    ]);

    if ($abandoned) {
        $this->travel(32)->minutes();
        app(MealCheckout::class)->reconcile();
    } else {
        $cancel = $client->requestsTo('POST', '/v1/checkout/sessions')[0]['params']['cancel_url'];
        $this->get($cancel)->assertRedirect(route('shop.checkout.cart.index'));
    }

    postStripeWebhookEvent('checkout.session.expired', $expired)->assertOk()->assertJsonPath('status', 'ignored');

    expect($order->fresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and($coupon->fresh()->times_used)->toBe(0)
        ->and($cart->fresh()->is_active)->toBeTruthy()
        ->and(app(Fulfillment::class)->available($cart->channel_id, $cart->channel->code)->has($slot->timestamp))->toBeTrue();
})->with(['cancelled' => [false], 'abandoned' => [true]]);

it('asks Stripe for the payment without holding a row of the store', function () {
    [$cart] = stripeMealCart();
    $client = $this->fakeStripeApi(['POST /v1/checkout/sessions' => [200, stripeMealSession($cart)]]);
    $outside = DB::transactionLevel();

    $this->get($this->postJson(route('shop.checkout.onepage.orders.store'))->json('data.redirect_url'));

    expect($client->requestsTo('POST', '/v1/checkout/sessions')[0]['transactions'])->toBe($outside);
});

it('serializes bookings without locking the channel the whole store reads', function () {
    [$cart] = stripeMealCart();

    $this->fakeStripeApi(['POST /v1/checkout/sessions' => [200, stripeMealSession($cart)]]);

    $redirect = $this->postJson(route('shop.checkout.onepage.orders.store'))->json('data.redirect_url');

    DB::enableQueryLog();

    $this->get($redirect);

    $locks = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains(strtolower($sql), 'for update'));

    expect($locks->filter(fn ($sql) => preg_match('/from [`"]channels[`"]/', $sql)))->toBeEmpty()
        ->and($locks->filter(fn ($sql) => str_contains($sql, 'meal_agendas')))->not->toBeEmpty();
});

it('releases a reservation left without a payment once its deadline passes', function () {
    [$order, , $slot] = paidStripeMealOrder();

    $order->payment->additional = ['checkout_reserved' => true];
    $order->payment->save();

    $this->travel(32)->minutes();

    app(MealCheckout::class)->reconcile();

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and(app(Fulfillment::class)->available($order->channel_id, $order->channel->code)->contains(fn ($free) => $free->equalTo($slot)))->toBeTrue();
});

it('lets the merchant release an unpaid meal Stripe can no longer answer for', function () {
    [$order, , $slot] = paidStripeMealOrder();

    $this->fakeStripeApi();
    $this->actingAs(Admin::factory()->create(), 'admin');

    expect(view('food::admin.order-fulfillment', ['order' => $order, 'reservation' => MealReservation::query()->where('order_id', $order->id)->sole()])->render())
        ->toContain(route('admin.sales.orders.meal_hold', $order->id));

    $this->post(route('admin.sales.orders.meal_hold', $order->id))
        ->assertRedirect(route('admin.sales.orders.view', $order->id))
        ->assertSessionHas('success', trans('food::app.hold-released'));

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and(app(Fulfillment::class)->available($order->channel_id, $order->channel->code)->contains(fn ($free) => $free->equalTo($slot)))->toBeTrue();

    $this->post(route('admin.sales.orders.meal_hold', $order->id))->assertConflict();
});

it('confirms the meal instead of releasing it when Stripe already took the payment', function () {
    [$order, $paid] = paidStripeMealOrder();

    $this->fakeStripeApi(['GET /v1/checkout/sessions/cs_test_meal' => [200, $paid]]);
    $this->actingAs(Admin::factory()->create(), 'admin');

    $this->post(route('admin.sales.orders.meal_hold', $order->id))->assertSessionHas('info', trans('food::app.hold-paid'));

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING);
});

it('releases the slot and stops the kitchen once a paid meal is refunded in full', function () {
    [$order, $paid, $slot] = paidStripeMealOrder();

    postStripeWebhookEvent('checkout.session.completed', $paid)->assertJsonPath('status', 'order_placed');

    $order->refresh();

    app(RefundRepository::class)->create(['order_id' => $order->id, 'refund' => [
        'items' => $order->items->mapWithKeys(fn ($item) => [$item->id => $item->qty_to_refund])->all(),
        'shipping' => $order->base_shipping_invoiced,
        'adjustment_refund' => 0,
        'adjustment_fee' => 0,
    ]]);

    $this->actingAs(Admin::factory()->create(), 'admin');
    $this->post(route('admin.sales.orders.meal_status', $order->id), ['status' => 'received'])->assertConflict();

    expect($order->refresh()->status)->toBe(Order::STATUS_CLOSED)
        ->and(MealReservation::query()->where('order_id', $order->id)->sole()->status)->toBe('cancelled')
        ->and(app(Fulfillment::class)->available($order->channel_id, $order->channel->code)->contains(fn ($free) => $free->equalTo($slot)))->toBeTrue();
});

it('keeps the slot of a paid meal refunded only in part', function () {
    [$order, $paid] = paidStripeMealOrder();

    postStripeWebhookEvent('checkout.session.completed', $paid)->assertJsonPath('status', 'order_placed');

    app(RefundRepository::class)->create(['order_id' => $order->id, 'refund' => [
        'items' => [],
        'shipping' => 0,
        'adjustment_refund' => 1,
        'adjustment_fee' => 0,
    ]]);

    expect(MealReservation::query()->where('order_id', $order->id)->sole()->status)->toBe('received');
});

it('records a payment for a meal whose reservation was already released', function () {
    [$order, $paid] = paidStripeMealOrder();

    MealReservation::query()->where('order_id', $order->id)->update(['status' => 'cancelled']);

    postStripeWebhookEvent('checkout.session.completed', $paid)->assertJsonPath('status', 'order_not_placed');

    expect(UnmatchedPayment::query()->where('transaction_id', 'pi_test_meal')->sole())
        ->cart_id->toBe($order->cart_id)
        ->order_id->toBe($order->id);
});

// ============================================================================
// Payments Without An Order
// ============================================================================

it('records a paid checkout that no longer matches its cart once and tells the merchant', function () {
    $cart = $this->createCartWithItems('stripe');
    $session = paidStripeCheckoutSession($cart, ['amount_total' => 1 + (int) round($cart->base_grand_total * 100)]);

    postStripeWebhookEvent('checkout.session.completed', $session)->assertJsonPath('status', 'order_not_placed');
    postStripeWebhookEvent('checkout.session.completed', $session)->assertJsonPath('status', 'order_not_placed');

    $payment = UnmatchedPayment::query()->where('transaction_id', $session['payment_intent'])->sole();

    expect($payment)
        ->payment_method->toBe('stripe')
        ->status->toBe(UnmatchedPayment::STATUS_PENDING)
        ->cart_id->toBe($cart->id)
        ->order_id->toBeNull()
        ->customer_email->toBe($cart->customer_email)
        ->and((float) $payment->amount)->toBePrice($session['amount_total'] / 100)
        ->and(Notification::query()->where('type', 'payment.unmatched')->get()->where('data.unmatched_payment_id', $payment->id))->toHaveCount(1);
});

it('records a second payment for a cart that already has its order', function () {
    $order = placeStripeOrderByWebhook();
    $cart = Cart::query()->find($order->cart_id);

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart, [
        'id' => 'cs_test_second',
        'payment_intent' => 'pi_test_second_'.$cart->id,
    ]))->assertJsonPath('status', 'order_not_placed');

    expect(UnmatchedPayment::query()->where('cart_id', $cart->id)->sole())
        ->transaction_id->toBe('pi_test_second_'.$cart->id)
        ->order_id->toBe($order->id);
});

it('closes a recorded payment once an order holds it', function () {
    $cart = $this->createCartWithItems('stripe');
    $session = paidStripeCheckoutSession($cart);

    $cart->update(['is_active' => false]);
    postStripeWebhookEvent('checkout.session.completed', $session)->assertJsonPath('status', 'order_not_placed');

    $cart->update(['is_active' => true]);
    postStripeWebhookEvent('checkout.session.completed', $session)->assertJsonPath('status', 'order_placed');

    expect(UnmatchedPayment::query()->where('cart_id', $cart->id)->sole()->status)->toBe(UnmatchedPayment::STATUS_RESOLVED);
});

it('closes a recorded payment once Stripe refunds all of it', function () {
    $cart = $this->createCartWithItems('stripe');
    $session = paidStripeCheckoutSession($cart, ['amount_total' => 100]);

    $this->fakeStripeApi(['GET /v1/checkout/sessions' => [200, stripeCheckoutSessionList([$session])]]);
    postStripeWebhookEvent('checkout.session.completed', $session)->assertJsonPath('status', 'order_not_placed');

    postStripeWebhookEvent('charge.refunded', [
        'id' => 'ch_test_unmatched',
        'object' => 'charge',
        'payment_intent' => $session['payment_intent'],
        'currency' => $session['currency'],
        'amount' => 100,
        'amount_refunded' => 100,
        'refunded' => true,
    ])->assertJsonPath('status', 'order_not_found');

    expect(UnmatchedPayment::query()->where('cart_id', $cart->id)->sole()->status)->toBe(UnmatchedPayment::STATUS_RESOLVED);
});

it('records nothing for a paid checkout that became an order', function () {
    $order = placeStripeOrderByWebhook();

    expect(UnmatchedPayment::query()->where('cart_id', $order->cart_id)->exists())->toBeFalse();
});

// ============================================================================
// Signatures
// ============================================================================

it('should refuse an event Stripe did not sign with the configured secret', function () {
    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart), 'whsec_someone_else')
        ->assertBadRequest();

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse();
});

it('should refuse an event without a signature', function () {
    $cart = $this->createCartWithItems('stripe');

    $this->call('POST', route('stripe.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
        'id' => 'evt_test_unsigned',
        'object' => 'event',
        'type' => 'checkout.session.completed',
        'data' => ['object' => paidStripeCheckoutSession($cart)],
    ]))
        ->assertBadRequest()
        ->assertJsonPath('status', 'invalid_signature');

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse();
});

it('should refuse every event while no signing secret is set', function () {
    $this->setConfig('sales.payment_methods.stripe.webhook_test_secret', '');

    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart), '')
        ->assertBadRequest();

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse();
});

it('should acknowledge an event it has nothing to do for', function () {
    postStripeWebhookEvent('payment_intent.created', [
        'id' => 'pi_test_ignored',
        'object' => 'payment_intent',
    ])
        ->assertOk()
        ->assertJsonPath('status', 'ignored');
});

// ============================================================================
// Checkout Sessions
// ============================================================================

it('should place the order for a paid checkout the customer never came back from', function () {
    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart))
        ->assertOk()
        ->assertJsonPath('status', 'order_placed');

    $order = Order::query()->where('cart_id', $cart->id)->first();

    expect($order)->not->toBeNull()
        ->and($order->status)->toBe(Order::STATUS_PROCESSING)
        ->and($order->invoices)->toHaveCount(1)
        ->and(OrderTransaction::query()->where('transaction_id', 'pi_test_'.$cart->id)->value('order_id'))->toBe($order->id)
        ->and($cart->fresh()->is_active)->toBeFalse();
});

it('should place one order however often Stripe and the customer report the payment', function () {
    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart))->assertOk();

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart))
        ->assertOk()
        ->assertJsonPath('status', 'order_placed');

    $stripe = $this->mock(Stripe::class)->makePartial();

    $stripe->shouldReceive('retrieveCheckoutSession')->andReturn((object) [
        'id' => 'cs_test_'.$cart->id,
        'payment_intent' => 'pi_test_'.$cart->id,
        'payment_status' => 'paid',
        'metadata' => (object) ['cart_id' => $cart->id],
    ]);

    $this->get(route('stripe.payment.success', ['session_id' => 'cs_test_'.$cart->id]))
        ->assertRedirect(route('shop.checkout.onepage.success'))
        ->assertSessionHas('order_id', Order::query()->where('cart_id', $cart->id)->value('id'));

    expect(Order::query()->where('cart_id', $cart->id)->count())->toBe(1);
});

it('keeps mismatched settlements out of the order ledger', function (array $override) {
    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart, $override))
        ->assertOk()->assertJsonPath('status', 'order_not_placed');

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse()
        ->and($cart->fresh()->is_active)->toBeTrue();
})->with([
    'wrong amount' => [['amount_total' => -1]],
    'missing amount' => [['amount_total' => null]],
    'wrong currency' => [['currency' => 'zzz']],
]);

it('keeps a second payment for the same cart separate from a replay', function () {
    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart))->assertJsonPath('status', 'order_placed');
    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart, ['payment_intent' => 'pi_other']))
        ->assertJsonPath('status', 'order_not_placed');

    expect(Order::query()->where('cart_id', $cart->id)->count())->toBe(1);
});

it('should place the order for a delayed payment once Stripe reports it succeeded', function () {
    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.async_payment_succeeded', paidStripeCheckoutSession($cart))
        ->assertOk()
        ->assertJsonPath('status', 'order_placed');

    expect(Order::query()->where('cart_id', $cart->id)->value('status'))->toBe(Order::STATUS_PROCESSING);
});

it('should not place an order for a cart that changed after the payment started', function () {
    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart, [
        'metadata' => [
            'cart_id' => (string) $cart->id,
            'base_grand_total' => (string) ($cart->base_grand_total - 1),
        ],
    ]))
        ->assertOk()
        ->assertJsonPath('status', 'order_not_placed');

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse()
        ->and($cart->fresh()->is_active)->toBeTrue();
});

it('should not place an order for a checkout whose payment has not gone through', function () {
    $cart = $this->createCartWithItems('stripe');

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart, ['payment_status' => 'unpaid']))
        ->assertOk()
        ->assertJsonPath('status', 'payment_not_confirmed');

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse();
});

// ============================================================================
// Buy Now Checkouts
// ============================================================================

it('should place the order for a paid buy now checkout on its isolated inactive cart', function () {
    $cart = $this->createCartWithItems('stripe', ['is_active' => 0, 'is_buy_now' => 1]);

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart))
        ->assertOk()
        ->assertJsonPath('status', 'order_placed');

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeTrue();
});

it('should still refuse a paid checkout on a cart deactivated for any reason other than buy now', function () {
    $cart = $this->createCartWithItems('stripe', ['is_active' => 0]);

    postStripeWebhookEvent('checkout.session.completed', paidStripeCheckoutSession($cart))
        ->assertOk()
        ->assertJsonPath('status', 'order_not_placed');

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse();
});

// ============================================================================
// Refunds
// ============================================================================

it('should record a partial refund made in Stripe once, however often Stripe reports it', function () {
    $order = placeStripeOrderByWebhook();

    $half = round($order->base_grand_total / 2, 2);

    postStripeWebhookEvent('charge.refunded', refundedStripeCharge($order, $half))
        ->assertJsonPath('status', 'refund_recorded');

    postStripeWebhookEvent('charge.refunded', refundedStripeCharge($order, $half))
        ->assertJsonPath('status', 'refund_already_recorded');

    $order->refresh();

    expect(Refund::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and($order->base_grand_total_refunded)->toBePrice($half)
        ->and($order->status)->toBe(Order::STATUS_PROCESSING)
        ->and(OrderComment::query()->where('order_id', $order->id)->count())->toBe(1);
});

it('should refund the items and close the order once Stripe refunds the whole payment', function () {
    $order = placeStripeOrderByWebhook();

    postStripeWebhookEvent('charge.refunded', refundedStripeCharge($order, (float) $order->base_grand_total))
        ->assertJsonPath('status', 'refund_recorded');

    $order->refresh();

    $refund = Refund::query()->where('order_id', $order->id)->sole();

    expect($order->base_grand_total_refunded)->toBePrice((float) $order->base_grand_total)
        ->and($order->status)->toBe(Order::STATUS_CLOSED)
        ->and($order->items->every(fn ($item) => $item->qty_refunded == $item->qty_ordered))->toBeTrue()
        ->and($refund->items)->toHaveCount($order->items->count())
        ->and($refund->base_grand_total)->toBePrice((float) $order->base_grand_total);
});

it('should refund the remaining items once Stripe refunds the rest of a partly refunded payment', function () {
    $order = placeStripeOrderByWebhook();

    $half = round($order->base_grand_total / 2, 2);

    postStripeWebhookEvent('charge.refunded', refundedStripeCharge($order, $half))
        ->assertJsonPath('status', 'refund_recorded');

    postStripeWebhookEvent('charge.refunded', refundedStripeCharge($order, (float) $order->base_grand_total))
        ->assertJsonPath('status', 'refund_recorded');

    $order->refresh();

    $lastRefund = Refund::query()->where('order_id', $order->id)->latest('id')->first();

    expect(Refund::query()->where('order_id', $order->id)->count())->toBe(2)
        ->and($order->base_grand_total_refunded)->toBePrice((float) $order->base_grand_total)
        ->and($order->status)->toBe(Order::STATUS_CLOSED)
        ->and($lastRefund->items)->not->toBeEmpty()
        ->and($lastRefund->base_grand_total)->toBePrice($order->base_grand_total - $half);
});

it('should not record again a refund the merchant already entered in Bagisto', function () {
    $order = placeStripeOrderByWebhook();

    $amount = round($order->base_grand_total / 2, 2);

    app(RefundRepository::class)->create([
        'order_id' => $order->id,
        'refund' => [
            'items' => [],
            'shipping' => 0,
            'adjustment_refund' => $amount,
            'adjustment_fee' => 0,
        ],
    ]);

    postStripeWebhookEvent('charge.refunded', refundedStripeCharge($order, $amount))
        ->assertJsonPath('status', 'refund_already_recorded');

    expect(Refund::query()->where('order_id', $order->id)->count())->toBe(1);
});

it('rejects a refund denominated in another currency', function () {
    $order = placeStripeOrderByWebhook();
    $charge = refundedStripeCharge($order, (float) $order->base_grand_total);
    $charge['currency'] = 'zzz';

    postStripeWebhookEvent('charge.refunded', $charge)->assertOk()->assertJsonPath('status', 'refund_mismatch');

    expect($order->fresh()->base_grand_total_refunded)->toBePrice(0);
});

it('should place the order first when a refund arrives before it', function () {
    $cart = $this->createCartWithItems('stripe');

    $client = $this->fakeStripeApi([
        'GET /v1/checkout/sessions' => [200, stripeCheckoutSessionList([paidStripeCheckoutSession($cart)])],
    ]);

    $unit = 10 ** (core()->getBaseCurrency()->decimal ?? 2);

    postStripeWebhookEvent('charge.refunded', [
        'id' => 'ch_test_early',
        'object' => 'charge',
        'payment_intent' => 'pi_test_'.$cart->id,
        'currency' => strtolower($cart->base_currency_code),
        'amount' => (int) round($cart->base_grand_total * $unit),
        'amount_refunded' => $unit,
        'refunded' => false,
    ])
        ->assertOk()
        ->assertJsonPath('status', 'refund_recorded');

    $order = Order::query()->where('cart_id', $cart->id)->first();

    expect($order)->not->toBeNull()
        ->and($order->base_grand_total_refunded)->toBePrice(1)
        ->and($client->requestsTo('GET', '/v1/checkout/sessions')[0]['params'])->toMatchArray([
            'payment_intent' => 'pi_test_'.$cart->id,
        ]);
});

// ============================================================================
// Disputes
// ============================================================================

it('should record a refund signed by the Stripe account of another channel', function () {
    $order = placeStripeOrderByWebhook();
    $channel = Channel::factory()->create();

    $this->setConfig(['sales.payment_methods.stripe.webhook_test_secret' => 'whsec_first_channel']);

    foreach (['sandbox' => '1', 'webhook_test_secret' => 'whsec_test_bagisto'] as $field => $value) {
        CoreConfig::query()->create([
            'code' => 'sales.payment_methods.stripe.'.$field,
            'value' => $value,
            'channel_code' => $channel->code,
        ]);
    }

    postStripeWebhookEvent('charge.refunded', refundedStripeCharge($order, (float) $order->base_grand_total))
        ->assertOk()
        ->assertJsonPath('status', 'refund_recorded');
});

it('should note on the order when a dispute opens and when it closes, once each', function () {
    $order = placeStripeOrderByWebhook();

    $dispute = [
        'id' => 'dp_test_'.$order->id,
        'object' => 'dispute',
        'payment_intent' => 'pi_test_'.$order->cart_id,
        'amount' => 1000,
        'currency' => strtolower($order->base_currency_code),
        'reason' => 'product_not_received',
        'status' => 'needs_response',
    ];

    postStripeWebhookEvent('charge.dispute.created', $dispute)
        ->assertJsonPath('status', 'dispute_recorded');

    postStripeWebhookEvent('charge.dispute.created', $dispute)
        ->assertJsonPath('status', 'dispute_already_recorded');

    postStripeWebhookEvent('charge.dispute.closed', array_merge($dispute, ['status' => 'won']))
        ->assertJsonPath('status', 'dispute_recorded');

    $comments = OrderComment::query()->where('order_id', $order->id)->orderBy('id')->pluck('comment');

    expect($comments)->toHaveCount(2)
        ->and($comments->first())->toContain('product not received')
        ->and($comments->last())->toContain('won');
});

it('should place the order first when a dispute arrives before it', function () {
    $cart = $this->createCartWithItems('stripe');

    $this->fakeStripeApi([
        'GET /v1/checkout/sessions' => [200, stripeCheckoutSessionList([paidStripeCheckoutSession($cart)])],
    ]);

    postStripeWebhookEvent('charge.dispute.created', [
        'id' => 'dp_test_early',
        'object' => 'dispute',
        'payment_intent' => 'pi_test_'.$cart->id,
        'amount' => 1000,
        'currency' => strtolower($cart->base_currency_code),
        'reason' => 'fraudulent',
        'status' => 'needs_response',
    ])
        ->assertOk()
        ->assertJsonPath('status', 'dispute_recorded');

    $order = Order::query()->where('cart_id', $cart->id)->first();

    expect($order)->not->toBeNull()
        ->and(OrderComment::query()->where('order_id', $order->id)->value('comment'))->toContain('fraudulent');
});

// ============================================================================
// Unhandled Payments
// ============================================================================

it('should ask Stripe to send an event again when Stripe cannot be reached to handle it', function () {
    Exceptions::fake();

    $this->fakeStripeApi([
        'GET /v1/checkout/sessions' => [500, ['error' => ['type' => 'api_error', 'message' => 'Unavailable.']]],
    ]);

    postStripeWebhookEvent('charge.dispute.created', [
        'id' => 'dp_test_unreachable',
        'object' => 'dispute',
        'payment_intent' => 'pi_test_unreachable',
        'amount' => 1000,
        'currency' => 'usd',
        'reason' => 'fraudulent',
        'status' => 'needs_response',
    ])
        ->assertServerError()
        ->assertJsonPath('status', 'error');

    Exceptions::assertReported(UnknownApiErrorException::class);
});

it('should leave alone an event about a payment the store did not take', function () {
    postStripeWebhookEvent('charge.refunded', [
        'id' => 'ch_test_elsewhere',
        'object' => 'charge',
        'payment_intent' => 'pi_test_elsewhere',
        'currency' => 'usd',
        'amount' => 1000,
        'amount_refunded' => 1000,
        'refunded' => true,
    ])
        ->assertOk()
        ->assertJsonPath('status', 'order_not_found');
});

it('should process standard Stripe checkouts when the optional food module is not bound', function () {
    app()->offsetUnset(CheckoutReservations::class);

    $stripe = app(Stripe::class);

    CartFacade::setCart($this->createCartWithItems('stripe'));

    expect($stripe->hasReservationSupport())->toBeFalse()
        ->and($stripe->getRedirectUrl())->toBe(route('stripe.standard.redirect'))
        ->and(placeStripeOrderByWebhook()->status)->toBe(Order::STATUS_PROCESSING);
});
