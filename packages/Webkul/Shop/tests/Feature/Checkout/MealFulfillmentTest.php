<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Webkul\CartRule\Models\CartRule;
use Webkul\CartRule\Models\CartRuleCoupon;
use Webkul\Checkout\Facades\Cart;
use Webkul\Core\Models\Channel;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Fulfillment;
use Webkul\Food\Modifiers;
use Webkul\Food\Repositories\DishScheduleRepository;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductInventory;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;
use Webkul\Shipping\Facades\Shipping;
use Webkul\Theme\Repositories\SectionRepository;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\put;

/**
 * Create an indexed dish with normal Bagisto product inventory.
 */
function stockedDish(float $price): Product
{
    $dish = test()->createProduct('dish', ['price' => ['float_value' => $price]]);

    ProductInventory::factory()->create([
        'product_id' => $dish->id,
        'inventory_source_id' => 1,
        'qty' => 20,
    ]);

    Event::dispatch('catalog.product.update.after', $dish);

    return $dish->fresh();
}

// ============================================================================
// Food Fulfillment
// ============================================================================

it('places a local food order and releases its last slot after cancellation', function (bool $freeShipping) {
    $this->travelTo(now()->startOfDay()->addHours(10));

    $this->setConfig('sales.carriers.meal.active', '1');
    $this->setConfig('sales.carriers.meal.capacity', '1');
    $this->setConfig('sales.carriers.meal.delivery', '1');
    $this->setConfig('sales.carriers.meal.delivery_fee', '4.25');
    $address = $this->storefrontAddress();
    $this->setConfig('sales.carriers.meal.country', $address['country']);
    $this->setConfig('sales.carriers.meal.postcodes', $address['postcode']);
    $this->setConfig('sales.carriers.meal.opening_time', '10:30');
    $this->setConfig('sales.carriers.meal.closing_time', '11:00');

    $this->loginAsCustomer();
    $dish = stockedDish(15);
    $groups = app(ModifierGroupRepository::class);
    $ingredients = app(IngredientRepository::class);
    $ingredient = $ingredients->create(['name' => 'Fresh mushrooms', 'stock' => 6]);
    $choice = [
        'id' => 'mushrooms',
        'label' => 'Mushrooms',
        'price' => 2.5,
        'active' => true,
        'ingredient_id' => $ingredient->id,
        'ingredient_units' => 2,
    ];
    $group = $groups->saveGroup(null, [
        'name' => 'Toppings',
        'minimum' => 1,
        'maximum' => 3,
        'choices' => [$choice],
    ], [$dish->id]);
    $choices = [$group->id => ['mushrooms' => 2]];

    postJson(route('shop.api.checkout.cart.store'), [
        'product_id' => $dish->id,
        'quantity' => 1,
        'food_choices' => $choices,
    ])->assertOk();

    expect((float) Cart::getCart()->items->first()->base_price)->toBePrice(20);

    $cartId = Cart::getCart()->id;

    postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => array_merge($address, ['use_for_shipping' => true]),
    ])->assertOk();

    $rates = Shipping::collectRates()['shippingMethods'];
    expect(array_keys($rates))->toBe(['meal']);

    $fulfillment = app(Fulfillment::class);
    $channel = core()->getCurrentChannel();
    $sections = app(SectionRepository::class);
    $layout = $sections->create([
        'type' => 'native_layout',
        'status' => true,
        'channel_id' => $channel->id,
        'theme_code' => $channel->theme,
        'sort_order' => 900,
        'name' => 'Restaurant page layout',
    ]);
    $layout->translateOrNew(app()->getLocale())->options = [
        'cart' => ['intro', 'page', 'related', 'sections'],
        'checkout' => ['intro', 'page', 'sections'],
    ];
    $layout->save();

    foreach (['cart' => '<v-cart ref="vCart">', 'checkout' => '<v-checkout>'] as $area => $nativeBlock) {
        $label = 'Restaurant '.$area.' information';
        $section = $sections->create([
            'type' => 'hero',
            'status' => true,
            'channel_id' => $channel->id,
            'theme_code' => $channel->theme,
            'sort_order' => 901,
            'name' => $label,
        ]);
        $section->translateOrNew(app()->getLocale())->options = ['title' => $label, 'placement' => $area];
        $section->save();

        $page = $area === 'cart' ? 'shop.checkout.cart.index' : 'shop.checkout.onepage.index';
        get(route($page))->assertOk()->assertSeeInOrder([$nativeBlock, $label], false);
    }

    $slot = $fulfillment->available($channel->id, $channel->code)->first();
    $method = $fulfillment->method('delivery', $slot);

    postJson(route('shop.checkout.onepage.shipping_methods.store'), ['shipping_method' => $method])->assertOk();
    postJson(route('shop.checkout.onepage.payment_methods.store'), ['payment' => ['method' => 'cashondelivery']])->assertOk();

    $rule = CartRule::factory()->create([
        'coupon_type' => 1,
        'action_type' => 'by_percent',
        'discount_amount' => $freeShipping ? 0 : 10,
        'free_shipping' => $freeShipping,
        'ends_till' => now()->subMinute(),
    ]);
    $rule->cart_rule_channels()->attach($channel->id);
    $rule->cart_rule_customer_groups()->attach(Cart::getCart()->customer->customer_group_id);
    $coupon = CartRuleCoupon::factory()->create([
        'cart_rule_id' => $rule->id,
        'code' => 'MEALOFFLINE',
        'usage_limit' => 1,
        'times_used' => 0,
    ]);

    postJson(route('shop.api.checkout.cart.coupon.apply'), ['code' => 'UNRECOGNIZED-FOOD'])->assertUnprocessable();
    postJson(route('shop.api.checkout.cart.coupon.apply'), ['code' => $coupon->code])->assertUnprocessable();
    $rule->update(['ends_till' => now()->addHour()]);
    postJson(route('shop.api.checkout.cart.coupon.apply'), ['code' => $coupon->code])->assertOk();
    deleteJson(route('shop.api.checkout.cart.coupon.remove'))->assertOk();
    expect(Cart::getCart()->coupon_code)->toBeNull()
        ->and((float) Cart::getCart()->base_shipping_amount)->toBePrice(4.25);
    postJson(route('shop.api.checkout.cart.coupon.apply'), ['code' => $coupon->code])->assertOk();

    $pending = (new OrderResource(Cart::getCart()))->jsonSerialize();

    postJson(route('shop.checkout.onepage.orders.store'))->assertOk()->assertJsonPath('data.redirect', true);

    $orders = app(OrderRepository::class);
    $order = $orders->findOneWhere(['cart_id' => $cartId]);

    get(route('shop.checkout.onepage.summary'));
    get(route('shop.checkout.onepage.success'))->assertOk()->assertSee($order->increment_id);

    expect(fn () => $orders->create(array_replace($pending, ['cart_id' => null])))
        ->toThrow(FulfillmentUnavailable::class);

    $groups->update(['choices' => [array_replace($choice, ['label' => 'New recipe', 'price' => 7])]], $group->id);
    $snapshot = $order->items->first()->additional['food_snapshot'][$group->id][0];

    expect($order->shipping_method)->toBe($method)
        ->and((float) $order->base_shipping_amount)->toBePrice($freeShipping ? 0 : 4.25)
        ->and((float) $order->base_grand_total)->toBePrice($freeShipping ? 20 : 22.25)
        ->and($order->coupon_code)->toBe($coupon->code)
        ->and($coupon->fresh()->times_used)->toBe(1)
        ->and($snapshot['label'])->toBe('Mushrooms')
        ->and($snapshot['quantity'])->toBe(2)
        ->and((float) $snapshot['price'])->toBePrice(2.5)
        ->and($ingredients->stock([$ingredient->id])->get($ingredient->id))->toEqual(2)
        ->and($fulfillment->available($channel->id, $channel->code)->has($slot->timestamp))->toBeFalse();

    $this->assertDatabaseHas('meal_reservations', [
        'order_id' => $order->id,
        'mode' => 'delivery',
        'status' => 'received',
    ]);

    expect($orders->cancel($order, true))->toBeTrue()
        ->and($fulfillment->available($channel->id, $channel->code)->has($slot->timestamp))->toBeTrue()
        ->and($ingredients->stock([$ingredient->id])->get($ingredient->id))->toEqual(6);
})->with(['percentage coupon' => [false], 'free delivery coupon' => [true]]);

