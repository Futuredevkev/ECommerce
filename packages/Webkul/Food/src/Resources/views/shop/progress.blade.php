@php($stages = ['received', 'preparing', 'ready', $reservation->mode === 'pickup' ? 'collected' : 'delivered'])

<section class="my-6 rounded-xl border border-zinc-200 p-6" aria-label="@lang('food::app.title')">
    <p class="text-lg font-semibold">#{{ $order->increment_id }}</p>
    <p class="mt-1 text-zinc-600">{{ $order->shipping_title }}</p>

    @if (in_array($reservation->status, $stages, true))
        <ol class="mt-5 grid gap-3">
            @foreach ($stages as $stage)
                @php($reached = $loop->index <= array_search($reservation->status, $stages, true))

                <li
                    class="flex items-center gap-3 {{ $reached ? 'font-medium' : 'text-zinc-500' }}"
                    @if ($stage === $reservation->status) aria-current="step" @endif
                >
                    <span class="grid h-6 w-6 place-items-center rounded-full border text-xs {{ $reached ? 'border-green-700 bg-green-700 text-white' : 'border-zinc-300' }}" aria-hidden="true">{{ $reached ? '✓' : '' }}</span>
                    @lang('food::app.'.$stage)
                </li>
            @endforeach
        </ol>
    @else
        <p class="mt-4 font-medium">
            {{ $reservation->status === 'awaiting'
                ? trans('admin::app.notifications.order-status-messages.pending-payment')
                : trans('food::app.'.$reservation->status) }}
        </p>
    @endif
</section>
