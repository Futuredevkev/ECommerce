<x-admin::layouts>
    <x-slot:title>
        @lang('food::app.meal-report')
    </x-slot>

    <div class="flex flex-wrap items-center justify-between gap-4">
        <p class="text-xl font-bold text-gray-800 dark:text-white">
            @lang('food::app.meal-report') · <span v-pre>{{ $channel->name ?: $channel->code }}</span>
        </p>

        <a href="{{ route('admin.sales.kitchen.index', ['channel' => $channel->code]) }}" class="secondary-button">@lang('food::app.kitchen')</a>
    </div>

    <form class="mt-4 flex flex-wrap items-end gap-3 text-sm text-gray-800 dark:text-white">
        <input type="hidden" name="channel" value="{{ $channel->code }}" />

        @foreach (['start' => $start, 'end' => $end] as $field => $date)
            <label class="grid gap-1">
                @lang('admin::app.dashboard.index.'.$field.'-date')

                <input type="date" name="{{ $field }}" value="{{ $date }}" required class="rounded border bg-white px-3 py-2 dark:border-gray-800 dark:bg-gray-900" />
            </label>
        @endforeach

        <button type="submit" class="primary-button">@lang('food::app.show-report')</button>
    </form>

    @foreach ($errors->all() as $message)
        <p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>
    @endforeach

    @if (! $slots)
        <p class="mt-4 rounded border border-dashed border-gray-300 p-4 text-sm text-gray-600 dark:border-gray-700 dark:text-gray-300">@lang('food::app.report-empty')</p>
    @else
        <div class="mt-4 grid items-start gap-4 lg:grid-cols-3">
            <section class="box-shadow rounded bg-white p-4 text-gray-800 dark:bg-gray-900 dark:text-white">
                <h2 class="mb-3 font-semibold">@lang('food::app.by-slot')</h2>

                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-gray-600 dark:text-gray-300">
                            <th class="py-1 text-start">@lang('food::app.time')</th>
                            <th class="py-1 text-end">@lang('food::app.orders')</th>
                            <th class="py-1 text-end">@lang('food::app.dishes-sold')</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($slots as $time => $total)
                            <tr>
                                <td class="py-1">{{ $time }}</td>
                                <td class="py-1 text-end">{{ $total['orders'] }}</td>
                                <td class="py-1 text-end">{{ $total['dishes'] ?? 0 }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            @foreach (['top-dishes' => $dishes, 'top-extras' => $extras] as $title => $rows)
                <section class="box-shadow rounded bg-white p-4 text-gray-800 dark:bg-gray-900 dark:text-white">
                    <h2 class="mb-3 font-semibold">@lang('food::app.'.$title)</h2>

                    <ol class="grid gap-2 text-sm" v-pre>
                        @forelse ($rows as $name => $quantity)
                            <li class="flex justify-between gap-3">
                                <span class="min-w-0 wrap-anywhere">{{ $name }}</span>
                                <strong>{{ $quantity }}</strong>
                            </li>
                        @empty
                            <li>@lang('food::app.report-empty')</li>
                        @endforelse
                    </ol>
                </section>
            @endforeach
        </div>
    @endif
</x-admin::layouts>
