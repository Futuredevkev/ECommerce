<?php

use Illuminate\Support\Carbon;
use Webkul\BookingProduct\Helpers\EventTicket;
use Webkul\BookingProduct\Helpers\RentalSlot;
use Webkul\BookingProduct\Listeners\Order as OrderListener;
use Webkul\BookingProduct\Models\BookingProduct;
use Webkul\Product\Models\Product;
use Webkul\Sales\Exceptions\InsufficientInventoryException;
use Webkul\Sales\Models\Order;

/**
 * Create a booking product with one unit, and its rental rates or tickets.
 */
function bookable(string $type, array $attributes = []): BookingProduct
{
    $product = Product::factory()->create(['type' => 'booking', 'attribute_family_id' => 1]);

    $booking = BookingProduct::create(array_merge([
        'product_id' => $product->id,
        'type' => $type,
        'qty' => 1,
        'available_every_week' => 1,
    ], $attributes));

    if ($type === 'rental') {
        $booking->rental_slot()->create([
            'renting_type' => 'daily_hourly',
            'daily_price' => 10,
            'hourly_price' => 2,
            'same_slot_all_days' => 1,
            'slots' => [['from' => '09:00', 'to' => '18:00']],
        ]);
    }

    return $booking->refresh();
}

/**
 * A cart line asking for a unit of a booking.
 */
function bookingLine(BookingProduct $booking, array $choice): array
{
    return ['product_id' => $booking->product_id, 'quantity' => 1, 'additional' => ['booking' => $choice]];
}

/**
 * Place an order for a unit of a booking, as the checkout does once the order is saved.
 */
function bookUnit(BookingProduct $booking, array $choice): Order
{
    $order = test()->createOrder([], [[
        'type' => 'booking',
        'product_id' => $booking->product_id,
        'qty_ordered' => 1,
        'additional' => ['product_id' => $booking->product_id, 'booking' => $choice],
    ]]);

    app(OrderListener::class)->afterPlaceOrder($order);

    return $order;
}

/**
 * An hourly rental choice for tomorrow between two hours.
 */
function rentedHours(int $from, int $to): array
{
    $day = Carbon::tomorrow();

    return [
        'renting_type' => 'hourly',
        'date' => $day->format('Y-m-d'),
        'slot' => ['from' => $day->copy()->setHour($from)->timestamp, 'to' => $day->copy()->setHour($to)->timestamp],
    ];
}

/**
 * A daily rental choice between two days from today.
 */
function rentedDays(int $from, int $to): array
{
    return [
        'renting_type' => 'daily',
        'date_from' => Carbon::today()->addDays($from)->format('Y-m-d'),
        'date_to' => Carbon::today()->addDays($to)->format('Y-m-d'),
    ];
}

// ============================================================================
// Rentals
// ============================================================================

it('should tell which hours of a rental are still free', function (int $from, int $to, bool $free) {
    $rental = bookable('rental');

    bookUnit($rental, rentedHours(10, 14));

    expect(app(RentalSlot::class)->isItemHaveQuantity(bookingLine($rental, rentedHours($from, $to))))->toBe($free);
})->with([
    'the hour right before' => [9, 10, true],
    'the hours right after' => [14, 16, true],
    'an hour inside the booking' => [11, 12, false],
    'hours that cover the booking' => [9, 16, false],
    'hours that start inside it' => [13, 15, false],
]);

it('should tell which days of a rental are still free', function (int $from, int $to, bool $free) {
    $rental = bookable('rental');

    bookUnit($rental, rentedDays(4, 8));

    expect(app(RentalSlot::class)->isItemHaveQuantity(bookingLine($rental, rentedDays($from, $to))))->toBe($free);
})->with([
    'the day right before' => [3, 3, true],
    'the day right after' => [9, 9, true],
    'a day inside the booking' => [6, 6, false],
    'days that cover the booking' => [2, 10, false],
]);

// ============================================================================
// Orders
// ============================================================================

it('should refuse an order for a booking that ran out while it was being placed', function () {
    $rental = bookable('rental');

    bookUnit($rental, rentedHours(10, 12));

    bookUnit($rental, rentedHours(11, 12));
})->throws(InsufficientInventoryException::class);

it('should refuse an order for an event ticket that ran out while it was being placed', function () {
    $event = bookable('event', ['available_from' => now()->addDay(), 'available_to' => now()->addDays(2)]);
    $ticket = $event->event_tickets()->create(['price' => 5, 'qty' => 1]);
    $choice = ['ticket_id' => $ticket->id, 'slot' => $event->available_from->timestamp.'-'.$event->available_to->timestamp];

    bookUnit($event, $choice);

    bookUnit($event, $choice);
})->throws(InsufficientInventoryException::class);

it('should not sell a ticket left in the cart until the event was over', function () {
    $event = bookable('event', ['available_from' => now()->subDays(2), 'available_to' => now()->subDay()]);
    $ticket = $event->event_tickets()->create(['price' => 5, 'qty' => 10]);

    expect(app(EventTicket::class)->isItemHaveQuantity(bookingLine($event, ['ticket_id' => $ticket->id])))->toBeFalse();
});
