<?php

use Webkul\Checkout\Cart;
use Webkul\Sales\Models\Order;
use Webkul\Theme\Repositories\SectionRepository;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * Switch the order note customers can leave at checkout on or off.
 */
function allowOrderNote(bool $allowed): void
{
    test()->setConfig('sales.checkout.shopping_cart.order_note', $allowed ? '1' : '0');
}

// ============================================================================
// Checkout Page
// ============================================================================

it('should offer the order note field at checkout when order notes are on', function () {
    allowOrderNote(true);

    $this->loginAsCustomer();

    $this->addProductToCart($this->createSimpleProduct()->id);

    get(route('shop.checkout.onepage.index'))
        ->assertOk()
        ->assertSee('id="order_note"', false)
        ->assertSeeText(trans('shop::app.checkout.onepage.order-note.title'));
});

it('should not offer the order note field at checkout when order notes are off', function () {
    allowOrderNote(false);

    $this->loginAsCustomer();

    $this->addProductToCart($this->createSimpleProduct()->id);

    get(route('shop.checkout.onepage.index'))
        ->assertOk()
        ->assertDontSee('id="order_note"', false);
});

it('publishes independent checkout and confirmation copy while preserving the existing cart fallback', function () {
    allowOrderNote(true);
    $this->setConfig('sales.checkout.shopping_cart.allow_guest_checkout', '1');
    $this->addProductToCart($this->createSimpleProduct()->id);
    $order = $this->createGuestOrder();
    $channel = core()->getCurrentChannel();
    $theme = $channel->theme ?: 'default';
    $sections = app(SectionRepository::class);
    $layout = $sections->create([
        'type' => 'native_layout',
        'channel_id' => $channel->id,
        'theme_code' => $theme,
        'name' => 'Checkout and confirmation copy',
        'status' => true,
    ]);
    $cart = ['label_continue_shopping' => 'QA browse from cart'];
    $sections->saveDraft($layout->id, 'en', ['cart_appearance' => $cart]);
    $sections->publishDesign($channel->id, $theme);

    $checkout = route('shop.checkout.onepage.index');
    $success = route('shop.checkout.onepage.success');

    $sections->saveDraft($layout->id, 'en', [
        'cart_appearance' => $cart,
        'checkout_appearance' => [
            'label_login' => 'QA use your account',
            'label_summary_title' => 'QA review your basket',
            'label_order_note_hint' => 'QA tell us where to leave it',
        ],
        'success_appearance' => [
            'label_intro' => 'QA we will get your order ready',
            'label_continue_shopping' => 'QA return after purchase',
            'introduction' => ['foreground' => '#303852'],
        ],
    ]);

    get($checkout)->assertOk()->assertDontSee('QA review your basket');
    $this->withSession(['order_id' => $order->id]);
    get($success)->assertOk()->assertSee('QA browse from cart')->assertDontSee('QA return after purchase');

    $sections->publishDesign($channel->id, $theme);

    get($checkout)->assertOk()
        ->assertSee('QA use your account')
        ->assertSee('QA review your basket')
        ->assertSee('placeholder="QA tell us where to leave it"', false)
        ->assertSee('name="order_note"', false);
    $this->withSession(['order_id' => $order->id]);
    get($success)->assertOk()
        ->assertSee('QA we will get your order ready')
        ->assertSee('color: #303852', false)
        ->assertSee('QA return after purchase')
        ->assertDontSee('QA browse from cart')
        ->assertSee($order->increment_id);
});

// ============================================================================
// Store Order Note
// ============================================================================

it('should save the note on the cart and return it with the checkout summary', function (bool $signedIn) {
    allowOrderNote(true);

    if ($signedIn) {
        $this->loginAsCustomer();
    }

    $cartId = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    $note = "Leave the parcel with the neighbour.\nRing twice.";

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => $note])
        ->assertOk()
        ->assertJsonPath('data.order_note', $note);

    $this->assertDatabaseHas('cart', [
        'id' => $cartId,
        'order_note' => $note,
    ]);

    getJson(route('shop.checkout.onepage.summary'))
        ->assertOk()
        ->assertJsonPath('data.order_note', $note);
})->with('shoppers');

it('should replace the note on the cart with the one saved last', function () {
    allowOrderNote(true);

    $cartId = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => 'Leave it at the door.'])
        ->assertOk();

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => 'Gift wrap it, please.'])
        ->assertOk();

    $this->assertDatabaseHas('cart', [
        'id' => $cartId,
        'order_note' => 'Gift wrap it, please.',
    ]);
});

it('should clear the note on the cart when a blank one is saved', function (string $blank) {
    allowOrderNote(true);

    $cartId = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => 'Leave it at the door.'])
        ->assertOk();

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => $blank])
        ->assertOk()
        ->assertJsonPath('data.order_note', null);

    $this->assertDatabaseHas('cart', [
        'id' => $cartId,
        'order_note' => null,
    ]);
})->with([
    'empty' => '',
    'whitespace' => '   ',
]);

