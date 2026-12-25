<?php

use Webkul\Payment\Tests\Concerns\ProvidePaymentHelpers;
use Webkul\Sales\Contracts\Sequencer;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;

uses(ProvidePaymentHelpers::class);

class StoreOwnSequencer implements Sequencer
{
    /**
     * Number every order the same way the store asked for.
     */
    public function generate(): string
    {
        return 'OWN-'.uniqid();
    }
}

// ============================================================================
// Orders And Invoices
// ============================================================================

it('should number an order and its invoice from their own ids', function () {
    $orders = app(OrderRepository::class);

    $data = fn () => (new OrderResource($this->createCartWithItems('cashondelivery')))->jsonSerialize();

    Order::query()->whereKey($orders->create($data())->id)->delete();

    $order = $orders->create($data());

    Invoice::query()->whereKey($this->invoiceOrder($this->createOrder())->id)->delete();

    $invoice = $this->invoiceOrder($order);

    expect($order->refresh()->increment_id)->toBe((string) $order->id)
        ->and($invoice->refresh()->increment_id)->toBe((string) $invoice->id);
});

it('should leave the numbering to the generator the store configured', function () {
    $this->setConfig(['sales.order_settings.order_number.order_number_generator' => StoreOwnSequencer::class]);

    $order = app(OrderRepository::class)->create((new OrderResource($this->createCartWithItems('cashondelivery')))->jsonSerialize());

    expect($order->increment_id)->toStartWith('OWN-');
});
