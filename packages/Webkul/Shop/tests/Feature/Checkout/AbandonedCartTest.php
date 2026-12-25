<?php

use Illuminate\Support\Facades\Mail;
use Webkul\Checkout\Models\Cart;
use Webkul\Checkout\Models\CartItem;
use Webkul\Core\Models\SubscribersList;
use Webkul\Customer\Models\Customer;
use Webkul\Shop\Mail\Customer\AbandonedCartReminder;

use function Pest\Laravel\artisan;

/**
 * A cart a customer left some hours ago, whether or not they agreed to receive emails.
 */
function leftCart(int $hours = 30, bool $subscribed = true, array $cart = []): Cart
{
    $channel = core()->getDefaultChannel();
    $customer = Customer::factory()->create(['channel_id' => $channel->id]);
    $product = test()->createSimpleProduct();

    SubscribersList::query()->create(['email' => $customer->email, 'customer_id' => $customer->id, 'channel_id' => $channel->id, 'is_subscribed' => $subscribed, 'token' => uniqid()]);

    $left = Cart::factory()->create($cart + ['channel_id' => $channel->id, 'customer_id' => $customer->id, 'is_guest' => 0, 'is_active' => 1, 'items_count' => 1, 'items_qty' => 1]);

    CartItem::factory()->create(['cart_id' => $left->id, 'product_id' => $product->id, 'sku' => $product->sku, 'name' => 'Forgotten lamp', 'type' => $product->type, 'quantity' => 1]);

    Cart::query()->toBase()->where('id', $left->id)->update(['updated_at' => now()->subHours($hours)]);

    return $left;
}

beforeEach(function () {
    Mail::fake();

    $this->setConfig('sales.checkout.abandoned_cart.active', '1');
});

// ============================================================================
// Reminding A Customer Of Their Cart
// ============================================================================

it('should remind a subscribed customer once, with the products and a way to unsubscribe', function () {
    $cart = leftCart();
    $lastActivity = $cart->fresh()->updated_at;

    artisan('cart:remind-abandoned')->assertSuccessful();
    artisan('cart:remind-abandoned')->assertSuccessful();

    Mail::assertQueued(AbandonedCartReminder::class, fn ($mail) => $mail->cart->is($cart));
    Mail::assertQueuedCount(1);

    expect($cart->fresh()->updated_at)->toEqual($lastActivity);

    (new AbandonedCartReminder($cart->fresh()))
        ->assertHasTo($cart->customer->email)
        ->assertSeeInHtml('Forgotten lamp')
        ->assertSeeInHtml(route('shop.checkout.cart.index', absolute: false))
        ->assertSeeInHtml($cart->customer->subscription->token);
});

it('should leave alone a cart that nobody agreed to be reminded of', function (Closure $cart) {
    $cart();

    artisan('cart:remind-abandoned');

    Mail::assertNothingQueued();
})->with([
    'customer without a subscription' => [fn () => leftCart(subscribed: false)],
    'cart still in use' => [fn () => leftCart(hours: 5)],
    'cart left long ago' => [fn () => leftCart(hours: 24 * 9)],
    'cart already ordered' => [fn () => leftCart(cart: ['is_active' => 0])],
]);

it('should send nothing while the reminder is off', function () {
    $this->setConfig('sales.checkout.abandoned_cart.active', '0');

    leftCart();

    artisan('cart:remind-abandoned');

    Mail::assertNothingQueued();
});
