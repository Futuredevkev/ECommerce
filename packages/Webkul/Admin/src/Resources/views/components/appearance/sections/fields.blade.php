{{-- Renders a section's options from its field schema, for every section type. --}}
<x-admin::appearance.sections.code-editor />
<x-admin::tinymce :register-only="true" />

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-section-fields-template"
    >
        <div class="grid min-w-0 gap-4">
            <label v-if="schema.length > 9" class="grid gap-1 text-sm text-gray-700 dark:text-gray-200">
                <input type="search" v-model="query" class="min-w-0 rounded-lg border border-gray-300 p-2 dark:border-gray-700 dark:bg-gray-950" aria-label="@lang('admin::storefront.search-options')" placeholder="@lang('admin::storefront.search-options')" />
            </label>
            <button v-if="hasAdvanced && !query" type="button" class="secondary-button justify-self-start" :aria-expanded="advanced" @click="advanced = !advanced">@lang('admin::storefront.advanced-options') @{{ advanced ? '−' : '+' }}</button>
            <template v-for="field in visibleFields" :key="field.key">
                <details
                    v-if="field.type === 'group'"
                    class="rounded border border-gray-200 p-3 text-gray-800 dark:border-gray-800 dark:text-white"
                    @toggle="$event.target.open && ! model[field.key] && (model[field.key] = {})"
                >
                    <summary class="cursor-pointer text-sm font-semibold" v-text="field.label"></summary>
                    <v-section-fields
                        v-if="model[field.key]"
                        class="mt-3"
                        :schema="field.fields"
                        :model="model[field.key]"
                        :section-id="sectionId"
                        :media-url="mediaUrl"
                        :media-base="mediaBase"
                        @change="bubble"
                    ></v-section-fields>
                </details>

                <!-- Repeating Rows -->
                <div v-else-if="field.type === 'repeater'">
                    <p class="mb-2 text-sm font-semibold text-gray-800 dark:text-white">
                        @{{ field.label }}
                    </p>

                    <draggable
                        class="grid gap-3"
                        ghost-class="draggable-ghost"
                        v-bind="{animation: 200}"
                        :list="rowsOf(field)"
                        :item-key="rowKey"
                        handle=".repeater-handle"
                        @end="bubble"
                    >
                        <template #item="{ element: row, index }">
                            <div class="rounded-sm border border-gray-200 p-3 dark:border-gray-800">
                                <div class="mb-2 flex items-center gap-2">
                                    <span class="repeater-handle icon-drag cursor-grab text-lg text-gray-400"></span>

                                    <span class="text-xs font-medium text-gray-500 dark:text-gray-300">
                                        #@{{ index + 1 }}
                                    </span>

                                    <button
                                        type="button"
                                        class="rounded border px-2 py-1 text-sm disabled:opacity-40 ltr:ml-auto rtl:mr-auto"
                                        :aria-label="rowActionLabel(@js(trans('admin::storefront.move-up')), index)"
                                        :disabled="index === 0"
                                        @click="moveRow(field, index, -1)"
                                    >↑</button>

                                    <button
                                        type="button"
                                        class="rounded border px-2 py-1 text-sm disabled:opacity-40"
                                        :aria-label="rowActionLabel(@js(trans('admin::storefront.move-down')), index)"
                                        :disabled="index === rowsOf(field).length - 1"
                                        @click="moveRow(field, index, 1)"
                                    >↓</button>

                                    <button
                                        type="button"
                                        class="icon-delete cursor-pointer text-xl text-gray-400 hover:text-red-600"
                                        :aria-label="rowActionLabel(@js(trans('admin::app.appearance.sections.edit.delete')), index)"
                                        @click="removeRow(field, index)"
                                    ></button>
                                </div>

                                <v-section-fields
                                    :schema="field.fields"
                                    :model="row"
                                    :section-id="sectionId"
                                    :media-url="mediaUrl"
                                    :media-base="mediaBase"
                                    @change="bubble"
                                ></v-section-fields>
                            </div>
                        </template>
                    </draggable>

                    <button
                        type="button"
                        class="secondary-button mt-2 disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="isFull(field)"
                        @click="addRow(field)"
                    >
                        @{{ field.add_label ?? field.label }}
                    </button>
                </div>

                <!-- Key And Value Filters -->
                <div v-else-if="field.type === 'filters'">
                    <p class="mb-2 text-sm font-semibold text-gray-800 dark:text-white">
                        @{{ field.label }}
                    </p>

                    <div class="grid gap-2">
                        <div
                            class="grid gap-1"
                            v-for="(pair, index) in filterPairs"
                            :key="index"
                        >
                            <div class="flex items-center gap-2">
                                <v-select
                                    class="min-w-0 flex-1"
                                    :name="'filter-key-' + index"
                                    :options="keyOptionsFor(field, index).map(option => ({ id: option.value, label: option.label }))"
                                    :value="pair.key"
                                    @update:model-value="key => changeKey(field, pair, key)"
                                ></v-select>

                                <!-- Several categories, stored as the comma separated list the api reads. -->
                                <v-multiselect
                                    class="min-w-0 flex-1"
                                    :name="'filter-' + pair.key"
                                    :options="pickerOptionsFor(field, pair)"
                                    :value="listValue(pair)"
                                    :placeholder="labelFor(field, pair.key)"
                                    v-if="isMultiple(field, pair.key)"
                                    @update:model-value="ids => { pair.value = ids.join(','); syncFilters(field); }"
                                ></v-multiselect>

                                <!-- A fixed set of values is picked, anything else is free text. -->
                                <v-select
                                    class="min-w-0 flex-1"
                                    :name="'filter-' + pair.key"
                                    :options="pickerOptionsFor(field, pair)"
                                    :value="pair.value"
                                    :placeholder="labelFor(field, pair.key)"
                                    v-else-if="optionsFor(field, pair.key).length"
                                    @update:model-value="value => { pair.value = value; syncFilters(field); }"
                                ></v-select>

                                <input
                                    type="text"
                                    class="min-w-0 flex-1 rounded-md border px-3 py-2.5 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-gray-400 dark:focus:border-gray-400"
                                    v-model="pair.value"
                                    v-else
                                    @input="syncFilters(field)"
                                />

                                <button
                                    type="button"
                                    class="icon-delete shrink-0 cursor-pointer text-xl text-gray-400 hover:text-red-600"
                                    @click="removeFilter(field, index)"
                                ></button>
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="secondary-button mt-2 disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="allFiltersUsed(field)"
                        :title="allFiltersUsed(field)
                            ? '@lang('admin::app.appearance.sections.index.all-filters-used')'
                            : ''"
                        @click="addFilter(field)"
                    >
                        @{{ field.add_label ?? field.label }}
                    </button>
                </div>

                <!-- Image -->
                <div v-else-if="field.type === 'image'">
                    <p class="mb-1.5 text-xs font-medium text-gray-800 dark:text-white">
                        @{{ field.label }}
                    </p>

                    <div class="flex items-center gap-3">
                        <img
                            class="h-16 w-24 rounded-sm border border-gray-200 object-cover dark:border-gray-800"
                            :src="imageSrc(field)"
                            v-if="model[field.key]"
                        />

                        <label class="secondary-button cursor-pointer">
                            @lang('admin::app.appearance.sections.edit.image')

                            <input
                                type="file"
                                class="hidden"
                                accept="image/*"
                                :aria-label="field.label"
                                @change="upload(field, $event)"
                            />
                        </label>

                        <button
                            type="button"
                            class="secondary-button"
                            v-if="model[field.key]"
                            @click="model[field.key] = ''; bubble()"
                        >
                            @lang('admin::app.appearance.sections.edit.delete')
                        </button>
                    </div>
                </div>

                <div v-else-if="field.type === 'font-file'">
                    <label class="secondary-button inline-flex cursor-pointer">
                        @{{ field.label }} (WOFF, WOFF2)

                        <input
                            type="file"
                            class="hidden"
                            accept=".woff,.woff2"
                            @change="upload(field, $event)"
                        />
                    </label>

                    <button
                        v-if="model[field.key]"
                        type="button"
                        class="secondary-button"
                        @click="model[field.key] = ''; bubble()"
                    >
                        @lang('admin::storefront.default')
                    </button>
                </div>

                <fieldset v-else-if="field.type === 'order'">
                    <legend class="mb-2 text-sm font-semibold" v-text="field.label"></legend>

                    <draggable
                        tag="ol"
                        class="grid gap-1"
                        ghost-class="draggable-ghost"
                        :list="model[field.key]"
                        :item-key="block => block"
                        handle=".order-handle"
                        @end="bubble"
                    >
                        <template #item="{ element: block, index }">
                            <li class="flex items-center gap-2 rounded border p-2 dark:border-gray-800">
                                <span class="order-handle icon-drag cursor-grab text-lg" aria-hidden="true"></span>
                                <span class="flex-1 text-sm" v-text="field.options[block]"></span>

                                <button
                                    type="button"
                                    class="min-h-8 min-w-8 rounded aria-disabled:opacity-40"
                                    :aria-label="@js(trans('admin::storefront.move-up')) + ' ' + field.options[block]"
                                    :aria-disabled="index === 0"
                                    @click="moveBlock(field, index, -1)"
                                >↑</button>

                                <button
                                    type="button"
                                    class="min-h-8 min-w-8 rounded aria-disabled:opacity-40"
                                    :aria-label="@js(trans('admin::storefront.move-down')) + ' ' + field.options[block]"
                                    :aria-disabled="index === model[field.key].length - 1"
                                    @click="moveBlock(field, index, 1)"
                                >↓</button>
                            </li>
                        </template>
                    </draggable>
                </fieldset>

                <label v-else-if="field.type === 'select'" class="grid gap-1.5 text-xs font-medium text-gray-800 dark:text-white">
                    @{{ field.label }}

                    <select
                        class="w-full rounded-md border border-gray-200 px-3 py-2.5 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                        :value="model[field.key] ?? Object.keys(field.options ?? {})[0] ?? ''"
                        @change="model[field.key] = $event.target.value; bubble()"
                    >
                        <option
                            v-for="(label, value) in field.options"
                            :key="value"
                            :value="value"
                            v-text="label"
                        ></option>
                    </select>
                </label>

                <fieldset v-else-if="field.type === 'color'" class="grid gap-2 text-gray-800 dark:text-white">
                    <legend class="mb-1 text-xs font-medium" v-text="field.label"></legend>
                    <div class="flex flex-wrap items-center gap-2">
                        <input
                            type="color"
                            class="h-9 w-16 rounded border border-gray-200 p-1 dark:border-gray-800"
                            :aria-label="field.label"
                            :value="model[field.key] || field.fallback"
                            @input="model[field.key] = $event.target.value; bubble()"
                        />
                        <input
                            type="text"
                            class="w-28 rounded border border-gray-200 px-2 py-1 font-mono text-gray-800 dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                            maxlength="7"
                            :aria-label="field.label + ' (HEX)'"
                            :placeholder="field.fallback"
                            :value="model[field.key]"
                            @change="setHex(field, $event)"
                        />
                        <button
                            type="button"
                            class="secondary-button"
                            :disabled="! model[field.key]"
                            @click="model[field.key] = ''; bubble()"
                        >
                            @lang('admin::storefront.default')
                        </button>
                    </div>
                </fieldset>

                <!-- Source Code -->
                <div v-else-if="field.type === 'code'">
                    <p class="mb-1.5 text-xs font-medium text-gray-800 dark:text-white">
                        @{{ field.label }}
                    </p>

                    <v-code-editor
                        v-if="! visualFields[field.key]"
                        :language="field.language"
                        :model-value="model[field.key]"
                        :section-id="sectionId"
                        :media-url="mediaUrl"
                        :media-base="mediaBase"
                        @update:model-value="value => { model[field.key] = value; bubble(); }"
                    ></v-code-editor>

                    <div v-else class="min-w-0">
                        <textarea
                            :id="'appearance-rich-text-' + sectionId + '-' + field.key"
                            :aria-label="field.label"
                            :value="model[field.key] ?? ''"
                            @input="setVisualText(field, $event.target.value)"
                        ></textarea>

                        <v-tinymce
                            :selector="'textarea#appearance-rich-text-' + sectionId + '-' + field.key"
                            :field="{ onInput: value => setVisualText(field, value) }"
                            :appearance="true"
                        ></v-tinymce>
                    </div>

                    <button
                        v-if="field.visual && hasVisualEditor"
                        type="button"
                        class="secondary-button mt-2"
                        :aria-expanded="visualFields[field.key] || false"
                        @click="visualFields[field.key] = ! visualFields[field.key]"
                    >
                        <span v-if="visualFields[field.key]" v-text="field.label"></span>
                        <span v-else>@lang('admin::storefront.visual-editor')</span>
                    </button>
                </div>

                <!-- Whole Number -->
                <label v-else-if="field.type === 'number'" class="grid gap-1.5">
                    <span class="text-xs font-medium text-gray-800 dark:text-white">
                        @{{ field.label }}
                    </span>

                    <input
                        type="number"
                        :min="field.min ?? 0"
                        :max="field.max"
                        :placeholder="field.fallback"
                        class="w-full rounded-md border px-3 py-2.5 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-gray-400 dark:focus:border-gray-400"
                        :value="model[field.key]"
                        @input="! field.optionalOverride && setNumber(field, $event)"
                        @change="field.optionalOverride && setNumber(field, $event)"
                    />
                </label>

                <!-- Long Text -->
                <div v-else-if="field.type === 'textarea'">
                    <p class="mb-1.5 text-xs font-medium text-gray-800 dark:text-white">
                        @{{ field.label }}
                    </p>

                    <textarea
                        class="w-full rounded-md border px-3 py-2.5 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-gray-400 dark:focus:border-gray-400"
                        rows="3"
                        v-model="model[field.key]"
                        @input="bubble"
                    ></textarea>
                </div>

                <!-- Single Line -->
                <label v-else class="grid gap-1.5 text-xs font-medium text-gray-800 dark:text-white">
                    @{{ field.label }}

                    <input
                        type="text"
                        class="w-full rounded-md border px-3 py-2.5 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-gray-400 dark:focus:border-gray-400"
                        :maxlength="field.max"
                        :placeholder="field.placeholder"
                        v-model="model[field.key]"
                        @input="bubble"
                    />
                </label>
            </template>
        </div>
    </script>

    <script type="module">
        app.component('v-section-fields', {
            template: '#v-section-fields-template',

            props: ['schema', 'model', 'sectionId', 'mediaUrl', 'mediaBase'],

            emits: ['change'],

            data() {
                return {
                    hasVisualEditor: Boolean(window.tinymce),

                    query: '',
                    advanced: false,
                    visualFields: {},

                    filterPairs: [],

                    storedFilters: {},

                    rowKeySeed: 0,
                };
            },

            mounted() {
                this.hydrateFilters();

                if (! this.hasVisualEditor && this.schema.some(field => field.visual)) {
                    document.getElementById('admin-tinymce-script')?.addEventListener('load', this.enableVisualEditor);
                }
            },

            beforeUnmount() {
                document.getElementById('admin-tinymce-script')?.removeEventListener('load', this.enableVisualEditor);
            },

            computed: {
                hasAdvanced() {
                    return this.schema.some(field => this.isAdvanced(field));
                },
                visibleFields() {
                    const query = this.query.trim().toLocaleLowerCase();
                    return this.schema.filter(field => query
                        ? String(field.label).toLocaleLowerCase().includes(query)
                        : this.advanced || !this.isAdvanced(field));
                },
            },

            methods: {
                isAdvanced(field) {
                    return field.key?.startsWith('mobile_') || ['inset', 'anchor', 'page_path', 'body_font_file', 'heading_font_file', 'section_weight', 'section_spacing', 'focus_x', 'focus_y'].includes(field.key);
                },

                enableVisualEditor() {
                    this.hasVisualEditor = Boolean(window.tinymce);
                },

                setVisualText(field, value) {
                    this.model[field.key] = value;
                    this.bubble();
                },

                setNumber(field, event) {
                    const input = event.target;

                    if (field.optionalOverride && ! input.reportValidity()) {
                        return;
                    }

                    this.model[field.key] = input.value === '' ? '' : input.valueAsNumber;
                    this.bubble();
                },

                setHex(field, event) {
                    const input = event.target;
                    const value = input.value.trim().replace(/^#?([a-f\d]{6})$/i, '#$1').toLowerCase();

                    if (value === '' || /^#[a-f\d]{6}$/.test(value)) {
                        this.model[field.key] = value;
                        this.bubble();
                    } else {
                        input.value = this.model[field.key] || '';
                    }
                },

                moveBlock(field, index, direction) {
                    const blocks = this.model[field.key];
                    const target = index + direction;

                    if (target < 0 || target >= blocks.length) {
                        return;
                    }

                    blocks.splice(target, 0, ...blocks.splice(index, 1));
                    this.bubble();
                },

                /**
                 * Rows held by a repeater, creating the list on first use.
                 */
                rowsOf(field) {
                    if (! Array.isArray(this.model[field.key])) {
                        this.model[field.key] = [];
                    }

                    return this.model[field.key];
                },

                /**
                 * A stable identity for a repeater row, so dragging reorders the rows
                 * rather than what the inputs are bound to. Non enumerable, so it stays out
                 * of the JSON posted as the draft.
                 */
                rowKey(row) {
                    if (! row.__key) {
                        Object.defineProperty(row, '__key', {
                            value: `row-${++this.rowKeySeed}`,
                            enumerable: false,
                            configurable: true,
                        });
                    }

                    return row.__key;
                },

                /**
                 * Filters still free, plus the one this row already holds.
                 *
                 * The stored value is a map keyed by filter, so two rows on the same
                 * filter would collapse into one and quietly lose an entry.
                 */
                keyOptionsFor(field, index) {
                    const taken = this.filterPairs
                        .filter((pair, position) => position !== index)
                        .map(pair => pair.key);

                    return (field.keys ?? []).filter(option => ! taken.includes(option.value));
                },

                /**
                 * Whether every filter this section supports is already in the list.
                 */
                allFiltersUsed(field) {
                    return this.filterPairs.length >= (field.keys ?? []).length;
                },

                /**
                 * The values a given filter accepts, empty when it takes free text.
                 */
                optionsFor(field, key) {
                    return (field.keys ?? []).find(option => option.value === key)?.options ?? [];
                },

                /**
                 * The choices a value select shows, including the value the section was saved with so
                 * one the list does not offer stays selectable after another value is picked.
                 */
                valueOptionsFor(field, pair) {
                    const options = this.optionsFor(field, pair.key);

                    const stored = this.storedFilters[pair.key] ?? '';

                    if (
                        ! options.length
                        || stored === ''
                        || options.some(option => option.value === stored)
                    ) {
                        return options;
                    }

                    return [{ value: stored, label: stored }, ...options];
                },

                /**
                 * Whether a filter holds several values at once.
                 */
                isMultiple(field, key) {
                    return (field.keys ?? []).find(option => option.value === key)?.multiple === true;
                },

                /**
                 * The stored comma separated value as the list the picker expects.
                 */
                listValue(pair) {
                    return String(pair.value ?? '')
                        .split(',')
                        .map(id => id.trim())
                        .filter(Boolean);
                },

                /**
                 * Point a filter at a different key, starting it on a value that key accepts.
                 */
                changeKey(field, pair, key) {
                    pair.key = key;

                    pair.value = this.optionsFor(field, key)[0]?.value ?? '';

                    this.syncFilters(field);
                },

                /**
                 * The same choices keyed the way the shared picker reads them.
                 */
                pickerOptionsFor(field, pair) {
                    return this.valueOptionsFor(field, pair).map(option => ({
                        id: option.value,
                        label: option.label,
                    }));
                },

                /**
                 * A filter's own label, used where the control needs a placeholder.
                 */
                labelFor(field, key) {
                    return (field.keys ?? []).find(option => option.value === key)?.label ?? '';
                },

                /**
                 * Whether a repeater already holds the most rows its field allows.
                 */
                isFull(field) {
                    return !! field.max && this.rowsOf(field).length >= field.max;
                },

                /**
                 * Append an empty row to a repeater, up to the most its field allows.
                 */
                addRow(field) {
                    if (this.isFull(field)) {
                        return;
                    }

                    const row = {};

                    field.fields.forEach(child => row[child.key] = '');

                    this.rowsOf(field).push(row);

                    this.bubble();
                },

                /**
                 * Identify a row action by its current position.
                 */
                rowActionLabel(label, index) {
                    return `${label} ${index + 1}`;
                },

                /**
                 * Move a row by one position for keyboard and pointer users.
                 */
                moveRow(field, index, offset) {
                    const rows = this.rowsOf(field);
                    const [row] = rows.splice(index, 1);

                    rows.splice(index + offset, 0, row);
                    this.bubble();
                },

                /**
                 * Drop one row from a repeater.
                 */
                removeRow(field, index) {
                    this.rowsOf(field).splice(index, 1);

                    this.bubble();
                },

                /**
                 * Turn the stored filter map into editable pairs, reading values back as
                 * strings so they match the option values they are compared against.
                 */
                hydrateFilters() {
                    const field = (this.schema ?? []).find(item => item.type === 'filters');

                    if (! field) {
                        return;
                    }

                    const stored = this.model[field.key] ?? {};

                    this.filterPairs = Object.keys(stored).map(key => ({
                        key,
                        value: stored[key] === null || stored[key] === undefined ? '' : String(stored[key]),
                    }));

                    this.storedFilters = Object.fromEntries(this.filterPairs.map(pair => [pair.key, pair.value]));

                    this.filterPairs.forEach(pair => {
                        const options = this.optionsFor(field, pair.key);

                        if (
                            ! options.length
                            || options.some(option => option.value === pair.value)
                        ) {
                            return;
                        }

                        if (pair.value === '') {
                            pair.value = options[0].value;
                        }
                    });

                    this.model[field.key] = this.filtersMap();
                },

                /**
                 * Write the editable pairs back as the map the storefront reads.
                 */
                syncFilters(field) {
                    this.model[field.key] = this.filtersMap();

                    this.bubble();
                },

                /**
                 * The editable pairs as the map the storefront reads.
                 */
                filtersMap() {
                    const map = {};

                    this.filterPairs.forEach(pair => {
                        if (pair.key) {
                            map[pair.key] = pair.value;
                        }
                    });

                    return map;
                },

                /**
                 * Start a new filter on the first key that is not in use yet.
                 */
                addFilter(field) {
                    const used = this.filterPairs.map(pair => pair.key);

                    const next = (field.keys ?? []).find(option => ! used.includes(option.value));

                    if (! next) {
                        return;
                    }

                    this.filterPairs.push({
                        key: next.value,
                        value: next.options?.[0]?.value ?? '',
                    });

                    this.syncFilters(field);
                },

                /**
                 * Drop one filter.
                 */
                removeFilter(field, index) {
                    this.filterPairs.splice(index, 1);

                    this.syncFilters(field);
                },

                /**
                 * Browser reachable url for a stored image path.
                 */
                imageSrc(field) {
                    const path = this.model[field.key];

                    if (! path) {
                        return null;
                    }

                    if (/^(https?:)?\/\//.test(path)) {
                        return path;
                    }

                    return this.mediaBase + path.replace(/^\/+/, '');
                },

                /**
                 * Upload a replacement image and record the path it was stored at.
                 */
                upload(field, event) {
                    const file = event.target.files?.[0];

                    if (! file) {
                        return;
                    }

                    const payload = new FormData();

                    payload.append('file', file);

                    if (field.type === 'font-file') {
                        payload.append('kind', 'font');
                    }

                    this.$axios.post(this.mediaUrl.replace('__ID__', this.sectionId), payload)
                        .then(response => {
                            this.model[field.key] = response.data.path;

                            this.bubble();
                        })
                        .catch(error => this.$emitter.emit('add-flash', {
                            type: 'error',
                            message: error.response?.data?.message ?? error.message,
                        }));
                },

                /**
                 * Tell the editor something changed, so it can save a draft.
                 */
                bubble() {
                    this.$emit('change');
                },
            },
        });
    </script>
@endPushOnce
