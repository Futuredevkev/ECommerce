<?php

namespace Webkul\Food\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Food\Contracts\MealReservation as MealReservationContract;
use Webkul\Food\Fulfillment;
use Webkul\Sales\Models\OrderProxy;

class MealReservation extends Model implements MealReservationContract
{
    /**
     * Fulfillment status changes permitted from each operational state.
     */
    public const NEXT_STATUS = [
        'received' => ['preparing'],
        'preparing' => ['ready'],
        'ready' => ['collected', 'delivered'],
    ];

    /**
     * Values captured when the order is created.
     */
    protected $fillable = ['order_id', 'cart_id', 'channel_id', 'slot_at', 'mode', 'dishes', 'status'];

    /**
     * Keep slot comparisons in UTC.
     */
    protected $casts = ['slot_at' => 'immutable_datetime'];

    /**
     * The order the kitchen prepares.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderProxy::modelClass());
    }

    /**
     * The start of the slot, in the time zone of the store that serves it.
     */
    public function localSlot(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->getRawOriginal('slot_at'), 'UTC')
            ->setTimezone(app(Fulfillment::class)->timezone($this->order->channel->code ?? ''));
    }

    /**
     * The stage that follows the current one for this fulfillment mode, if any.
     */
    public function nextStatus(): ?string
    {
        return $this->status === 'ready'
            ? ($this->mode === 'pickup' ? 'collected' : 'delivered')
            : (self::NEXT_STATUS[$this->status][0] ?? null);
    }
}
