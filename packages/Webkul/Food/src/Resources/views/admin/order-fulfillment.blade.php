@if ($reservation)
    <div class="box-shadow mb-4 rounded bg-white p-4 text-gray-800 dark:bg-gray-900 dark:text-white">
        <p class="font-semibold text-gray-800 dark:text-white">{{ trans('food::app.title') }}</p>

        <p class="mt-1 text-gray-700 dark:text-gray-200">{{ $order->shipping_title }}</p>
        <p class="text-gray-600 dark:text-gray-300">
            {{ $reservation->status === 'awaiting'
                ? trans('admin::app.notifications.order-status-messages.pending-payment')
                : trans('food::app.'.$reservation->status) }}
        </p>

        @if (
            bouncer()->hasPermission('sales.orders.meal_status')
            && ! in_array($order->status, [\Webkul\Sales\Models\Order::STATUS_CANCELED, \Webkul\Sales\Models\Order::STATUS_CLOSED], true)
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

        @if (
            $order->isAwaitingCheckoutPayment()
            && bouncer()->hasPermission('sales.orders.meal_status')
            && bouncer()->hasPermission('sales.orders.cancel')
        )
            <form class="mt-3 grid justify-items-start gap-2" method="POST" action="{{ route('admin.sales.orders.meal_hold', $order->id) }}">
                @csrf

                <p class="text-sm text-gray-600 dark:text-gray-300">@lang('food::app.release-hold-help')</p>

                <button type="submit" class="secondary-button">@lang('food::app.release-hold')</button>
            </form>
        @endif
    </div>
@endif