it('offers pickup but excludes delivery outside the configured zone', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));

    $this->setConfig('sales.carriers.meal.active', '1');
    $this->setConfig('sales.carriers.meal.delivery', '1');
    $this->setConfig('sales.carriers.meal.country', 'UY');
    $this->setConfig('sales.carriers.meal.postcodes', '11*');

    $this->loginAsCustomer();
    $this->addProductToCart($this->createSimpleProduct()->id)->assertOk();

    postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => array_merge($this->storefrontAddress(), ['use_for_shipping' => true]),
    ])->assertOk();

    $rates = collect(Shipping::collectRates()['shippingMethods']['meal']['rates'])->pluck('method');

    expect($rates)->not->toBeEmpty()
        ->and($rates->every(fn ($code) => str_starts_with($code, 'meal_pickup_')))->toBeTrue();
});

it('validates extras, keeps different selections distinct and reprices edited cart lines', function () {
    $this->setConfig('sales.carriers.meal.active', '1');

    $dish = stockedDish(20);
    $groups = app(ModifierGroupRepository::class);
    $choice = ['id' => 'sauce', 'label' => 'Sauce', 'price' => 2, 'active' => true];
    $group = $groups->saveGroup(null, [
        'name' => 'Sauces',
        'minimum' => 1,
        'maximum' => 3,
        'choices' => [$choice],
    ], [$dish->id]);

    $add = fn ($qty) => postJson(route('shop.api.checkout.cart.store'), [
        'product_id' => $dish->id,
        'quantity' => 1,
        'food_choices' => [$group->id => ['sauce' => $qty]],
    ]);

    $add(4)->assertBadRequest();
    $add(1)->assertOk();
    $add(2)->assertOk();

    $cart = Cart::getCart();
    expect($cart->items)->toHaveCount(2);

    $id = $cart->items->first()->id;
    $channel = core()->getCurrentChannel();
    $theme = $channel->theme ?: 'default';
    $sections = app(SectionRepository::class);
    $layout = $sections->create([
        'type' => 'native_layout',
        'theme_code' => $theme,
        'channel_id' => $channel->id,
        'name' => 'Food choices appearance',
        'status' => true,
    ]);
    $sections->saveDraft($layout->id, 'en', [
        'product_appearance' => [
            'dish_options' => ['title' => 'Make it yours', 'surface' => ['background' => '#ddccee']],
        ],
    ]);

    $productPage = route('shop.product_or_category.index', $dish->url_key);
    $cartEdit = route('shop.checkout.food_modifiers.edit', $id);
    get($productPage)->assertOk()->assertSee('Sauces')->assertDontSee('Make it yours');
    get($cartEdit)->assertOk()->assertSee('Sauces')->assertDontSee('Make it yours');

    $sections->publishDesign($channel->id, $theme)
        ->each(fn ($section) => Event::dispatch('section.update.after', $section));

    foreach ([$productPage, $cartEdit] as $page) {
        $response = get($page)->assertOk()->assertSee('Make it yours')
            ->assertSee('background-color: #ddccee', false)
            ->assertSee('name="food_choices['.$group->id.'][sauce]"', false);

        expect(substr_count($response->getContent(), 'Make it yours'))->toBe(1);
    }

    $groups->update(['choices' => [array_replace($choice, ['price' => 5])]], $group->id);

    put(route('shop.checkout.food_modifiers.update', $id), [
        'food_choices' => [$group->id => ['sauce' => 3]],
    ])->assertRedirect(route('shop.checkout.cart.index'));

    expect((float) $cart->items->firstWhere('id', $id)->fresh()->base_price)->toBePrice(35);

    $groups->update(['choices' => [array_replace($choice, ['active' => false])]], $group->id);

    $add(1)->assertBadRequest();
});

