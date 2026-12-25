<?php

use Illuminate\Support\Facades\Event;
use Webkul\Checkout\Models\Cart;
use Webkul\Customer\Models\Customer;
use Webkul\Customer\Models\CustomerAddress;
use Webkul\Food\Contracts\ModifierGroup;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductInventory;
use Webkul\Sales\Models\Order;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * Create a dish with a required size and an extra that takes one portion of an ingredient.
 */
function orderableDish(int $portions = 5): array
{
    test()->setConfig('sales.carriers.meal.active', '1');

    $dish = test()->createProduct('dish', ['price' => ['float_value' => 10]]);

    ProductInventory::factory()->create(['product_id' => $dish->id, 'inventory_source_id' => 1, 'qty' => 20]);

    Event::dispatch('catalog.product.update.after', $dish);

    $ingredient = app(IngredientRepository::class)->create(['name' => 'Cheese', 'stock' => $portions]);

    $choice = ['price' => 0, 'active' => true, 'ingredient_id' => null, 'ingredient_units' => 0];

    $group = app(ModifierGroupRepository::class)->saveGroup(null, [
        'name' => 'Size',
        'minimum' => 1,
        'maximum' => 1,
        'choices' => [
            ['id' => 'small', 'label' => 'Small'] + $choice,
            ['id' => 'large', 'label' => 'Large', 'price' => 4, 'ingredient_id' => $ingredient->id, 'ingredient_units' => 1] + $choice,
        ],
    ], [$dish->id]);

    return [$dish->fresh(), $group, $ingredient];
}

/**
 * Open an empty order in the panel for a customer.
 */
function phoneOrderCart(): Cart
{
    $customer = Customer::factory()->create();

    return Cart::factory()->create([
        'customer_id' => $customer->id,
        'customer_first_name' => $customer->first_name,
        'customer_last_name' => $customer->last_name,
        'customer_email' => $customer->email,
        'is_guest' => false,
        'is_active' => 0,
        'items_count' => null,
    ]);
}

/**
 * Add a dish to an order in the panel with one unit of the given size.
 */
function addDishToOrder(Cart $cart, Product $dish, ModifierGroup $group, ?string $size)
{
    return postJson(route('admin.sales.cart.items.store', $cart->id), [
        'product_id' => $dish->id,
        'quantity' => 1,
        'food_choices' => [$group->id => ['small' => 0, 'large' => 0, ...($size ? [$size => 1] : [])]],
    ])->assertOk();
}

// ============================================================================
// Meals Ordered From The Panel
// ============================================================================

it('should offer the extras of a dish on the order screen', function () {
    [$dish, $group] = orderableDish(0);

    $cart = phoneOrderCart();

    $this->loginAsAdmin();

    get(route('admin.sales.orders.create', $cart->id))->assertOk()->assertSee('v-dish-choices', false);

    getJson(route('admin.sales.orders.dish_choices', [$cart->id, $dish->id]))
        ->assertOk()
        ->assertJsonPath('data.0.id', $group->id)
        ->assertJsonPath('data.0.minimum', 1)
        ->assertJsonPath('data.0.choices.0.active', true)
        ->assertJsonPath('data.0.choices.1.active', false);

    getJson(route('admin.sales.orders.dish_choices', [$cart->id, $this->createSimpleProduct()->id]))->assertNotFound();
});

it('should place a meal order from the panel with its extras, slot and ingredients', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));

    [$dish, $group, $ingredient] = orderableDish();

    $cart = phoneOrderCart();

    $this->loginAsAdmin();

    addDishToOrder($cart, $dish, $group, null)->assertJsonPath('data.message', trans('product::app.checkout.cart.missing-options'));
    addDishToOrder($cart, $dish, $group, 'large')->assertJsonPath('data.items_count', 1);

    $address = CustomerAddress::factory()->create(['customer_id' => $cart->customer_id]);

    $rates = postJson(route('admin.sales.cart.addresses.store', $cart->id), [
        'billing' => array_merge($address->toArray(), ['address' => [fake()->streetAddress()], 'use_for_shipping' => true]),
    ])->assertOk()->json('data.shippingMethods.meal.rates');

    postJson(route('admin.sales.cart.shipping_methods.store', $cart->id), ['shipping_method' => $rates[0]['method']])->assertOk();
    postJson(route('admin.sales.cart.payment_methods.store', $cart->id), ['payment' => ['method' => 'cashondelivery']])->assertOk();
    postJson(route('admin.sales.orders.store', $cart->id))->assertOk();

    $order = Order::query()->where('cart_id', $cart->id)->firstOrFail();

    expect((float) $order->base_sub_total)->toBePrice(14)
        ->and($order->items->first()->additional['food_choices'])->toEqual([$group->id => ['large' => 1]])
        ->and(app(IngredientRepository::class)->stock([$ingredient->id])->get($ingredient->id))->toEqual(4);

    $this->assertDatabaseHas('meal_reservations', ['order_id' => $order->id, 'mode' => 'pickup', 'status' => 'received', 'dishes' => 1]);
});
