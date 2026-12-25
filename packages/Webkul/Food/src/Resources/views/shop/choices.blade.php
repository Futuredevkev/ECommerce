@if ($groups->isNotEmpty())
    @php
        $choicesId = 'food-choices-'.\Illuminate\Support\Str::random(8);
    @endphp

    <x-shop::products.options-group product-type="dish">
        <div class="my-5 grid gap-4" id="{{ $choicesId }}">
            @foreach ($groups as $group)
                @php($single = $group->maximum === 1 && $group->minimum === 1)
                <fieldset class="grid min-w-0 gap-2 rounded-xl border border-gray-200 p-4" data-max="{{ $group->maximum }}" data-min="{{ $group->minimum }}">
                    <legend class="wrap-anywhere px-1 font-semibold" v-pre>{{ $group->name }}</legend>

                    <p class="text-sm">
                        {{ trans('food::app.minimum-extras') }} {{ $group->minimum }} ·
                        {{ trans('food::app.maximum-extras') }} {{ $group->maximum }}
                    </p>

                    @foreach ($group->choices as $choice)
                        @php($counter = $group->maximum > 1 && empty($choice['removable']))
                        <{{ $counter ? 'div' : 'label' }} data-option class="flex min-h-12 items-center justify-between gap-1.5 rounded-lg border border-transparent px-2 py-1 has-checked:border-current has-checked:bg-gray-50">
                            @if ($single)
                                <input type="radio" class="size-5 shrink-0" name="dish_size[{{ $group->id }}]" value="{{ $choice['id'] }}" @checked(! empty($selected[$group->id][$choice['id']])) @disabled(! $choice['active']) />
                            @endif
                            <span class="min-w-0 flex-1 wrap-anywhere" v-pre>
                                {{ $choice['label'] }} · {{ core()->currency($choice['price']) }}

                                @unless ($choice['active'])
                                    ({{ trans('admin::app.catalog.products.index.datagrid.out-of-stock') }})
                                @endunless

                                @if ($choice['requires_choice'] ?? null)
                                    <small class="block" data-dependency>@lang('food::app.select-size')</small>
                                @endif
                            </span>

                            @if (! $single && ($group->maximum === 1 || ! empty($choice['removable'])))
                                <input type="checkbox" class="size-5 shrink-0" @checked(! empty($selected[$group->id][$choice['id']])) @disabled(! $choice['active']) />
                            @endif
                            @if ($counter)
                                <button type="button" data-quantity="-1" class="size-11 shrink-0 rounded-full border border-gray-300 text-lg disabled:opacity-40" aria-label="− {{ $choice['label'] }}">−</button>
                            @endif
                            <input
                                class="w-12 rounded-lg border border-gray-300 px-1 py-2 text-center [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none"
                                type="{{ $single || $group->maximum === 1 || ! empty($choice['removable']) ? 'hidden' : 'number' }}"
                                name="food_choices[{{ $group->id }}][{{ $choice['id'] }}]"
                                aria-label="{{ $choice['label'] }}"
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
                            @if ($counter)
                                <button type="button" data-quantity="1" class="size-11 shrink-0 rounded-full border border-gray-300 text-lg disabled:opacity-40" aria-label="+ {{ $choice['label'] }}">+</button>
                            @endif
                        </{{ $counter ? 'div' : 'label' }}>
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
                if (!controls) return;
                const inputs = [...controls.querySelectorAll('input[data-extra-price]')];
                const format = new Intl.NumberFormat(@js(str_replace('_', '-', app()->getLocale())), {
                    style: 'currency',
                    currency: @js(core()->getCurrentCurrencyCode()),
                });
                const toggle = input => input.closest('[data-option]').querySelector('input:is([type=radio], [type=checkbox])');
                const sync = input => {
                    const control = toggle(input);
                    if (control) input.value = control.checked ? 1 : 0;
                };
                const update = () => {
                    inputs.forEach(sync);
                    const selected = new Set(inputs.filter(input => Number(input.value) > 0 && input.dataset.available === '1' && ! input.dataset.requiresChoice).map(input => input.dataset.choiceId));
                    inputs.forEach(input => {
                        input.disabled = input.dataset.available !== '1' || (input.dataset.requiresChoice && ! selected.has(input.dataset.requiresChoice));
                        const control = toggle(input);
                        if (control) control.disabled = input.disabled;
                        input.closest('[data-option]').querySelectorAll('[data-quantity]').forEach(button => {
                            button.disabled = input.disabled || (button.dataset.quantity === '1' ? Number(input.value) >= Number(input.closest('fieldset').dataset.max) : !Number(input.value));
                        });
                        const hint = input.closest('[data-option]').querySelector('[data-dependency]');
                        if (hint) hint.hidden = !input.disabled;
                        if (input.disabled) {
                            if (control) control.checked = false;
                            input.value = 0;
                        }
                    });
                    controls.querySelectorAll('fieldset').forEach(group => {
                        const fields = [...group.querySelectorAll('[data-choice-id]')];
                        const total = fields.reduce((sum, field) => sum + Number(field.value), 0);
                        const full = total >= Number(group.dataset.max);
                        fields.forEach(field => {
                            const option = field.closest('[data-option]');
                            const plus = option.querySelector('[data-quantity="1"]');
                            const check = option.querySelector('input[type=checkbox]');
                            if (plus && full) plus.disabled = true;
                            if (check && full && !check.checked) check.disabled = true;
                            if (field.type === 'number') field.max = Math.max(0, Number(group.dataset.max) - total + Number(field.value));
                        });
                    });
                    const amount = inputs.filter(input => ! input.disabled).reduce((total, input) => total + Number(input.dataset.extraPrice) * (Number(input.value) || 0), 0);
                    controls.querySelector('output').value = format.format(amount);
                };

                controls.addEventListener('click', event => {
                    const step = event.target.closest('[data-quantity]');
                    if (!step) return;
                    event.preventDefault();
                    const input = step.closest('[data-option]').querySelector('input[type=number]');
                    if (step.dataset.quantity === '1') input.stepUp();
                    else input.stepDown();
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                });
                controls.addEventListener('input', update);
                update();
            };

            if (document.readyState === 'complete') refresh();
            else window.addEventListener('load', refresh, { once: true });
        </script>
    @endpush
@endif