it('only offers slots in the dish menu hours and requires the selected size for dependent extras', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));
    $this->setConfig('sales.carriers.meal.active', '1');

    $dish = stockedDish(20);
    $groups = app(ModifierGroupRepository::class);
    $size = $groups->saveGroup(null, [
        'name' => 'Size',
        'minimum' => 1,
        'maximum' => 1,
        'choices' => [
            ['id' => 'regular', 'label' => 'Regular', 'price' => 0, 'active' => true],
            ['id' => 'large', 'label' => 'Large', 'price' => 4, 'active' => true],
        ],
    ], [$dish->id]);
    $sides = $groups->saveGroup(null, [
        'name' => 'Sides',
        'minimum' => 0,
        'maximum' => 1,
        'choices' => [
            ['id' => 'salad', 'label' => 'Salad', 'price' => 3, 'active' => true, 'requires_choice' => 'large'],
        ],
    ], [$dish->id]);

    app(DishScheduleRepository::class)->persist($dish->id, [
        now()->dayOfWeekIso => ['opens' => '12:00', 'closes' => '12:30'],
    ]);

    $this->addProductToCart($dish->id, 1, [
        'food_choices' => [$size->id => ['regular' => 1], $sides->id => ['salad' => 1]],
    ])->assertBadRequest();

    $this->addProductToCart($dish->id, 1, [
        'food_choices' => [$size->id => ['large' => 1], $sides->id => ['salad' => 1]],
    ])->assertOk();

    postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => array_merge($this->storefrontAddress(), ['use_for_shipping' => true]),
    ])->assertOk();

    $rates = collect(Shipping::collectRates()['shippingMethods']['meal']['rates']);
    expect($rates)->toHaveCount(1)
        ->and($rates->first()->method_title)->toContain('12:00');
});

