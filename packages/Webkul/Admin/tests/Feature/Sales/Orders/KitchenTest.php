<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Webkul\Core\Models\Channel;
use Webkul\Food\Fulfillment;
use Webkul\Food\Mail\MealStatusNotification;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductInventory;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;

/**
 * Create a dish holding the given stock in the default source.
 */
function kitchenDish(int $stock = 20): Product
{
    $dish = test()->createProduct('dish', ['price' => ['float_value' => 12]]);

    ProductInventory::factory()->create(['product_id' => $dish->id, 'inventory_source_id' => 1, 'qty' => $stock]);

    return $dish->fresh();
}

/**
 * Create a pickup order the kitchen has already received.
 */
function kitchenOrder(Product $dish, string $status = 'received', string $payment = 'cashondelivery'): Order
{
    $slot = CarbonImmutable::now()->addHour()->startOfHour();
    $channel = core()->getDefaultChannel();

    $order = test()->createOrder([
        'channel_id' => $channel->id,
        'payment_method' => $payment,
        'shipping_method' => app(Fulfillment::class)->method('pickup', $slot),
        'shipping_title' => 'Pickup',
    ], [['product' => $dish, 'qty_ordered' => 2, 'additional' => [
        'locale' => 'en',
        'attributes' => [['attribute_name' => 'Toppings', 'option_id' => 1, 'option_label' => '2 × Olives']],
    ]]]);

    app(MealReservationRepository::class)->reserve($order->id, null, $channel->id, $slot, 'pickup', $status, 2);

    return $order;
}

/**
 * Advance an order from the board.
 */
function advanceMeal(Order $order, string $from)
{
    return post(route('admin.sales.orders.meal_status', $order->id), ['status' => $from, 'kitchen' => core()->getDefaultChannelCode()]);
}

beforeEach(function () {
    Mail::fake();

    $this->setConfig('sales.carriers.meal.active', '1');
});

// ============================================================================
// Kitchen Board
// ============================================================================

