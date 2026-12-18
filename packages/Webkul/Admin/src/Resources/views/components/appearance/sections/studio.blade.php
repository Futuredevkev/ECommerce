<div v-if="studioOpen" ref="studioPanel" class="studio min-h-0 flex-1 overflow-y-auto p-3 text-sm">
    <label class="mb-2 flex items-center gap-2">
        <input type="checkbox" data-studio-status :checked="active.status" :disabled="active.pending_removal || isBusy" @change="toggleStatus(active)">
        @lang('admin::storefront.page-layout')
        <span v-if="active.status">@lang('admin::app.appearance.sections.edit.active')</span>
        <strong v-else>@lang('admin::app.appearance.sections.edit.inactive')</strong>
    </label>
    <fieldset :disabled="!active.status || active.pending_removal">
        <div class="flex flex-wrap gap-2">
            <button type="button" :disabled="!past.length" @click="travel(past, future)">↶ @{{ labels.undo }}</button>
            <button type="button" :disabled="!future.length" @click="travel(future, past)">↷ @{{ labels.redo }}</button>
            <button v-if="!layer && layers.some(row => row.path === currentPath)" type="button" @click="replaceLayers(layers.filter(row => row.path !== currentPath))">
                @lang('admin::storefront.empty-design') · @{{ pageLabel(currentPath) }}
            </button>
        </div>
        <p v-if="!layer && active.status" class="mt-2 rounded bg-blue-50 p-2 text-blue-800" v-text="labels['pick-hint']"></p>
        <template v-if="layer">
            <div class="my-2 flex items-center justify-between gap-2">
                <strong>@{{ labels.properties }} · @{{ label(layer.type) }}</strong>
                <button type="button" :aria-label="labels.layers" @click="pick(null)">×</button>
            </div>
            <p v-if="layer.address" class="break-all text-xs" :title="layer.address" v-text="elementLabel(layer)"></p>
            <details :open="layer.locked">
                <summary>@{{ labels.actions }} @{{ layer.locked ? '🔒' : '' }}</summary>
                <div v-if="layer.address" class="grid gap-1">
                    <button v-if="layer.address.includes('/')" type="button" @click="selectElement(layer.address.split('/').slice(0,-1).join('/'),true)">↑ @{{ label('box') }}</button>
                    <button type="button" v-if="sectionId && items.some(item => item.id === sectionId)" @click="select(items.find(item => item.id === sectionId))">
                        @{{ labels.simple }} · @{{ items.find(item => item.id === sectionId)?.name }}
                    </button>
                    <div class="flex flex-wrap gap-1">
                        <span v-if="matchingTargets.length" class="self-center text-xs">@{{ labels.matching }}</span>
                        <button type="button" v-for="target in matchingTargets" @click="addLayer(target)" v-text="label(target)"></button>
                    </div>
                </div>
                <div class="flex flex-wrap gap-1">
                    <button type="button" @click="patch({locked: !layer.locked})" :aria-pressed="layer.locked">@{{ labels.lock }}</button>
                    <button v-if="!targets[layer.type]" type="button" :disabled="layer.locked" @click="cloneLayer">@lang('admin::app.appearance.sections.index.duplicate-btn')</button>
                    <button v-if="!transient" type="button" :disabled="layer.locked" @click="removeLayer">@{{ labels.remove }}</button>
                </div>
            </details>
            <fieldset :disabled="layer.locked" class="grid gap-2">
                <div v-if="!targets[layer.type]" class="flex gap-1">
                    <button type="button" @click="nudgeOrder(-1)">↑ @lang('admin::storefront.move-up')</button>
                    <button type="button" @click="nudgeOrder(1)">↓ @lang('admin::storefront.move-down')</button>
                </div>
                <label class="flex items-center gap-2"><span class="shrink-0">@{{ labels['apply-to'] }}</span>
                    <select :value="layer.path" :disabled="!!layer.parent" @change="patch({path:$event.target.value})">
                        <option value="*">@{{ labels.global }}</option>
                        <option v-if="families[areaScope]" :value="areaScope">@lang('admin::storefront.all-designs') · @{{ families[areaScope] }}</option>
                        <option v-for="path in new Set([currentPath,layer.path].filter(p => p !== '*' && !families[p]))" :value="path" v-text="pageLabel(path)"></option>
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
                        <textarea v-memo="[layer]" maxlength="2000" :value="layer.text" @change="patch({text:$event.target.value})"></textarea>
                    </label>
                    <label v-if="['image','video'].includes(layer.type)">@{{ label(layer.type) }}
                        <input type="file" :accept="layer.type === 'image' ? 'image/jpeg,image/png,image/webp' : 'video/mp4,video/webm'" @change="uploadLayer($event.target)">
                        <span class="block truncate" v-text="layer.url"></span>
                    </label>
                    <template v-if="['products','carousel'].includes(layer.type)">
                        <label>@lang('admin::storefront.area-category')
                            <select :value="layer.category" @change="patch({category:Number($event.target.value)})">
                                <option value="0">@lang('admin::storefront.all-designs')</option>
                                <option v-for="category in previewCategories" :value="category.id" v-text="category.name"></option>
                            </select>
                        </label>
                        <label>@lang('admin::app.appearance.sections.edit.filters')
                            <select :value="layer.filter" @change="patch({filter:$event.target.value})">
                                <option value="">@lang('admin::storefront.all-designs')</option>
                                <option value="featured">@lang('admin::app.appearance.sections.edit.featured')</option>
                                <option value="new">@lang('admin::app.appearance.sections.edit.new')</option>
                            </select>
                        </label>
                        <label>@lang('admin::app.appearance.sections.edit.limit')
                            <select :value="layer.limit" @change="patch({limit:Number($event.target.value)})">
                                <option value="0">@lang('admin::storefront.default')</option>
                                <option v-for="size in productLimits" :value="size" v-text="size"></option>
                            </select>
                        </label>
                    </template>
                    <label v-if="layer.type === 'button'">URL
                        <input v-memo="[layer]" type="text" placeholder="/…" :value="layer.url" @change="setUrl($event.target)">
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
                <label v-for="(rule,key) in properties[layer.type]" :key="key" v-memo="[layer, breakpoint]" class="grid grid-cols-2 items-center gap-2">
                    <span>@{{ label(key) }} @{{ ['x','width','opacity'].includes(key) ? '%' : '' }}</span>
                    <select v-if="Array.isArray(rule) && typeof rule[0] === 'string'" :value="layer[breakpoint][key] ?? ''" @change="property(key,$event.target.value)">
                        <option value="">—</option>
                        <option v-for="value in rule" :value="value" v-text="value"></option>
                    </select>
                    <div class="flex min-w-0 gap-1" v-else>
                        <input v-if="key === 'hidden'" type="checkbox" :checked="!!(layer[breakpoint][key] ?? layer.base[key])"
                            :data-prop="key" @change="property(key,Number($event.target.checked))">
                        <input v-else :type="rule === 'color' ? 'color' : 'number'" :min="rule[0]" :max="rule[1]"
                            :placeholder="String(layer.base[key] ?? '—')" :value="layer[breakpoint][key] ?? (rule === 'color' ? layer.base[key] || '#000000' : '')"
                            :data-prop="key" @change="property(key,$event.target.value)">
                        <button type="button" :aria-label="labels.reset + ' ' + label(key)" @click="property(key,'')">↺</button>
                    </div>
                </label>
            </fieldset>
        </template>
        <label class="mt-2 flex items-center gap-2">
            @lang('admin::storefront.preview') (px)
            <input v-memo="[frameWidth]" type="number" min="320" max="2560" :value="frameWidth" style="width:6rem"
                @change="studioWidth = Math.min(2560, Math.max(320, Number($event.target.value)))">
        </label>
        <details :open="!layer">
            <summary>@{{ labels.elements }}</summary>
            <div class="flex flex-wrap gap-1">
                <button type="button" v-for="kind in kinds" :key="kind" :data-add="kind" @click="addLayer(kind)">+ @{{ label(kind) }}</button>
            </div>
            <select :aria-label="labels.elements" value="" @change="addLayer($event.target.value); $event.target.value = ''">
                <option value="" disabled>@lang('admin::storefront.page-layout')</option>
                <option v-for="kind in Object.keys(targets).filter(key => key !== 'element')" :value="kind" v-text="label(kind)"></option>
            </select>
        </details>
        <details :open="!layer">
            <summary>@lang('admin::storefront.page-layout') · @{{ catalog.length }}</summary>
            <div class="flex flex-wrap gap-1">
                <button type="button" :aria-pressed="!groupMode" @click="groupMode = false">@{{ labels.individual }}</button>
                <button type="button" :aria-pressed="groupMode" @click="groupMode = true">@{{ labels.matching }}</button>
            </div>
            <input type="search" v-model="elementSearch" placeholder="@lang('admin::storefront.search-options')" aria-label="@lang('admin::storefront.search-options')">
            <select size="4" :value="layer?.address || ''" @change="selectElement($event.target.value,true)" :aria-label="labels.elements">
                <option v-for="item in visibleElements" :key="item.address" :value="item.address" :title="item.address" v-text="item.label"></option>
            </select>
        </details>
        <details :open="!layer">
            <summary>@{{ labels.layers }} · @{{ visibleLayers.length }} / @{{ layerLimit }}</summary>
            <div style="max-height:11rem;overflow:auto">
                <button type="button" v-for="row in visibleLayers" :key="row.id" class="block w-full truncate text-start"
                    :aria-pressed="row.id === selected" @click="pick(row.id)">
                    @{{ row.locked ? '🔒' : '' }} @{{ row.parent ? '↳' : '' }} @{{ label(row.type) }} · @{{ row.address ? elementLabel(row) : row.text }} · @{{ pageLabel(row.path) }}
                </button>
            </div>
        </details>
        <details>
            <summary>@lang('admin::storefront.templates') · @{{ versions.length }}/12</summary>
            <button type="button" @click="saveVersion(false)">@{{ labels.save }}</button>
            <button type="button" v-if="layer && !transient" @click="saveVersion(true)">@{{ labels.save }} · @{{ label(layer.type) }}</button>
            <button type="button" @click="exportStudio">↓ JSON</button>
            <input type="file" accept=".json" aria-label="JSON" @change="importStudio($event.target)">
            <div class="flex gap-1" v-for="version in versions">
                <button type="button" class="min-w-0 flex-1 truncate" @click="replaceLayers(version.layers)" v-text="version.name"></button>
                <button type="button" :aria-label="labels.elements + ' + ' + version.name" @click="insertVersion(version)">+</button>
            </div>
        </details>
    </fieldset>
    <p role="alert" v-text="studioError"></p>
</div>
