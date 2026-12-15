<div class="grid items-end gap-2 rounded border border-gray-200 p-3 text-gray-800 dark:border-gray-800 dark:text-white sm:grid-cols-[2fr_1fr_auto]">
    <input type="hidden" name="choices[{{ $index }}][id]" value="{{ $choice['id'] ?? '' }}" />

    <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
        {{ trans('food::app.extra') }}
        <input type="text" maxlength="120" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="choices[{{ $index }}][label]" value="{{ $choice['label'] ?? '' }}" />
    </label>

    <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
        {{ trans('food::app.extra-price') }}
        <input type="number" min="0" step="0.0001" max="99999999" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="choices[{{ $index }}][price]" value="{{ $choice['price'] ?? 0 }}" />
    </label>

    <label class="flex items-center gap-2 py-2 text-xs font-medium text-gray-800 dark:text-gray-200">
        <input type="hidden" name="choices[{{ $index }}][active]" value="0" />
        <input type="checkbox" name="choices[{{ $index }}][active]" value="1" @checked($choice['active'] ?? true) />
        {{ trans('food::app.extra-available') }}
    </label>

    <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
        {{ trans('food::app.ingredient') }}
        <select name="choices[{{ $index }}][ingredient_id]" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white">
            <option value="">—</option>
            @foreach ($ingredients as $ingredient)
                <option value="{{ $ingredient->id }}" @selected(($choice['ingredient_id'] ?? null) == $ingredient->id)>
                    {{ $ingredient->name }}
                </option>
            @endforeach
        </select>
    </label>

    <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
        {{ trans('food::app.ingredient-units') }}
        <input type="number" min="1" max="100" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="choices[{{ $index }}][ingredient_units]" value="{{ ($choice['ingredient_units'] ?? 0) ?: 1 }}" />
    </label>

    <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
        {{ trans('food::app.size-rule') }}
        <select name="choices[{{ $index }}][requires_choice]" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white">
            <option value="">—</option>
            @foreach ($baseChoices as $choiceId => $choiceLabel)
                <option value="{{ $choiceId }}" @selected(($choice['requires_choice'] ?? null) === $choiceId)>
                    {{ $choiceLabel }}
                </option>
            @endforeach
        </select>
    </label>
</div>
