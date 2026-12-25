<?php

namespace Webkul\Admin\Notifications\Types;

use Webkul\Notification\Types\AbstractType;

class UnmatchedPayment extends AbstractType
{
    /**
     * The icon class shown beside the notification.
     */
    protected string $icon = 'icon-sales';

    /**
     * The colour of the icon.
     */
    protected string $tone = 'red';

    /**
     * Keep the payment's reference, method and amount.
     */
    public function data(mixed $payment): array
    {
        return [
            'unmatched_payment_id' => $payment->id,
            'payment_method' => $payment->payment_method,
            'transaction_id' => $payment->transaction_id,
            'amount' => $payment->amount === null ? null : (float) $payment->amount,
            'currency' => $payment->currency,
        ];
    }

    /**
     * The headline of the notification.
     */
    public function title(array $data): string
    {
        return trans('admin::app.notifications.types.unmatched-payment.title');
    }

    /**
     * The amount taken, the gateway that took it and its reference.
     */
    public function message(array $data): ?string
    {
        return implode(' · ', array_filter([
            isset($data['amount']) ? core()->formatPrice($data['amount'], $data['currency'] ?? null) : null,
            $data['payment_method'] ?? null,
            $data['transaction_id'] ?? null,
        ]));
    }

    /**
     * The list of unmatched payments.
     */
    public function url(array $data): ?string
    {
        return route('admin.sales.unmatched_payments.index');
    }
}