// ============================================================================
// Dish Editor
// ============================================================================

it('creates dish options and detaches a shared group only from the edited dish', function () {
    $dish = stockedDish(12);
    $other = stockedDish(13);
    $groups = app(ModifierGroupRepository::class);
    $groups->saveDishOptions($dish->id, ['new' => [[
        'kind' => 'single',
        'name' => 'Size',
        'choices' => [['label' => 'Large', 'price' => 2]],
    ]]]);
    $group = $groups->forDish($dish->id)->sole();
    $groups->saveDishOptions($other->id, ['groups' => [$group->id]]);
    $groups->saveDishOptions($dish->id, ['groups' => []]);

    expect($groups->forDish($dish->id))->toBeEmpty()
        ->and($groups->forDish($other->id)->sole()->minimum)->toBe(1);
});

it('rejects an extra requiring a size missing from its dish', function () {
    $dish = stockedDish(12);
    $groups = app(ModifierGroupRepository::class);
    expect(fn () => $groups->saveGroup(null, [
        'name' => 'Sauces',
        'minimum' => 0,
        'maximum' => 2,
        'choices' => [['id' => 'sauce', 'requires_choice' => 'unassigned']],
    ], [$dish->id]))->toThrow(ValidationException::class);

    expect($groups->forDish($dish->id))->toBeEmpty();
});

// ============================================================================
// Opening Hours
// ============================================================================

it('follows several ranges a day, a close after midnight and special dates', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', config('app.timezone')));

    $this->setConfig([
        'sales.carriers.meal.slot_minutes' => '60',
        'sales.carriers.meal.capacity' => '5',
        'sales.carriers.meal.weekly_hours' => "1,2;12:00;14:00\n1;23:00;01:00\n3;12:00;13:00",
        'sales.carriers.meal.special_dates' => "2027-03-02;;\n2027-03-03;18:00;19:00",
    ]);

    $slots = fn () => app(Fulfillment::class)->available(core()->getCurrentChannel()->id, core()->getCurrentChannelCode())
        ->map(fn ($slot) => $slot->format('d H:i'))->values()->all();

    expect($slots())->toBe(['01 12:00', '01 13:00', '01 23:00', '02 00:00', '03 18:00']);

    $this->travelTo(CarbonImmutable::parse('2027-03-01 23:30', config('app.timezone')));

    expect($slots()[0])->toBe('02 00:00');
});

it('keeps the single daily range working, also past midnight', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', config('app.timezone')));

    $this->setConfig([
        'sales.carriers.meal.slot_minutes' => '60',
        'sales.carriers.meal.capacity' => '5',
        'sales.carriers.meal.days' => '1',
        'sales.carriers.meal.opening_time' => '22:00',
        'sales.carriers.meal.closing_time' => '01:00',
    ]);

    expect(app(Fulfillment::class)->available(core()->getCurrentChannel()->id, core()->getCurrentChannelCode())
        ->map(fn ($slot) => $slot->format('d H:i'))->values()->all())->toBe(['01 22:00', '01 23:00', '02 00:00']);
});

