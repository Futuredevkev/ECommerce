<div class="grid min-w-0 items-end gap-3 rounded-xl border border-gray-200 p-3 text-gray-800 dark:border-gray-800 dark:text-white sm:grid-cols-[2fr_1fr_auto]">
    <input type="hidden" :name="'choices[' + row.index + '][id]'" :value="row.choice.id ?? ''" />

    <label class="grid min-w-0 gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
        {{ trans('food::app.extra') }}
        <input type="text" maxlength="120" class="min-w-0 rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" :name="'choices[' + row.index + '][label]'" :value="row.choice.label ?? ''" />
    </label>

    <label class="grid min-w-0 gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
        {{ trans('food::app.extra-price') }}
        <input type="number" min="0" step="0.0001" max="99999999" class="min-w-0 rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" :name="'choices[' + row.index + '][price]'" :value="row.choice.price ?? 0" />
    </label>

    <label class="flex items-center gap-2 py-2 text-xs font-medium text-gray-800 dark:text-gray-200">
        <input type="hidden" :name="'choices[' + row.index + '][active]'" value="0" />
        <input type="checkbox" :name="'choices[' + row.index + '][active]'" value="1" :checked="Number(row.choice.active ?? 1) === 1" />
        {{ trans('food::app.extra-available') }}
    </label>

    <v-menu-picker kind="ingredients" label="@lang('food::app.ingredient')" :name="'choices[' + row.index + '][ingredient_id]'" :initial="[row.choice.ingredient_id]" except="{{ $group?->id }}"></v-menu-picker>

    <label class="grid min-w-0 gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
        {{ trans('food::app.ingredient-units') }}
        <input type="number" min="1" max="100" class="min-w-0 rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" :name="'choices[' + row.index + '][ingredient_units]'" :value="row.choice.ingredient_units || 1" />
    </label>

    <v-menu-picker kind="sizes" label="@lang('food::app.size-rule')" :name="'choices[' + row.index + '][requires_choice]'" :initial="[row.choice.requires_choice]" except="{{ $group?->id }}"></v-menu-picker>

    @if ($locales->isNotEmpty())
        <details class="text-sm sm:col-span-full">
            <summary class="cursor-pointer font-medium">@lang('food::app.translations')</summary>

            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                @foreach ($locales as $locale)
                    <label class="grid min-w-0 gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                        {{ $locale->name }}
                        <input type="text" maxlength="120" lang="{{ str_replace('_', '-', $locale->code) }}" dir="{{ $locale->direction }}" class="min-w-0 rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" :name="'choices[' + row.index + '][labels][{{ $locale->code }}]'" :value="row.choice.labels?.['{{ $locale->code }}'] ?? ''" />
                    </label>
                @endforeach
            </div>
        </details>
    @endif
</div>