it('shows the pending meals with their dishes, extras and next step', function () {
    $this->loginAsAdmin();

    $dish = kitchenDish();
    $order = kitchenOrder($dish);
    $order->forceFill(['order_note' => 'No onion <b>please</b>'])->save();
    $done = kitchenOrder($dish, 'collected');

    get(route('admin.sales.kitchen.index'))->assertOk()->assertSee('v-kitchen-board', false);

    $html = getJson(route('admin.sales.kitchen.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('html');

    expect($html)->toContain('#'.$order->increment_id, '2 × ', '2 × Olives', 'No onion &lt;b&gt;', trans('food::app.preparing'))
        ->and($html)->not->toContain(route('admin.sales.orders.meal_status', $done->id));
});

it('keeps the board from administrators without its permission', function () {
    $this->loginAsAdminWithPermissions(['sales', 'sales.orders']);

    get(route('admin.sales.kitchen.index'))->assertUnauthorized();
});

it('returns to the board with a notice when another cook advanced the order first', function () {
    $this->loginAsAdmin();

    $order = kitchenOrder(kitchenDish(), 'preparing');

    advanceMeal($order, 'received')->assertRedirect()->assertSessionHas('warning', trans('food::app.stale-status'));

    $this->assertDatabaseHas('meal_reservations', ['order_id' => $order->id, 'status' => 'preparing']);
});

// ============================================================================
// Customer Notices
// ============================================================================

it('emails the customer when the meal is prepared', function () {
    $this->loginAsAdmin();

    $order = kitchenOrder(kitchenDish());

    advanceMeal($order, 'received')->assertRedirect()->assertSessionMissing('warning');

    Mail::assertQueued(MealStatusNotification::class, function ($mail) use ($order) {
        $mail->assertSeeInHtml('meal-status/'.$order->id);
        $mail->assertSeeInHtml(trans('food::app.status-preparing'));

        return $mail->hasTo($order->customer_email);
    });

    Mail::assertQueued(MealStatusNotification::class, 1);
});

it('sends no notices when the store turned them off', function () {
    $this->setConfig('sales.carriers.meal.notify_status', '0');
    $this->loginAsAdmin();

    advanceMeal(kitchenOrder(kitchenDish()), 'received')->assertRedirect();

    Mail::assertNotQueued(MealStatusNotification::class);
});

it('shows the stage only to whoever holds the signed link', function () {
    $order = kitchenOrder(kitchenDish(), 'ready');
    $path = parse_url(app(Fulfillment::class)->statusUrl($order));

    get($path['path'].'?'.$path['query'])->assertOk()
        ->assertSee('#'.$order->increment_id)
        ->assertSee(trans('food::app.ready'))
        ->assertDontSee($order->customer_email);

    get($path['path'])->assertForbidden();
    get('meal-status/'.($order->id + 1).'?'.$path['query'])->assertForbidden();
});

// ============================================================================
// Handoff
// ============================================================================

it('ships and collects a cash order when it is handed over', function () {
    $this->loginAsAdmin();

    $dish = kitchenDish();
    $order = kitchenOrder($dish, 'ready');

    advanceMeal($order, 'ready')->assertRedirect()->assertSessionMissing('warning');

    $order = $order->fresh();

    expect($order->shipments)->toHaveCount(1)
        ->and($order->invoices)->toHaveCount(1)
        ->and($order->invoices->first()->state)->toBe(Invoice::STATUS_PAID)
        ->and($order->status)->toBe(Order::STATUS_COMPLETED)
        ->and((int) $dish->inventories()->sum('qty'))->toBe(18);

    $this->assertDatabaseHas('meal_reservations', ['order_id' => $order->id, 'status' => 'collected']);
});

it('leaves the invoice of a bank transfer to the administrator', function () {
    $this->loginAsAdmin();

    $order = kitchenOrder(kitchenDish(), 'ready', 'moneytransfer');

    advanceMeal($order, 'ready')->assertRedirect();

    expect($order->fresh()->shipments)->toHaveCount(1)
        ->and($order->fresh()->invoices)->toHaveCount(0);
});

it('hands the meal over and asks for the shipment when no source covers it', function () {
    $this->loginAsAdmin();

    $order = kitchenOrder(kitchenDish(1), 'ready');

    advanceMeal($order, 'ready')->assertRedirect()->assertSessionHas('warning', trans('food::app.handoff-open'));

    expect($order->fresh()->shipments)->toHaveCount(0);
    $this->assertDatabaseHas('meal_reservations', ['order_id' => $order->id, 'status' => 'collected']);
});

it('does not read the open invoices of other orders as its own', function () {
    $other = $this->createOrder();
    $this->invoiceOrder($other, [], Invoice::STATUS_PENDING_PAYMENT);

    expect($other->hasOpenInvoice())->toBeTrue()
        ->and($this->createOrder()->hasOpenInvoice())->toBeFalse();
});

// ============================================================================
// Kitchen Load And Ingredients
// ============================================================================

it('limits a slot by dishes as well as by orders', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));

    $this->setConfig([
        'sales.carriers.meal.capacity' => '10',
        'sales.carriers.meal.dish_capacity' => '5',
        'sales.carriers.meal.opening_time' => '11:00',
        'sales.carriers.meal.closing_time' => '11:30',
        'sales.carriers.meal.slot_minutes' => '30',
    ]);

    $order = kitchenOrder(kitchenDish());
    $fulfillment = app(Fulfillment::class);
    $slot = CarbonImmutable::now()->setTime(11, 0);
    $offers = fn (int $dishes) => $fulfillment->available($order->channel_id, core()->getDefaultChannelCode(), $dishes)->has($slot->timestamp);
    $booked = app(MealReservationRepository::class)->occupied($order->channel_id, $slot);

    expect($offers(3))->toBeTrue()
        ->and($offers(4))->toBeFalse()
        ->and($fulfillment->fits(core()->getDefaultChannelCode(), $booked, 3))->toBeTrue()
        ->and($fulfillment->fits(core()->getDefaultChannelCode(), $booked, 4))->toBeFalse();
});

