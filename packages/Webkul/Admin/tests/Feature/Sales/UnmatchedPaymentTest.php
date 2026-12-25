<?php

use Webkul\Admin\Notifications\Types\UnmatchedPayment as UnmatchedPaymentNotification;
use Webkul\Sales\Models\UnmatchedPayment;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * Record a payment no order holds.
 */
function unmatchedPayment(array $attributes = []): UnmatchedPayment
{
    return UnmatchedPayment::query()->create(array_merge([
        'payment_method' => 'stripe',
        'transaction_id' => 'pi_'.uniqid(),
        'customer_email' => 'buyer@example.com',
        'amount' => 25.5,
        'currency' => 'USD',
        'status' => UnmatchedPayment::STATUS_PENDING,
    ], $attributes));
}

// ============================================================================
// Index
// ============================================================================

it('should return the unmatched payments index page', function () {
    $this->loginAsAdmin();

    get(route('admin.sales.unmatched_payments.index'))
        ->assertOk()
        ->assertSeeText(trans('admin::app.sales.unmatched-payments.index.title'));
});

it('should deny guest access to the unmatched payments index page', function () {
    get(route('admin.sales.unmatched_payments.index'))
        ->assertRedirect(route('admin.session.create'));
});

it('should list a payment with the order its cart already has', function () {
    $order = $this->createOrder();

    $payment = unmatchedPayment(['order_id' => $order->id]);

    $this->loginAsAdmin();

    $record = collect(getJson(route('admin.sales.unmatched_payments.index'), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->json('records'))->firstWhere('id', $payment->id);

    expect($record['transaction_id'])->toBe($payment->transaction_id)
        ->and($record['order_id'])->toContain(route('admin.sales.orders.view', $order->id))
        ->and($record['actions'])->toHaveCount(1);
});

// ============================================================================
// Resolve
// ============================================================================

it('should mark a payment as resolved', function () {
    $payment = unmatchedPayment();

    $this->loginAsAdmin();

    postJson(route('admin.sales.unmatched_payments.resolve', $payment->id))
        ->assertOk()
        ->assertJsonPath('message', trans('admin::app.sales.unmatched-payments.index.resolve-success'));

    expect($payment->refresh()->status)->toBe(UnmatchedPayment::STATUS_RESOLVED);
});

// ============================================================================
// Notification
// ============================================================================

it('should tell the admin what was paid and where to deal with it', function () {
    $payment = unmatchedPayment();

    $type = app(UnmatchedPaymentNotification::class);

    $data = $type->data($payment);

    expect($type->message($data))->toContain($payment->transaction_id)
        ->and($type->url($data))->toBe(route('admin.sales.unmatched_payments.index'));
});