it('opens in the time zone of the channel', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', 'UTC'));

    $channel = core()->getCurrentChannel();
    $channel->update(['timezone' => 'Asia/Tokyo']);
    core()->setCurrentChannel($channel->fresh());

    $this->setConfig([
        'sales.carriers.meal.slot_minutes' => '60',
        'sales.carriers.meal.capacity' => '5',
        'sales.carriers.meal.opening_time' => '12:00',
        'sales.carriers.meal.closing_time' => '13:00',
    ]);

    expect(app(Fulfillment::class)->available($channel->id, $channel->code)->first()->utc()->format('Y-m-d H:i'))->toBe('2027-03-02 03:00');
});

it('offers a dish in two ranges a day and past midnight', function () {
    $schedules = app(DishScheduleRepository::class);
    $dish = stockedDish(10);
    $schedules->persist($dish->id, [1 => [['opens' => '12:00', 'closes' => '15:00'], ['opens' => '20:00', 'closes' => '01:00']]]);
    $menu = $schedules->forDishes([$dish->id]);
    $permits = fn (string $time) => $schedules->permits($menu, CarbonImmutable::parse($time));

    expect($permits('2027-03-01 14:59'))->toBeTrue()
        ->and($permits('2027-03-01 16:00'))->toBeFalse()
        ->and($permits('2027-03-01 23:30'))->toBeTrue()
        ->and($permits('2027-03-02 00:30'))->toBeTrue()
        ->and($permits('2027-03-02 01:00'))->toBeFalse()
        ->and($permits('2027-03-01 00:30'))->toBeFalse();
});

// ============================================================================
// Ingredient Balances
// ============================================================================

it('isolates ingredient sales and cancellation returns by channel', function () {
    $stock = app(IngredientRepository::class);
    $ingredient = $stock->create(['name' => 'Olives', 'stock' => 5]);
    $channel = core()->getCurrentChannel()->id;
    $other = $channel + 1;

    expect($stock->stock([$ingredient->id], $other))->toBeEmpty()
        ->and(fn () => $stock->consume([$ingredient->id => 1], $other))->toThrow(FulfillmentUnavailable::class);

    $stock->consume([$ingredient->id => 2], $channel);
    $stock->restore([$ingredient->id => 2], $other);

    expect($stock->stock([$ingredient->id], $channel)->get($ingredient->id))->toEqual(3)
        ->and(fn () => $stock->correct($ingredient->id, $channel, 5, ['stock' => 8]))->toThrow(ValidationException::class);

    $stock->restore([$ingredient->id => 2], $channel);

    expect($stock->stock([$ingredient->id], $channel)->get($ingredient->id))->toEqual(5);
});

it('sells a shared extra in every channel from that channel\'s own balance', function () {
    $dish = stockedDish(10);
    $stock = app(IngredientRepository::class);
    $ingredient = $stock->create(['name' => 'Capers', 'stock' => 4]);
    $first = core()->getCurrentChannel();
    $second = Channel::factory()->create();
    $group = app(ModifierGroupRepository::class)->saveGroup(null, [
        'name' => 'Toppings',
        'minimum' => 0,
        'maximum' => 2,
        'choices' => [['id' => 'capers', 'label' => 'Capers', 'price' => 1, 'active' => true, 'ingredient_id' => $ingredient->id, 'ingredient_units' => 1]],
    ], [$dish->id]);
    $offered = fn () => app(Modifiers::class)->forDisplay($dish->id)->firstWhere('id', $group->id)->choices[0]['active'];

    core()->setCurrentChannel($second);

    expect($offered())->toBeFalse()
        ->and($stock->balances($second->id)->where('food_ingredients.id', $ingredient->id)->first()->stock)->toEqual(0);

    $stock->correct($ingredient->id, $second->id, 0, ['name' => 'Capers', 'stock' => 9]);
    $stock->consume([$ingredient->id => 2], $second->id);

    expect($offered())->toBeTrue()
        ->and($stock->stock([$ingredient->id], $second->id)->get($ingredient->id))->toEqual(7)
        ->and($stock->stock([$ingredient->id], $first->id)->get($ingredient->id))->toEqual(4);
});

// ============================================================================
// Shared Dish Assignments
// ============================================================================

it('finds dishes by the name the merchant gave them and by their code', function () {
    $groups = app(ModifierGroupRepository::class);
    $dish = stockedDish(10);
    $name = 'Milanesa '.uniqid();

    DB::table('product_flat')->where('product_id', $dish->id)->update(['name' => $name]);

    foreach ([$name, $dish->sku] as $term) {
        $found = $groups->references('dishes', $term, 1, [], null);

        expect($found)->toHaveCount(1)
            ->and($found->first()->id)->toEqual($dish->id)
            ->and($found->first()->label)->toBe($name);
    }

    expect($groups->references('dishes', '', 1, [$dish->id], null)->sole()->label)->toBe($name);
});

