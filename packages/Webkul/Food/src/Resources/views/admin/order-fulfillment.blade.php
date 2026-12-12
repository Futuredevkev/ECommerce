@if ($reservation)
    <div class="box-shadow mb-4 rounded bg-white p-4 dark:bg-gray-900">
        <p class="font-semibold">{{ trans('food::app.title') }}</p>

        <p class="mt-1">{{ $order->shipping_title }}</p>
        <p>
            {{ $reservation->status === 'awaiting'
                ? trans('admin::app.notifications.order-status-messages.pending-payment')
                : trans('food::app.'.$reservation->status) }}
        </p>

        @if (
            bouncer()->hasPermission('sales.orders.meal_status')
            && $order->status !== \Webkul\Sales\Models\Order::STATUS_CANCELED
            && ($next = \Webkul\Food\Models\MealReservation::NEXT_STATUS[$reservation->status] ?? [])
        )
            <form class="mt-3" method="POST" action="{{ route('admin.sales.orders.meal_status', $order->id) }}">
                @csrf

                <input type="hidden" name="status" value="{{ $reservation->status }}" />

                <button type="submit" class="secondary-button">
                    {{ trans('food::app.'.($reservation->status === 'ready'
                        ? ($reservation->mode === 'pickup' ? 'collected' : 'delivered')
                        : $next[0])) }}
                </button>
            </form>
        @endif
    </div>
@endif
