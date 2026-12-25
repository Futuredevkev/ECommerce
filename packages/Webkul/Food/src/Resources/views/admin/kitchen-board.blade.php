<div class="grid gap-4 lg:grid-cols-3">
    @foreach (array_keys(\Webkul\Food\Models\MealReservation::NEXT_STATUS) as $stage)
        @php($meals = $stages->get($stage, collect()))

        <section class="min-w-0 rounded bg-gray-200/60 p-3 dark:bg-gray-800/50" aria-label="@lang('food::app.'.$stage)">
            <h2 class="mb-3 flex items-center justify-between font-semibold text-gray-800 dark:text-white">
                @lang('food::app.'.$stage)

                <span class="rounded-full bg-white px-2.5 text-sm dark:bg-gray-900">{{ $meals->count() }}</span>
            </h2>

            <div class="grid gap-3">
                @forelse ($meals as $meal)
                    @php($slot = $meal->localSlot())

                    <article class="box-shadow rounded border bg-white p-4 text-gray-800 dark:bg-gray-900 dark:text-white {{ $slot->isPast() ? 'border-red-600' : 'border-transparent' }}">
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-lg font-bold {{ $slot->isPast() ? 'text-red-700 dark:text-red-400' : '' }}">
                                {{ $slot->locale(app()->getLocale())->isoFormat($slot->isToday() ? 'HH:mm' : 'ddd D HH:mm') }}
                            </p>

                            @if (bouncer()->hasPermission('sales.orders.view'))
                                <a class="text-blue-600 underline" href="{{ route('admin.sales.orders.view', $meal->order_id) }}">#{{ $meal->order->increment_id }}</a>
                            @else
                                <span>#{{ $meal->order->increment_id }}</span>
                            @endif
                        </div>

                        <p class="text-sm text-gray-600 dark:text-gray-300">
                            @lang('food::app.'.$meal->mode) · {{ $meal->order->customer_full_name }}
                        </p>

                        <ul class="mt-3 grid gap-2">
                            @foreach ($meal->order->items as $item)
                                <li>
                                    <strong>{{ (int) $item->qty_ordered }} × {{ $item->name }}</strong>

                                    @foreach (app(\Webkul\Food\Modifiers::class)->kitchenAttributes($item->additional ?? []) as $attribute)
                                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $attribute['attribute_name'] }}: {{ is_array($attribute['option_label']) ? implode(', ', $attribute['option_label']) : $attribute['option_label'] }}</p>
                                    @endforeach
                                </li>
                            @endforeach
                        </ul>

                        @if ($meal->order->order_note)
                            <p class="mt-3 rounded bg-amber-100 p-2 text-sm font-medium text-amber-950 wrap-anywhere">{!! nl2br(e($meal->order->order_note)) !!}</p>
                        @endif

                        <a class="mt-3 inline-block text-sm text-blue-600 underline" href="{{ route('admin.sales.kitchen.ticket', $meal->order_id) }}" target="_blank" rel="noopener">@lang('food::app.print-ticket')</a>

                        @if (bouncer()->hasPermission('sales.orders.meal_status'))
                            <form class="mt-4" method="POST" action="{{ route('admin.sales.orders.meal_status', $meal->order_id) }}">
                                @csrf

                                <input type="hidden" name="status" value="{{ $meal->status }}" />
                                <input type="hidden" name="kitchen" value="{{ $channel->code }}" />

                                <button type="submit" class="primary-button w-full justify-center">@lang('food::app.'.$meal->nextStatus())</button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="rounded border border-dashed border-gray-400 p-4 text-center text-sm text-gray-600 dark:border-gray-600 dark:text-gray-300">@lang('food::app.kitchen-empty')</p>
                @endforelse
            </div>
        </section>
    @endforeach
</div>
