<?php

namespace Webkul\Sales\Repositories;

use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Event;
use Throwable;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Core\Eloquent\Repository;
use Webkul\Sales\Contracts\UnmatchedPayment as UnmatchedPaymentContract;
use Webkul\Sales\Models\UnmatchedPayment;

class UnmatchedPaymentRepository extends Repository
{
    /**
     * Create a new repository instance.
     *
     * @return void
     */
    public function __construct(
        protected CartRepository $cartRepository,
        protected OrderRepository $orderRepository,
        protected OrderTransactionRepository $orderTransactionRepository,
        Container $container
    ) {
        parent::__construct($container);
    }

    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return UnmatchedPaymentContract::class;
    }

    /**
     * Place the order for a payment the gateway confirmed, recording the payment when no order ends up holding it.
     * The amount is asked for only then, and answers with nothing when the gateway took no money.
     *
     * @param  callable(): ?array{amount: float|null, currency: string|null}  $paid
     */
    public function guard(string $method, ?string $transactionId, ?int $cartId, callable $paid, callable $place): mixed
    {
        try {
            $result = $place();
        } catch (LockTimeoutException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->reconcile($method, $transactionId, $cartId, $paid);

            throw $e;
        }

        $this->reconcile($method, $transactionId, $cartId, $paid);

        return $result;
    }

    /**
     * Close a recorded payment once it has been refunded or an order holds it.
     */
    public function resolve(string $method, string $transactionId): void
    {
        $this->model->newQuery()
            ->where('payment_method', $method)
            ->where('transaction_id', $transactionId)
            ->where('status', UnmatchedPayment::STATUS_PENDING)
            ->update(['status' => UnmatchedPayment::STATUS_RESOLVED]);
    }

    /**
     * Record or close the payment by whether an order holds it. A failure here is reported rather than thrown,
     * so it can never undo an order or have the gateway repeat a payment that was settled.
     */
    protected function reconcile(string $method, ?string $transactionId, ?int $cartId, callable $paid): void
    {
        if (empty($transactionId)) {
            return;
        }

        try {
            if ($this->orderTransactionRepository->findOneWhere(['transaction_id' => $transactionId])) {
                $this->resolve($method, $transactionId);

                return;
            }

            if ($payment = $paid()) {
                $this->record($method, $transactionId, $cartId, $payment);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Save the payment once, however many times the gateway reports it, and announce it the first time.
     */
    protected function record(string $method, string $transactionId, ?int $cartId, array $payment): void
    {
        $cart = $cartId ? $this->cartRepository->find($cartId) : null;

        $recorded = $this->model->newQuery()->insertOrIgnore([
            'payment_method' => $method,
            'transaction_id' => $transactionId,
            'cart_id' => $cartId,
            'order_id' => $cartId ? $this->orderRepository->findOneWhere(['cart_id' => $cartId])?->id : null,
            'customer_email' => $cart?->customer_email ?? $cart?->billing_address?->email,
            'amount' => $payment['amount'] ?? null,
            'currency' => isset($payment['currency']) ? strtoupper($payment['currency']) : null,
            'status' => UnmatchedPayment::STATUS_PENDING,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($recorded) {
            Event::dispatch('sales.unmatched_payment.create.after', $this->findOneWhere([
                'payment_method' => $method,
                'transaction_id' => $transactionId,
            ]));
        }
    }
}
