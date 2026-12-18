@pushOnce('scripts')
    <script type="text/x-template" id="menu-picker">
        <div class="grid min-w-0 gap-2 text-sm">
            <label class="grid gap-1">
                @{{ label }}
                <input type="search" maxlength="120" v-model="term" @focus="search(1)" @input="queue" @keydown.esc="close" @keydown.enter.prevent="search(1)" class="min-w-0 rounded border border-gray-300 p-2 dark:border-gray-600 dark:bg-gray-950" placeholder="@lang('food::app.search')" />
            </label>
            <input v-if="kind === 'dishes'" type="hidden" :name="name" :value="JSON.stringify(edits)" />
            <div v-if="selected.length" class="flex flex-wrap gap-2">
                <template v-for="item in selected" :key="item.id">
                    <input type="hidden" :name="name" :value="item.id" />
                    <button type="button" class="secondary-button" @click="selected = selected.filter(entry => entry !== item)">@{{ item.label }} ×</button>
                </template>
            </div>
            <div v-if="open" class="grid max-h-60 gap-1 overflow-auto rounded border p-2 dark:border-gray-700">
                <template v-if="kind === 'dishes'">
                    <label v-for="item in results" :key="item.id" class="flex cursor-pointer items-center gap-3 p-2">
                        <input type="checkbox" :checked="edits[item.id] ?? Boolean(item.assigned)" @change="toggleDish(item, $event.target.checked)" />
                        @{{ item.label }}
                    </label>
                </template>
                <button v-else type="button" v-for="item in results" :key="item.id" class="rounded p-2 text-start hover:bg-gray-100 dark:hover:bg-gray-800" :disabled="selected.some(entry => entry.id == item.id)" @click="choose(item)">@{{ item.label }}</button>
                <span role="status" v-if="!results.length">@{{ failed ? '⚠' : '0' }} · @{{ label }}</span>
                <div class="flex gap-2">
                    <button type="button" class="secondary-button" @click="close">× @{{ label }}</button>
                    <button type="button" class="secondary-button" v-if="page > 1" @click="search(page - 1)">← @{{ page - 1 }}</button>
                    <button type="button" class="secondary-button" v-if="results.length === 20" @click="search(page + 1)">@{{ page + 1 }} →</button>
                </div>
            </div>
        </div>
    </script>
    <script type="module">
        app.component('v-menu-picker', {
            template: '#menu-picker',
            props: { kind: String, label: String, name: String, initial: Array, multiple: Boolean, except: String, assignment: String, changes: String },
            data() {
                return { edits: {}, term: '', page: 1, open: false, failed: false, results: [], selected: this.initial.filter(Boolean).map(id => ({ id, label: id })), revision: 0 };
            },
            async mounted() {
                if (this.kind === 'dishes') {
                    try {
                        this.edits = JSON.parse(this.changes) ?? {};
                    } catch {
                        this.edits = {};
                    }
                    return this.search(1);
                }

                const ids = this.selected.map(item => item.id);
                for (let i = 0; i < ids.length; i += 100) {
                    try {
                        const { data } = await this.load({ ids: ids.slice(i, i + 100) });
                        const labels = new Map(data.map(item => [String(item.id), item.label]));
                        this.selected.forEach(item => item.label = labels.get(String(item.id)) ?? item.label);
                    } catch {
                        this.failed = true;
                    }
                }
            },
            beforeUnmount() {
                this.close();
            },
            methods: {
                toggleDish(item, checked) {
                    if (checked === Boolean(item.assigned)) delete this.edits[item.id];
                    else this.edits[item.id] = checked;
                },
                load(params) {
                    return this.$axios.get(@js(route('admin.catalog.food_modifiers.search')), { params: { ...params, kind: this.kind, except: this.except, assignment: this.assignment } });
                },
                close() {
                    clearTimeout(this.timer);
                    this.revision++;
                    this.open = false;
                },
                choose(item) {
                    this.selected = this.multiple ? [...this.selected, item] : [item];
                    this.term = '';
                    this.close();
                },
                queue() {
                    this.close();
                    this.timer = setTimeout(() => this.search(1), 250);
                },
                async search(page) {
                    const revision = ++this.revision;
                    try {
                        const { data } = await this.load({ term: this.term, page });
                        if (revision === this.revision) {
                            Object.assign(this, { results: data, open: true, failed: false, page });
                        }
                    } catch {
                        if (revision === this.revision) {
                            Object.assign(this, { results: [], open: true, failed: true });
                        }
                    }
                },
            },
        });
    </script>
@endPushOnce
