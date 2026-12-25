<?php

namespace Webkul\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Sales\Contracts\UnmatchedPayment as UnmatchedPaymentContract;

class UnmatchedPayment extends Model implements UnmatchedPaymentContract
{
    /**
     * Status of a payment the store still has to refund or turn into an order.
     */
    public const STATUS_PENDING = 'pending';

    /**
     * Status of a payment that has been dealt with.
     */
    public const STATUS_RESOLVED = 'resolved';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = [
        'id',
        'created_at',
        'updated_at',
    ];
}
