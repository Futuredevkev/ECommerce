@if ($groups->isNotEmpty())
    @php
        $choicesId = 'food-choices-'.\Illuminate\Support\Str::random(8);
    @endphp

    <x-shop::products.options-group product-type="dish">
        <div class="my-5 grid gap-4" id="{{ $choicesId }}">
            @foreach ($groups as $group)
                <fieldset class="grid gap-2 rounded border p-3">
                    <legend class="wrap-anywhere px-1 font-semibold" v-pre>{{ $group->name }}</legend>

                    <p class="text-sm">
                        {{ trans('food::app.minimum-extras') }} {{ $group->minimum }} ·
                        {{ trans('food::app.maximum-extras') }} {{ $group->maximum }}
                    </p>

                    @foreach ($group->choices as $choice)
                        <label class="flex items-center justify-between gap-3">
                            <span class="wrap-anywhere" v-pre>
                                {{ $choice['label'] }} · {{ core()->currency($choice['price']) }}

                                @unless ($choice['active'])
                                    ({{ trans('admin::app.catalog.products.index.datagrid.out-of-stock') }})
                                @endunless
                            </span>

                            <input
                                class="w-20 rounded border px-2 py-2"
                                type="number"
                                name="food_choices[{{ $group->id }}][{{ $choice['id'] }}]"
                                min="0"
                                step="1"
                                max="{{ $group->maximum }}"
                                value="{{ $selected[$group->id][$choice['id']] ?? 0 }}"
                                data-extra-price="{{ core()->convertPrice($choice['price']) }}"
                                data-choice-id="{{ $choice['id'] }}"
                                data-requires-choice="{{ $choice['requires_choice'] ?? '' }}"
                                data-available="{{ $choice['active'] ? '1' : '0' }}"
                                @disabled(! $choice['active'])
                            />
                        </label>
                    @endforeach
                </fieldset>
            @endforeach

            <p class="text-sm font-medium">
                {{ trans('food::app.extras-subtotal') }}
                <output aria-live="polite">{{ core()->currency(0) }}</output>
            </p>
        </div>
    </x-shop::products.options-group>

    @push('scripts')
        <script type="module">
            const refresh = () => {
                const controls = document.getElementById(@js($choicesId));
                const inputs = [...controls.querySelectorAll('input[data-extra-price]')];
                const format = new Intl.NumberFormat(@js(str_replace('_', '-', app()->getLocale())), {
                    style: 'currency',
                    currency: @js(core()->getCurrentCurrencyCode()),
                });
                const update = () => {
                    const selected = new Set(inputs.filter(input => input.valueAsNumber > 0 && input.dataset.available === '1' && ! input.dataset.requiresChoice).map(input => input.dataset.choiceId));
                    inputs.forEach(input => {
                        input.disabled = input.dataset.available !== '1' || (input.dataset.requiresChoice && ! selected.has(input.dataset.requiresChoice));
                    });
                    const amount = inputs.filter(input => ! input.disabled).reduce((total, input) => total + Number(input.dataset.extraPrice) * (input.valueAsNumber || 0), 0);
                    controls.querySelector('output').value = format.format(amount);
                };

                controls.addEventListener('input', update);
                update();
            };

            window.addEventListener('load', refresh, { once: true });
        </script>
    @endpush
@endif