it('warns once when an ingredient reaches the limit of its store', function () {
    $this->setConfig('sales.carriers.meal.low_stock_limit', '4');

    $ingredients = app(IngredientRepository::class);
    $channel = core()->getDefaultChannel();
    $olives = $ingredients->create(['name' => 'Kitchen olives', 'stock' => 6, 'channel_id' => $channel->id]);
    $count = fn () => DB::table('notifications')->where('type', 'food.ingredient_low')->count();
    $before = $count();

    $ingredients->consume([$olives->id => 1], $channel->id);
    expect($count())->toBe($before);

    $ingredients->consume([$olives->id => 1], $channel->id);
    expect($count())->toBe($before + 1);

    $ingredients->consume([$olives->id => 1], $channel->id);
    expect($count())->toBe($before + 1);
});

it('keeps the record of a meal when its channel is deleted', function () {
    $order = kitchenOrder(kitchenDish(), 'collected');
    $channel = Channel::factory()->create();

    DB::table('meal_reservations')->where('order_id', $order->id)->update(['channel_id' => $channel->id]);
    DB::table('channels')->where('id', $channel->id)->delete();

    $this->assertDatabaseHas('meal_reservations', ['order_id' => $order->id, 'channel_id' => null]);
});

// ============================================================================
// Kitchen Ticket And Report
// ============================================================================

it('should print a ticket with the dishes, extras and note of a meal order', function () {
    $order = kitchenOrder(kitchenDish());
    $order->update(['order_note' => 'No <b>onion</b>']);

    $this->loginAsAdmin();

    get(route('admin.sales.kitchen.ticket', $order->id))
        ->assertOk()
        ->assertSee('#'.$order->increment_id)
        ->assertSee('Toppings: 2 × Olives')
        ->assertSee('No <b>onion</b>');

    get(route('admin.sales.kitchen.ticket', $this->createOrder()->id))->assertNotFound();
});

it('should report the demand by time, dish and extra without cancelled or unpaid meals', function () {
    $dish = kitchenDish();
    $order = kitchenOrder($dish);

    $order->items()->first()->update(['additional' => ['food_snapshot' => [7 => [['id' => 'a', 'group' => 'Toppings', 'label' => 'Olives', 'quantity' => 2, 'price' => 1]]]]]);

    kitchenOrder($dish, 'cancelled');
    kitchenOrder($dish, 'awaiting');

    $slot = app(MealReservationRepository::class)->findOneByField('order_id', $order->id)->localSlot();

    $this->loginAsAdmin();

    get(route('admin.sales.kitchen.report', ['start' => $slot->toDateString(), 'end' => $slot->toDateString()]))
        ->assertOk()
        ->assertViewHas('slots', [$slot->format('H:i') => ['orders' => 1, 'dishes' => 2]])
        ->assertViewHas('dishes', [$order->items()->first()->name => 2])
        ->assertViewHas('extras', ['Toppings: Olives' => 4]);

    get(route('admin.sales.kitchen.report', ['start' => $slot->subDays(3)->toDateString(), 'end' => $slot->subDay()->toDateString()]))
        ->assertOk()
        ->assertSee(trans('food::app.report-empty'));

    get(route('admin.sales.kitchen.report', ['start' => '2020-01-01', 'end' => '2027-01-01']))->assertSessionHasErrors('start');
});

it('should keep the ticket and the report to admins who may see the kitchen', function () {
    $order = kitchenOrder(kitchenDish());

    $this->loginAsAdminWithPermissions(['sales', 'sales.orders']);

    get(route('admin.sales.kitchen.ticket', $order->id))->assertUnauthorized();
    get(route('admin.sales.kitchen.report'))->assertUnauthorized();
});
