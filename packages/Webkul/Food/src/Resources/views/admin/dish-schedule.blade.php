@php
    $windows = app(\Webkul\Food\Repositories\DishScheduleRepository::class)
        ->forDishes([$product->id])->get($product->id)?->windows ?? [];
@endphp

<fieldset class="box-shadow rounded bg-white p-4 dark:bg-gray-900">
    <legend class="px-2 font-semibold">{{ trans('food::app.menu-hours') }}</legend>

    <p class="mb-3 text-sm">{{ trans('food::app.menu-hours-help') }}</p>

    <div class="grid gap-2">
        @foreach (range(1, 7) as $day)
            @php($weekday = now()->startOfWeek()->addDays($day - 1)->locale(app()->getLocale())->isoFormat('dddd'))

            <div class="grid grid-cols-[1fr_1fr] items-center gap-2 sm:grid-cols-[1fr_1fr_1fr]">
                <p class="max-sm:col-span-2">{{ $weekday }}</p>

                <input
                    type="time"
                    name="dish_schedule[{{ $day }}][opens]"
                    class="rounded border p-2 dark:bg-gray-950"
                    value="{{ old('dish_schedule.'.$day.'.opens', $windows[$day]['opens'] ?? '') }}"
                    aria-label="{{ $weekday.' '.trans('food::app.opening-time') }}"
                />

                <input
                    type="time"
                    name="dish_schedule[{{ $day }}][closes]"
                    class="rounded border p-2 dark:bg-gray-950"
                    value="{{ old('dish_schedule.'.$day.'.closes', $windows[$day]['closes'] ?? '') }}"
                    aria-label="{{ $weekday.' '.trans('food::app.closing-time') }}"
                />
            </div>
        @endforeach
    </div>

    @error('dish_schedule')
        <p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>
    @enderror
</fieldset>
