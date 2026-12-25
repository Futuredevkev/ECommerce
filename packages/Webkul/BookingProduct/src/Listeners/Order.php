<?php

namespace Webkul\BookingProduct\Listeners;

use Webkul\BookingProduct\Helpers\Booking;
use Webkul\BookingProduct\Repositories\BookingProductRepository;
use Webkul\BookingProduct\Repositories\BookingRepository;
use Webkul\Sales\Contracts\OrderItem;
use Webkul\Sales\Exceptions\InsufficientInventoryException;

class Order
{
    /**
     * Create a new listener instance.
     *
     * @return void
     */
    public function __construct(
        protected BookingRepository $bookingRepository,
        protected BookingProductRepository $bookingProductRepository,
        protected Booking $bookingHelper
    ) {}

    /**
     * Record the bookings of an order, refusing it when another order took the last units first.
     *
     * @param  \Webkul\Sales\Contracts\Order  $order
     */
    public function afterPlaceOrder($order)
    {
        $items = $order->items()->where('type', 'booking')->get();

        if ($items->isEmpty()) {
            return;
        }

        $bookingProducts = $this->bookingProductRepository->lockForProducts($items->pluck('product_id')->all());

        $this->bookingRepository->create(['order' => $order]);

        foreach ($items as $item) {
            $bookingProduct = $bookingProducts->firstWhere('product_id', $item->product_id);

            if (
                $bookingProduct
                && ! $this->isCovered($item, $bookingProduct->type)
            ) {
                throw new InsufficientInventoryException(trans('shop::app.checkout.cart.inventory-warning'));
            }
        }
    }

    /**
     * Whether the units of a booking cover every order placed for it, the one of this item included.
     */
    protected function isCovered(OrderItem $item, string $type): bool
    {
        return app($this->bookingHelper->getTypeHelper($type))->isItemHaveQuantity([
            'product_id' => $item->product_id,
            'quantity' => 0,
            'additional' => $item->additional,
            'for_order' => true,
        ]);
    }
}
