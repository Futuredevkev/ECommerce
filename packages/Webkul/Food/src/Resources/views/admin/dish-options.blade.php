<section class="box-shadow grid min-w-0 gap-4 rounded-lg bg-white p-4 text-gray-800 dark:bg-gray-900 dark:text-white">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold">@lang('food::app.modifiers')</h2>
        <a class="text-sm text-blue-700 underline dark:text-blue-300" target="_blank" rel="noopener" href="{{ route('admin.catalog.food_modifiers.index') }}">@lang('food::app.shared') ↗</a>
    </div>

    @foreach ($errors->get('dish_options*') as $messages)
        <p role="alert" class="text-sm text-red-600">{{ implode(' ', $messages) }}</p>
    @endforeach

    <input type="hidden" name="dish_options[editing]" value="1" />

    @include('food::admin.picker')
    <v-menu-picker kind="groups" name="dish_options[groups][]" label="@lang('food::app.shared')" :initial="@js($selected)" multiple></v-menu-picker>

    <v-dish-options></v-dish-options>
</section>

@pushOnce('scripts')
    <script type="text/x-template" id="v-dish-options-template">
        <div class="grid gap-3">
            <fieldset v-for="(group, i) in groups" :key="group.key" class="grid min-w-0 gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                <legend class="px-1 text-sm font-semibold">@{{ labels[group.kind] }}</legend>
                <input type="hidden" :name="prefix(i) + '[kind]'" :value="group.kind" />
                <div class="flex items-center gap-2">
                    <input required maxlength="120" aria-label="@lang('admin::app.appearance.sections.create.name')" class="min-w-0 flex-1 rounded-md border border-gray-300 p-2 dark:border-gray-700 dark:bg-gray-950" :name="prefix(i) + '[name]'" v-model="group.name" />
                    <button type="button" class="secondary-button" @click="groups.splice(i, 1)" :aria-label="remove + ' ' + group.name">×</button>
                </div>

                <div v-for="(choice, j) in group.choices" :key="choice.key" class="grid min-w-0 grid-cols-2 items-end gap-2 ">
                    <label class="grid min-w-0 gap-1 text-xs col-span-2">
                        @{{ group.kind === 'removable' ? ingredient : extra }}
                        <input required maxlength="120" class="min-w-0 rounded-md border border-gray-300 p-2 text-sm dark:border-gray-700 dark:bg-gray-950" :name="prefix(i,j) + '[label]'" v-model="choice.label" />
                    </label>
                    <template v-if="group.kind !== 'removable'">
                        <label class="grid min-w-0 gap-1 text-xs">
                            @lang('food::app.extra-price')
                            <input type="number" min="0" max="99999999" step="0.0001" class="min-w-0 rounded-md border border-gray-300 p-2 text-sm dark:border-gray-700 dark:bg-gray-950" :name="prefix(i,j) + '[price]'" v-model="choice.price" />
                        </label>
                        <v-menu-picker kind="ingredients" label="@lang('food::app.ingredient')" :name="prefix(i,j) + '[ingredient_id]'" :initial="[choice.ingredient_id]"></v-menu-picker>
                    </template>
                    <button type="button" class="secondary-button justify-self-end" v-if="group.choices.length > 1" @click="group.choices.splice(j, 1)" :aria-label="remove + ' ' + (choice.label || j + 1)">×</button>
                </div>
                <button type="button" class="secondary-button justify-self-start" :disabled="group.choices.length >= 30" @click="group.choices.push(choice())">+ @{{ group.kind === 'removable' ? ingredient : extra }}</button>
            </fieldset>
            <div class="flex flex-wrap gap-2">
                <button v-for="(title, kind) in labels" type="button" class="secondary-button" :disabled="groups.length >= 20" @click="add(kind)">+ @{{ title }}</button>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-dish-options', {
            template: '#v-dish-options-template',
            data() {
                return {
                    labels: @js(['single' => trans('food::app.sizes'), 'multiple' => trans('food::app.extras'), 'removable' => trans('food::app.removable')]),
                    ingredient: @js(trans('food::app.ingredient')),
                    extra: @js(trans('food::app.extra')),
                    remove: @js(trans('admin::app.acl.delete')),
                    groups: @js(array_values(old('dish_options.new', []))),
                    next: 0,
                };
            },
            created() {
                for (const group of this.groups) {
                    group.key = this.next++;
                    for (const item of group.choices) item.key = this.next++;
                }
            },
            methods: {
                prefix(i, j) {
                    return 'dish_options[new][' + i + ']' + (j === undefined ? '' : '[choices][' + j + ']');
                },
                choice() {
                    return { key: this.next++, label: '', price: 0, ingredient_id: '' };
                },
                add(kind) {
                    this.groups.push({ key: this.next++, kind, name: this.labels[kind], choices: [this.choice()] });
                    this.$nextTick(() => this.$el.querySelector('fieldset:last-of-type input[required]')?.focus());
                },
            },
        });
    </script>
@endPushOnce