it('retains unseen dishes and rolls back invalid changes to a shared recipe', function () {
    $groups = app(ModifierGroupRepository::class);
    $first = stockedDish(10);
    $second = stockedDish(12);
    $third = stockedDish(14);
    $data = [
        'name' => 'Shared sizes',
        'minimum' => 1,
        'maximum' => 1,
        'choices' => [['id' => 'small', 'label' => 'Small', 'active' => true, 'price' => 0]],
    ];

    $group = $groups->editAssignments(null, $data, [$first->id => true, $second->id => true]);
    $groups->editAssignments($group->id, $data, [$second->id => false, $third->id => true]);

    expect($groups->forDish($first->id)->sole()->id)->toBe($group->id)
        ->and($groups->forDish($second->id))->toBeEmpty()
        ->and($groups->forDish($third->id)->sole()->id)->toBe($group->id)
        ->and($groups->references('dishes', $third->sku, 1, [], null, $group->id)->first()->assigned)->toEqual($group->id);

    expect(fn () => $groups->editAssignments($group->id, ['name' => 'Invalid'] + $data, [0 => true]))
        ->toThrow(ValidationException::class);

    expect($group->fresh()->name)->toBe('Shared sizes');
});

it('validates repeated dishes with one query and rejects choices from another dish', function () {
    $first = stockedDish(10);
    $other = stockedDish(11);
    $group = app(ModifierGroupRepository::class)->editAssignments(null, [
        'name' => 'Sizes',
        'minimum' => 1,
        'maximum' => 1,
        'choices' => [['id' => 'large', 'label' => 'Large', 'active' => true, 'price' => 1]],
    ], [$first->id => true]);

    $modifiers = app(Modifiers::class);
    $choices = [$group->id => ['large' => 1]];
    $line = ['product_id' => $first->id, 'additional' => [
        'food_choices' => $choices,
        'food_snapshot' => $modifiers->resolve($first->id, $choices),
    ]];

    $queries = DB::connection()->pretend(fn () => app(ModifierGroupRepository::class)->forDishes(range(1, 401)));
    expect($queries)->toHaveCount(3);

    $modifiers->validateOrder(collect([$line, $line, ['product_id' => $other->id]]));
    $line['product_id'] = $other->id;

    expect(fn () => $modifiers->validateOrder(collect([$line])))->toThrow(FulfillmentUnavailable::class);
});

// ============================================================================
// Slot Occupancy
// ============================================================================

it('counts holds and orders by UTC slot and channel while ignoring cancellations', function () {
    $reservations = app(MealReservationRepository::class);
    $slot = CarbonImmutable::parse('2032-01-01 20:00:00', 'America/Montevideo');
    $channel = Channel::factory()->create()->id;
    $other = Channel::factory()->create()->id;

    foreach (['awaiting', 'received', 'cancelled'] as $status) {
        $reservations->reserve(Order::factory()->create()->id, null, $channel, $slot, 'pickup', $status);
    }

    $reservations->reserve(Order::factory()->create()->id, null, $other, $slot, 'pickup');
    $reservations->reserve(Order::factory()->create()->id, null, $channel, $slot->addMinutes(15), 'delivery');

    expect($reservations->occupancy($channel, $slot, $slot)->all())->toBe([$slot->timestamp => 2])
        ->and($reservations->occupancy($channel, $slot, $slot->addMinutes(15))->get($slot->addMinutes(15)->timestamp))->toBe(1);
});

// ============================================================================
// Mixed Carts
// ============================================================================

it('explains the shared delivery of a mixed cart only where the store ships its other products apart', function (string $mixed) {
    $this->setConfig('sales.carriers.meal.active', '1');
    $this->setConfig('sales.carriers.meal.mixed', $mixed);

    postJson(route('shop.api.checkout.cart.store'), ['product_id' => stockedDish(15)->id, 'quantity' => 1])->assertOk();

    foreach (['shop.checkout.cart.index', 'shop.checkout.onepage.index'] as $page) {
        $response = get(route($page))->assertOk();

        $mixed
            ? $response->assertSee(trans('food::app.mixed-cart'))
            : $response->assertDontSee(trans('food::app.mixed-cart'));
    }
})->with(['1', '0']);

