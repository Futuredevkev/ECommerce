<?php

namespace Webkul\Food;

use Illuminate\Support\Facades\Mail;
use Webkul\Inventory\Contracts\InventorySource;
use Webkul\Food\Contracts\MealReservation;
use Webkul\Food\Mail\MealStatusNotification;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Sales\Contracts\Order;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order as OrderModel;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\ShipmentRepository;

class MealProgress
{
    /**
     * Create the service that moves a meal through the kitchen.
     */
    public function __construct(
        protected Fulfillment $fulfillment,
        protected MealReservationRepository $reservations,
        protected OrderRepository $orders,
        protected ShipmentRepository $shipments,
        protected InvoiceRepository $invoices,
    ) {}

    /**
     * Move an order to its next stage if it is still at the expected one, closing the sale on handoff.
     */
    public function advance(int $orderId, string $expected): bool
    {
        $advanced = $this->reservations->transaction(function () use ($orderId, $expected) {
            $reservation = $this->reservations->forOrder($orderId);
            $order = $this->orders->findOrFail($orderId);
            $next = $reservation?->nextStatus();

            if (
                ! $next
                || $reservation->status !== $expected
                || in_array($order->status, [OrderModel::STATUS_CANCELED, OrderModel::STATUS_CLOSED], true)
            ) {
                return false;
            }

            $reservation->update(['status' => $next]);

            if (in_array($next, ['collected', 'delivered'], true)) {
                $this->ship($order);
                $this->collect($order);
            }

            return true;
        });

        if ($advanced) {
            $this->notify($this->reservations->findOneWhere(['order_id' => $orderId]));
        }

        return $advanced;
    }

    /**
     * Record the shipment from the first inventory source that covers the whole order.
     */
    protected function ship(Order $order): void
    {
        if (! $order->canShip()) {
            return;
        }

        $items = $order->items->filter(fn ($item) => $item->canShip());
        $source = $order->channel->inventory_sources->first(fn ($source) => $items->every(fn ($item) => $this->covers($source, $item)));

        if (! $source) {
            return;
        }

        $this->shipments->create([
            'order_id' => $order->id,
            'shipment' => [
                'carrier_title' => $order->shipping_title,
                'track_number' => '',
                'source' => $source->id,
                'items' => $items->mapWithKeys(fn ($item) => [$item->id => [$source->id => $item->qty_to_ship]])->all(),
            ],
        ]);
    }

    /**
     * Whether a source holds what is left to ship of an item, counting each part of a composite product.
     */
    protected function covers(InventorySource $source, mixed $item): bool
    {
        $parts = $item->getTypeInstance()->isComposite() ? $item->children : collect([$item]);

        return $parts->every(function ($part) use ($source, $item) {
            if (! $part->product?->manage_stock) {
                return true;
            }

            $needed = $part->is($item) || ! $part->qty_ordered
                ? $item->qty_to_ship
                : $part->qty_ordered / $item->qty_ordered * $item->qty_to_ship;

            return $part->product->inventories()->where('inventory_source_id', $source->id)->sum('qty') >= $needed;
        });
    }

    /**
     * Take cash on delivery as paid on handoff; any other payment keeps its own circuit.
     */
    protected function collect(Order $order): void
    {
        $order = $this->orders->findOrFail($order->id);

        if ($order->payment?->method !== 'cashondelivery') {
            return;
        }

        $open = $order->invoices->whereIn('state', [Invoice::STATUS_PENDING, Invoice::STATUS_PENDING_PAYMENT]);
        $open->each(fn ($invoice) => $this->invoices->updateState($invoice, Invoice::STATUS_PAID));

        if ($order->canInvoice()) {
            $this->invoices->create([
                'order_id' => $order->id,
                'invoice' => ['items' => $order->items->mapWithKeys(fn ($item) => [$item->id => $item->qty_to_invoice])->all()],
            ]);
        } elseif ($open->isNotEmpty()) {
            $this->orders->updateOrderStatus($order);
        }
    }

    /**
     * Tell the customer the meal is being prepared or ready; the shipment email covers the handoff.
     */
    protected function notify(MealReservation $reservation): void
    {
        $order = $reservation->order;

        if (
            ! in_array($reservation->status, ['preparing', 'ready'], true)
            || ! $this->fulfillment->notifiesCustomer($order->channel->code)
        ) {
            return;
        }

        try {
            Mail::queue((new MealStatusNotification($reservation, $reservation->status))->locale($order->items->first()?->additional['locale'] ?? app()->getLocale()));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
