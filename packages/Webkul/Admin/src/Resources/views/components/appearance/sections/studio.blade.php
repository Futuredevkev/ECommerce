<div v-if="studioOpen" class="studio min-h-0 flex-1 overflow-y-auto p-3 text-sm">
    <div class="flex flex-wrap gap-2">
        <button type="button" :disabled="!past.length" @click="travel(past, future)">↶ @{{ labels.undo }}</button>
        <button type="button" :disabled="!future.length" @click="travel(future, past)">↷ @{{ labels.redo }}</button>
        <button type="button" @click="replaceLayers([])">@lang('admin::storefront.empty-design')</button>
    </div>
    <label class="mt-2 flex items-center gap-2">
        @lang('admin::storefront.preview') (px)
        <input type="number" min="320" max="2560" :value="frameWidth" style="width:6rem"
            @change="studioWidth = Math.min(2560, Math.max(320, Number($event.target.value)))">
    </label>
    <details open>
        <summary>@{{ labels.elements }}</summary>
        <div class="flex flex-wrap gap-1">
            <button type="button" v-for="kind in kinds" :key="kind" :data-add="kind" @click="addLayer(kind)">+ @{{ label(kind) }}</button>
        </div>
        <select :aria-label="labels.elements" value="" @change="addLayer($event.target.value); $event.target.value = ''">
            <option value="" disabled>@lang('admin::storefront.page-layout')</option>
            <option v-for="(_,kind) in targets" :value="kind" v-text="label(kind)"></option>
        </select>
    </details>
    <details open>
        <summary>@{{ labels.layers }} · @{{ layers.length }}/120</summary>
        <div style="max-height:11rem;overflow:auto">
            <button type="button" v-for="row in layers" :key="row.id" class="block w-full truncate text-start"
                :aria-pressed="row.id === selected" @click="pick(row.id)">
                @{{ row.locked ? '🔒' : '' }} @{{ row.parent ? '↳' : '' }} @{{ label(row.type) }} · @{{ row.text || row.path }}
            </button>
        </div>
    </details>
    <template v-if="layer">
        <div class="flex flex-wrap gap-1">
            <button type="button" @click="patch({locked: !layer.locked})" :aria-pressed="layer.locked">@{{ labels.lock }}</button>
            <button type="button" :disabled="layer.locked || !!targets[layer.type]" @click="cloneLayer">@lang('admin::app.appearance.sections.index.duplicate-btn')</button>
            <button type="button" :disabled="layer.locked" @click="removeLayer">@{{ labels.remove }}</button>
        </div>
        <fieldset :disabled="layer.locked" class="grid gap-2">
            <div v-if="!targets[layer.type]" class="flex gap-1">
                <button type="button" @click="nudgeOrder(-1)">↑ @lang('admin::storefront.move-up')</button>
                <button type="button" @click="nudgeOrder(1)">↓ @lang('admin::storefront.move-down')</button>
            </div>
            <label>@lang('admin::storefront.page-path')
                <select :value="layer.path" :disabled="!!layer.parent" @change="patch({path:$event.target.value})">
                    <option value="*">@{{ labels.global }}</option>
                    <option v-for="path in new Set([currentPath,layer.path].filter(p => p !== '*'))" :value="path" v-text="path"></option>
                </select>
            </label>
            <template v-if="!targets[layer.type]">
                <label>@{{ label('box') }}
                    <select :value="layer.parent" @change="patch({parent:$event.target.value})">
                        <option value="">—</option>
                        <option v-for="box in parents" :value="box.id" v-text="box.text || box.id"></option>
                    </select>
                </label>
                <label v-if="!layer.parent"><input type="checkbox" :checked="layer.after" @change="patch({after:$event.target.checked})"> @{{ labels.after }}</label>
                <label>@{{ label('text') }}
                    <textarea maxlength="2000" :value="layer.text" @change="patch({text:$event.target.value})"></textarea>
                </label>
                <label v-if="['image','video'].includes(layer.type)">@{{ label(layer.type) }}
                    <input type="file" :accept="layer.type === 'image' ? 'image/jpeg,image/png,image/webp' : 'video/mp4,video/webm'" @change="uploadLayer($event.target)">
                    <span class="block truncate" v-text="layer.url"></span>
                </label>
                <label v-if="layer.type === 'button'">URL
                    <input type="text" placeholder="/…" :value="layer.url" @change="setUrl($event.target)">
                </label>
            </template>
            <div class="flex flex-wrap gap-1">
                <button type="button" v-for="scope in ['base','desktop','mobile']" :aria-pressed="scope === breakpoint"
                    @click="breakpoint = scope; studioWidth = null; if (scope !== 'base') device = scope" v-text="label(scope)"></button>
            </div>
            <div class="flex flex-wrap gap-1">
                <button type="button" @click="clipboard = {...layer[breakpoint]}">@{{ labels.copy }}</button>
                <button type="button" :disabled="!clipboard" @click="pasteStyle">@{{ labels.paste }}</button>
                <button type="button" @click="patch({[breakpoint]:{}})">↺ @{{ labels.reset }}</button>
            </div>
            <label v-for="(rule,key) in properties[layer.type]" :key="key" class="grid grid-cols-2 items-center gap-2">
                <span>@{{ label(key) }} @{{ ['x','width','opacity'].includes(key) ? '%' : '' }}</span>
                <select v-if="Array.isArray(rule) && typeof rule[0] === 'string'" :value="layer[breakpoint][key] ?? ''" @change="property(key,$event.target.value)">
                    <option value="">—</option>
                    <option v-for="value in rule" :value="value" v-text="value"></option>
                </select>
                <div class="flex min-w-0 gap-1" v-else>
                    <input :type="rule === 'color' ? 'color' : 'number'" :min="rule[0]" :max="rule[1]"
                        :placeholder="String(layer.base[key] ?? '—')" :value="layer[breakpoint][key] ?? (rule === 'color' ? layer.base[key] || '#000000' : '')"
                        :data-prop="key" @change="property(key,$event.target.value)">
                    <button type="button" :aria-label="labels.reset + ' ' + key" @click="property(key,'')">↺</button>
                </div>
            </label>
        </fieldset>
    </template>
    <details>
        <summary>@lang('admin::storefront.templates') · @{{ versions.length }}/12</summary>
        <button type="button" @click="saveVersion(false)">@{{ labels.save }}</button>
        <button type="button" v-if="layer" @click="saveVersion(true)">@{{ labels.save }} · @{{ label(layer.type) }}</button>
        <button type="button" @click="exportStudio">↓ JSON</button>
        <input type="file" accept=".json" aria-label="JSON" @change="importStudio($event.target)">
        <div class="flex gap-1" v-for="version in versions">
            <button type="button" class="min-w-0 flex-1 truncate" @click="replaceLayers(version.layers)" v-text="version.name"></button>
            <button type="button" :aria-label="labels.elements + ' + ' + version.name" @click="insertVersion(version)">+</button>
        </div>
    </details>
    <p role="alert" v-text="studioError"></p>
</div>