it('offers no shipping method, with a message, to a mixed cart outside the delivery zone', function () {
    $this->setConfig('sales.carriers.meal.active', '1');
    $this->setConfig('sales.carriers.meal.mixed', '1');
    $this->setConfig('sales.carriers.meal.pickup', '0');

    postJson(route('shop.api.checkout.cart.store'), ['product_id' => stockedDish(15)->id, 'quantity' => 1])->assertOk();
    postJson(route('shop.api.checkout.cart.store'), ['product_id' => $this->createSimpleProduct()->id, 'quantity' => 1])->assertOk();

    postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => array_merge($this->storefrontAddress(), ['use_for_shipping' => true]),
    ])->assertOk()->assertJsonPath('data.shippingMethods', []);

    get(route('shop.checkout.onepage.index'))->assertSee(trans('shop::app.checkout.onepage.shipping.unavailable'));
});

// ============================================================================
// Extras In Several Languages
// ============================================================================

it('shows the extras in the shopper\'s language and keeps the store\'s own names for the kitchen', function () {
    $this->setConfig('sales.carriers.meal.active', '1');

    $dish = stockedDish(15);
    $choice = ['id' => 'sauce', 'label' => 'Sauce', 'price' => 1, 'active' => true, 'ingredient_id' => null, 'ingredient_units' => 0];
    $group = app(ModifierGroupRepository::class)->saveGroup(null, [
        'name' => 'Toppings',
        'names' => ['es' => 'Agregados'],
        'minimum' => 0,
        'maximum' => 3,
        'choices' => [$choice + ['labels' => ['es' => 'Salsa']], ['id' => 'plain', 'label' => 'Plain'] + $choice],
    ], [$dish->id]);

    postJson(route('shop.api.checkout.cart.store'), [
        'product_id' => $dish->id,
        'quantity' => 1,
        'food_choices' => [$group->id => ['sauce' => 1, 'plain' => 1]],
    ])->assertOk();

    $names = fn () => collect(Cart::getCart()->items->first()->additional['attributes'])->map(fn ($attribute) => $attribute['attribute_name'].' '.$attribute['option_label'])->implode(', ');

    expect($names())->toContain('Toppings 1 × Sauce', 'Toppings 1 × Plain');

    $snapshot = Cart::getCart()->items->first()->additional['food_snapshot'];

    app()->setLocale('es');

    Cart::collectTotals();

    $item = Cart::getCart()->items->first()->fresh();
    $kitchen = app(Modifiers::class)->kitchenAttributes($item->additional);

    expect($names())->toContain('Agregados 1 × Salsa', 'Agregados 1 × Plain')
        ->and($item->additional['food_snapshot'])->toEqual($snapshot)
        ->and($kitchen['food-'.$group->id.'-sauce']['option_label'])->toStartWith('1 × Sauce')
        ->and(app(Modifiers::class)->forDisplay($dish->id)->first()->name)->toBe('Agregados');
});

// ============================================================================
// Collecting A Meal
// ============================================================================

it('offers only the pickup slots to a shopper who collects the meal', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));

    $this->setConfig([
        'sales.carriers.meal.active' => '1',
        'sales.carriers.meal.delivery' => '1',
        'sales.carriers.meal.country' => 'UY',
        'sales.carriers.meal.postcodes' => '11*',
        'sales.shipping.origin.address' => '18 de Julio 1234',
        'sales.shipping.origin.city' => 'Montevideo',
        'sales.shipping.origin.country' => 'UY',
        'sales.shipping.origin.zipcode' => '11200',
    ]);

    postJson(route('shop.api.checkout.cart.store'), ['product_id' => stockedDish(15)->id, 'quantity' => 1])->assertOk();

    $rates = postJson(route('shop.checkout.onepage.addresses.store'), [
        'pickup' => true,
        'billing' => ['first_name' => 'Ana', 'last_name' => 'Silva', 'email' => 'ana@example.com', 'phone' => '099123456'],
    ])->assertOk()->json('data.shippingMethods.meal.rates');

    expect(collect($rates)->pluck('method')->every(fn ($method) => str_starts_with($method, 'meal_pickup_')))->toBeTrue()
        ->and($rates)->not->toBeEmpty();
});