it('should refuse a note longer than the limit', function () {
    allowOrderNote(true);

    $cartId = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    postJson(route('shop.checkout.onepage.order_note.store'), [
        'order_note' => str_repeat('a', Cart::ORDER_NOTE_MAX_LENGTH + 1),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('order_note');

    $this->assertDatabaseHas('cart', [
        'id' => $cartId,
        'order_note' => null,
    ]);
});

it('should accept a note as long as the limit', function () {
    allowOrderNote(true);

    $cartId = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    $note = str_repeat('a', Cart::ORDER_NOTE_MAX_LENGTH);

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => $note])
        ->assertOk();

    $this->assertDatabaseHas('cart', [
        'id' => $cartId,
        'order_note' => $note,
    ]);
});

it('should refuse a request that carries no note', function () {
    allowOrderNote(true);

    $this->addProductToCart($this->createSimpleProduct()->id);

    postJson(route('shop.checkout.onepage.order_note.store'))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('order_note');
});

it('should refuse to save a note while order notes are off', function () {
    allowOrderNote(false);

    $cartId = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => 'Leave it at the door.'])
        ->assertForbidden();

    $this->assertDatabaseHas('cart', [
        'id' => $cartId,
        'order_note' => null,
    ]);
});

it('should send the shopper back to the cart when there is no cart to leave a note on', function () {
    allowOrderNote(true);

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => 'Leave it at the door.'])
        ->assertForbidden()
        ->assertJsonPath('redirect_url', route('shop.checkout.cart.index'));
});

it('should send the shopper back to the cart when the cart cannot be checked out', function () {
    allowOrderNote(true);

    $this->setConfig([
        'sales.order_settings.minimum_order.enable' => '1',
        'sales.order_settings.minimum_order.minimum_order_amount' => '500',
    ]);

    $cartId = $this->addProductToCart($this->createSimpleProduct(['price' => ['float_value' => 100]])->id)
        ->json('data.id');

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => 'Leave it at the door.'])
        ->assertForbidden()
        ->assertJsonPath('redirect_url', route('shop.checkout.cart.index'));

    $this->assertDatabaseHas('cart', [
        'id' => $cartId,
        'order_note' => null,
    ]);
});

// ============================================================================
// Place Order
// ============================================================================

it('should place the order with the note left on the cart', function (bool $signedIn) {
    allowOrderNote(true);

    if ($signedIn) {
        $this->loginAsCustomer();
    }

    $this->prepareCartForCheckout($this->createSimpleProduct()->id);

    postJson(route('shop.checkout.onepage.order_note.store'), ['order_note' => 'Leave it at the door.'])
        ->assertOk();

    $order = $this->assertOrderPlaced(postJson(route('shop.checkout.onepage.orders.store')));

    expect($order->order_note)->toBe('Leave it at the door.');
})->with('shoppers');

it('should keep a buy now note on the buy now cart and place the buy now order with it', function () {
    allowOrderNote(true);

    $basketCartId = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    $buyNowCartId = $this->addProductToCart($this->createSimpleProduct()->id, 1, ['is_buy_now' => 1])->json('data.id');

    $buyNow = ['buy_now' => $this->buyNowToken($buyNowCartId)];

    $address = $this->storefrontAddress();

    postJson(route('shop.checkout.onepage.addresses.store', $buyNow), [
        'billing' => array_merge($address, ['use_for_shipping' => true]),
        'shipping' => $address,
    ])->assertOk();

    postJson(route('shop.checkout.onepage.shipping_methods.store', $buyNow), ['shipping_method' => 'free_free'])
        ->assertOk();

    postJson(route('shop.checkout.onepage.payment_methods.store', $buyNow), ['payment' => ['method' => 'cashondelivery']])
        ->assertOk();

    postJson(route('shop.checkout.onepage.order_note.store', $buyNow), ['order_note' => 'Leave it at the door.'])
        ->assertOk();

    $this->assertDatabaseHas('cart', [
        'id' => $basketCartId,
        'order_note' => null,
    ]);

    postJson(route('shop.checkout.onepage.orders.store', $buyNow))
        ->assertOk()
        ->assertSessionHas('order_id');

    $order = Order::query()->findOrFail(session('order_id'));

    expect($order->cart_id)->toBe($buyNowCartId)
        ->and($order->order_note)->toBe('Leave it at the door.');
});

it('should place the order without a note when none was left', function () {
    allowOrderNote(true);

    $order = $this->assertOrderPlaced($this->placeOrder($this->createSimpleProduct()->id));

    expect($order->order_note)->toBeNull();
});
