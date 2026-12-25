<?php

namespace Webkul\Payment\Contracts;

use Webkul\Checkout\Contracts\Cart;
use Webkul\Sales\Contracts\Order;

interface CheckoutReservations
{
    /**
     * Whether the cart has to be reserved before a gateway may charge it.
     */
    public function applies(Cart $cart): bool;

    /**
     * The moment the reserved service starts, or nothing when the shipping method reserves none.
     */
    public function startsAt(?string $shippingMethod): ?int;

    /**
     * Reserve the order, then let the gateway open its payment without holding any row.
     */
    public function start(Cart $cart, string $method, int $expiresAt, callable $validate, callable $create): Order;

    /**
     * Record the payment on the reserved order once.
     */
    public function confirm(int $orderId, string $channel, string $method, string $reference, callable $settle): ?Order;

    /**
     * Release a reservation the gateway can no longer charge.
     */
    public function release(int $orderId, string $channel, string $method, string $reference): bool;

    /**
     * Hand over every order whose payment deadline has passed.
     */
    public function eachDuePayment(callable $callback): void;
}
