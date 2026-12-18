@php
    $studioLabels = trans('admin::studio');
    foreach ([
        'header' => 'area-header', 'footer' => 'area-footer', 'page' => 'area-content',
        'heading' => 'element-title', 'title' => 'element-title', 'color' => 'text-color',
        'background-color' => 'background-color', 'font-family' => 'font', 'font-weight' => 'font-weight',
        'text-align' => 'alignment', 'gap' => 'spacing', 'desktop' => 'desktop', 'mobile' => 'mobile',
        'photo' => 'image', 'banner' => 'hero', 'border-radius' => 'corners', 'banner-image' => 'image',
    ] as $property => $translation) {
        $studioLabels[$property] = trans('admin::storefront.'.$translation);
    }
    $studioLabels['base'] = $studioLabels['global'];
    $studioLabels['price'] = trans('shop::app.checkout.cart.index.price');
    $studioTypes = \Webkul\Theme\Studio::TYPES;
    $targets = \Webkul\Theme\Studio::TARGETS;
    $properties = collect([...$studioTypes, ...array_keys($targets)])->mapWithKeys(fn ($kind) => [$kind => \Webkul\Theme\Studio::allowed($kind)]);
@endphp

const copy = (value) => JSON.parse(JSON.stringify(value));
const uid = () => crypto.getRandomValues(new Uint32Array(3)).join('-');
const studio = {
    data() {
        return {
            studioOpen: false,
            studioWidth: null,
            studioError: '',
            selected: null,
            breakpoint: 'base',
            past: [],
            future: [],
            versions: [],
            clipboard: null,
            kinds: @js($studioTypes),
            targets: @js($targets),
            properties: @js($properties),
            labels: @js($studioLabels),
        };
    },

    computed: {
        layers() {
            return this.options.studio || [];
        },

        layer() {
            return this.layers.find((row) => row.id === this.selected);
        },

        parents() {
            return this.layers
                .slice(0, this.layers.indexOf(this.layer))
                .filter((row) => ['columns', 'box'].includes(row.type));
        },

        currentPath() {
            return this.pagePreviewUrl
                ? decodeURIComponent(new URL(this.pagePreviewUrl).pathname).replace(
                      '/appearance-preview/screen/',
                      '/',
                  )
                : '/';
        },
    },

    methods: {
        label(key) {
            return this.labels[key] || key;
        },

        async openStudio() {
            if (this.studioOpen || this.isBusy || !(await this.saveDraft())) return;

            this.isBusy = true;

            try {
                let section = this.items.find((item) => item.type === 'native_layout');

                if (!section) {
                    const { data } = await this.$axios.post(this.storeUrl, {
                        name: @js(trans('admin::storefront.page-layout')),
                        type: 'native_layout',
                    });

                    section = data.section;
                    this.insertSection(section);
                }

                const { data } = await this.$axios.get(this.actionFor(section.id, 'fields'));
                this.active = section;
                this.activeId = section.id;
                this.options = data.options;
                this.options.studio = this.normalize(this.layers);
                this.past = [];
                this.future = [];
                this.studioOpen = true;
                this.bindStudio();
                this.versions = this.options.studio_versions || [];
            } catch (error) {
                this.flashError(error);
            } finally {
                this.isBusy = false;
            }
        },

        closeStudio() {
            if (!this.studioOpen) return;

            this.saveDraft();
            this.studioOpen = false;
            this.selected = null;
            this.studioAbort?.abort();
            this.reloadPreview();
        },

        normalize(rows) {
            if (!Array.isArray(rows) || rows.length > 120) throw Error('JSON');

            const seen = new Map();

            return rows.map((row) => {
                if (
                    ![...this.kinds, ...Object.keys(this.targets)].includes(row.type) ||
                    typeof row.id !== 'string' ||
                    !/^[a-z0-9-]{1,48}$/.test(row.id) ||
                    seen.has(row.id) ||
                    typeof row.text !== 'string' ||
                    row.text.length > 2000 ||
                    typeof row.path !== 'string' ||
                    !/^(?:\*|\/[\p{L}\p{N}\p{M}_/-]{0,254})$/u.test(row.path) ||
                    typeof row.url !== 'string' ||
                    !this.validUrl(row.type, row.url) ||
                    (row.parent && !['columns', 'box'].includes(seen.get(row.parent)?.type))
                )
                    throw Error('JSON');

                const node = {
                    id: row.id,
                    path: seen.get(row.parent)?.path || row.path,
                    parent: row.parent || '',
                    text: row.text,
                    type: row.type,
                    url: row.url,
                    locked: !!row.locked,
                    after: !!row.after,
                };

                for (const device of ['base', 'desktop', 'mobile']) {
                    node[device] = {};

                    for (const [key, rule] of Object.entries(this.properties[row.type])) {
                        const value = row[device]?.[key];

                        if (value == null) continue;

                        if (
                            rule === 'color'
                                ? /^#[a-f0-9]{6}$/i.test(value)
                                : typeof rule[0] === 'number'
                                  ? Number.isInteger(value) && value >= rule[0] && value <= rule[1]
                                  : rule.includes(value)
                        ) {
                            node[device][key] = value;
                        } else throw Error(key);
                    }
                }

                seen.set(node.id, node);
                return node;
            });
        },

        validUrl(type, url) {
            if (!url) return true;
            if (type === 'button') return /^\/(?!\/)[a-zA-Z0-9_./%-]{1,512}$/.test(url);

            return (
                /^themes\/[\w-]+\/sections\/\d+\/[a-zA-Z0-9]+\.(webp|webm|mp4)$/.test(url) &&
                url.split('/')[3] === String(this.activeId) &&
                (type === 'image' ? url.endsWith('.webp') : type === 'video' && !url.endsWith('.webp'))
            );
        },

        async uploadLayer(input) {
            const { id, type } = this.layer;
            const payload = new FormData();
            payload.append('file', input.files[0]);
            payload.append('kind', type);

            try {
                const { data } = await this.$axios.post(this.actionFor(this.activeId, 'media'), payload);

                if (this.layer?.id === id && !this.layer.locked) this.patch({ url: data.path });
            } catch (error) {
                this.flashError(error);
            } finally {
                input.value = '';
            }
        },

        setUrl(input) {
            if (!this.validUrl(this.layer.type, input.value)) {
                this.studioError = 'URL · /…';
                input.value = this.layer.url;
                return;
            }

            this.patch({ url: input.value });
        },

        replaceLayers(rows, remember = true) {
            try {
                const clean = this.normalize(rows);

                if (remember) {
                    this.past = [...this.past.slice(-39), copy(this.layers)];
                    this.future = [];
                }

                this.studioError = '';
                this.options.studio = clean;
                this.queueDraft();
            } catch (error) {
                this.studioError = error.message;
            }
        },

        travel(from, to) {
            if (!from.length) return;

            to.push(copy(this.layers));
            this.replaceLayers(from.pop(), false);
        },

        addLayer(type) {
            const existing =
                this.targets[type] &&
                this.layers.find((row) => row.type === type && row.path === this.currentPath);

            if (existing) return this.pick(existing.id);

            const id = uid();
            const text = type === 'icon' ? '★' : this.label(type);
            const base = ['box', 'columns'].includes(type) ? { padding: 16 } : {};

            this.replaceLayers([...this.layers, { id, type, text, path: this.currentPath, base, url: '' }]);
            this.pick(id);
        },

        patch(changes) {
            this.replaceLayers(
                this.layers.map((row) => (row.id === this.selected ? { ...row, ...changes } : row)),
            );
        },

        nudgeOrder(step) {
            const styles = { ...this.layer.base, ...this.layer[this.breakpoint] };
            this.property('order', (styles.order || 0) + step);
        },

        property(key, value) {
            const styles = { ...this.layer[this.breakpoint] };
            const rule = this.properties[this.layer.type][key];

            if (value === '') delete styles[key];
            else
                styles[key] =
                    typeof rule[0] === 'number'
                        ? Math.min(rule[1], Math.max(rule[0], Math.round(value)))
                        : value;

            this.patch({ [this.breakpoint]: styles });
        },

        pasteStyle() {
            this.patch({ [this.breakpoint]: this.clipboard });
        },

        cloneLayer() {
            const ids = new Map([[this.selected, uid()]]);
            const rows = [];

            for (const row of this.layers) {
                if (ids.has(row.parent)) ids.set(row.id, uid());
                if (ids.has(row.id))
                    rows.push({ ...row, id: ids.get(row.id), parent: ids.get(row.parent) || row.parent });
            }

            this.replaceLayers([...this.layers, ...rows]);
            this.pick(ids.get(this.selected));
        },

        removeLayer() {
            this.replaceLayers(
                this.layers
                    .filter((row) => row.id !== this.selected)
                    .map((row) =>
                        row.parent === this.selected ? { ...row, parent: this.layer.parent } : row,
                    ),
            );
            this.selected = null;
        },

        insertVersion(version) {
            const ids = new Map(version.layers.map((row) => [row.id, uid()]));
            this.replaceLayers([
                ...this.layers,
                ...version.layers.map((row) => ({
                    ...row,
                    id: ids.get(row.id),
                    parent: ids.get(row.parent) || '',
                    path: this.currentPath,
                })),
            ]);
        },

        saveVersion(component = false) {
            const name = window.prompt(this.labels.save, new Date().toLocaleString());
            if (!name) return;

            const included = new Set([this.selected]);
            const rows = component
                ? this.layers
                      .filter((row) => {
                          if (included.has(row.parent)) included.add(row.id);
                          return included.has(row.id);
                      })
                      .map((row) => (row.id === this.selected ? { ...row, parent: '' } : row))
                : this.layers;

            const versions = [{ name: name.slice(0, 80), layers: copy(rows) }, ...this.versions.slice(0, 11)];
            while (versions.reduce((total, v) => total + v.layers.length, 0) > 480) versions.pop();
            this.versions = this.options.studio_versions = versions;
            this.queueDraft();
        },

        exportStudio() {
            const link = document.createElement('a');
            link.href = URL.createObjectURL(
                new Blob([JSON.stringify({ version: 1, layers: this.layers })], { type: 'application/json' }),
            );
            link.download = 'studio.json';
            link.click();
            URL.revokeObjectURL(link.href);
        },

        async importStudio(input) {
            try {
                const file = input.files[0];
                if (!file || file.size > 512000) throw Error('JSON');

                const data = JSON.parse(await file.text());
                if (data.version !== 1) throw Error('JSON');

                this.replaceLayers(data.layers);
            } catch (error) {
                this.studioError = error.message;
            } finally {
                input.value = '';
            }
        },

        pick(id) {
            this.selected = id;
            const doc = this.$refs.preview.contentDocument;
            doc?.querySelectorAll('[data-picked]').forEach((el) => el.removeAttribute('data-picked'));
            if (!this.layer) return;

            const el = doc?.querySelector(this.targets[this.layer.type] || '[data-layer="' + id + '"]');
            el?.setAttribute('data-picked', '');
            if (el && !this.layer.locked && !this.targets[this.layer.type]) {
                el.tabIndex = 0;
                el.setAttribute('aria-label', this.label(this.layer.type));
            }
        },

        bindStudio() {
            this.studioAbort?.abort();
            if (!this.studioOpen) return;

            const doc = this.$refs.preview.contentDocument;
            if (!doc?.querySelector('#main')) return;

            this.studioAbort = new AbortController();
            const opts = { capture: true, signal: this.studioAbort.signal };
            const style = doc.createElement('style');
            style.textContent =
                '[data-picked]{outline:3px solid #2563eb!important;outline-offset:-3px}[data-layer]{min-height:32px;touch-action:none;cursor:move}[data-layer][data-picked]{background-image:linear-gradient(#2563eb,#2563eb);background-size:22px 22px;background-position:right bottom;background-repeat:no-repeat}';
            doc.head.append(style);
            this.pick(this.selected);
            doc.querySelectorAll('[data-layer]').forEach((node) => {
                node.tabIndex = 0;
                node.setAttribute('aria-label', this.label(node.dataset.kind));
            });
            doc.addEventListener(
                'focusin',
                (event) => {
                    if (event.target.dataset.layer) this.pick(event.target.dataset.layer);
                },
                opts,
            );

            doc.addEventListener(
                'click',
                (event) => {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    if (event.target.closest('[data-layer]')) return;

                    const selector = Object.values(this.targets).join(',');
                    let target = event.target.closest(selector);

                    if (target?.id === 'main') {
                        target =
                            [...doc.querySelectorAll('#main [inert] :is(' + selector + ')')]
                                .reverse()
                                .find((node) => {
                                    const box = node.getBoundingClientRect();

                                    return (
                                        event.clientX >= box.left &&
                                        event.clientX <= box.right &&
                                        event.clientY >= box.top &&
                                        event.clientY <= box.bottom
                                    );
                                }) || target;
                    }

                    if (!target) return;

                    for (const [type, selector] of Object.entries(this.targets).reverse()) {
                        if (target.matches(selector)) return this.addLayer(type);
                    }
                },
                opts,
            );

            doc.addEventListener(
                'dblclick',
                (event) => {
                    const el = event.target.closest('[data-layer]');
                    if (
                        !el ||
                        el.dataset.layer !== this.selected ||
                        this.layer?.locked ||
                        !['text', 'icon', 'button'].includes(this.layer?.type)
                    )
                        return;

                    const field = doc.createElement('textarea');
                    field.value = this.layer.text;
                    field.maxLength = 2000;
                    field.style.cssText =
                        'display:block;width:100%;min-height:48px;background:white;color:#111;border:2px solid #2563eb';
                    field.setAttribute('aria-label', this.label('text'));
                    const original = [...el.childNodes];
                    const finish = (save) => {
                        field.onblur = null;
                        el.replaceChildren(...original);
                        if (!save || !this.studioOpen) return;
                        this.replaceLayers(
                            this.layers.map((row) =>
                                row.id === el.dataset.layer ? { ...row, text: field.value } : row,
                            ),
                        );
                    };
                    field.onblur = () => finish(true);
                    field.onkeydown = (key) => {
                        if (key.key === 'Escape') finish(false);
                        if (key.key === 'Enter' && !key.shiftKey && !key.isComposing) {
                            key.preventDefault();
                            finish(true);
                        }
                    };
                    el.replaceChildren(field);
                    field.focus();
                    field.select();
                },
                opts,
            );

            doc.addEventListener(
                'keydown',
                (event) => {
                    if (event.target.tagName === 'TEXTAREA') return;
                    if (!this.layer || this.layer.locked || this.targets[this.layer.type]) return;
                    if (event.target.dataset.layer !== this.selected) return;

                    const step = event.shiftKey ? 8 : 1;
                    const styles = { ...this.layer.base, ...this.layer[this.breakpoint] };
                    const keys = {
                        ArrowLeft: ['x', -step],
                        ArrowRight: ['x', step],
                        ArrowUp: ['y', -step],
                        ArrowDown: ['y', step],
                    };
                    if (!Object.hasOwn(keys, event.key)) return;

                    event.preventDefault();
                    const [key, delta] = keys[event.key];
                    this.property(key, (styles[key] || 0) + delta);
                },
                opts,
            );

            doc.addEventListener(
                'pointerdown',
                (event) => {
                    const el = event.target.closest('[data-layer]');
                    if (!el || event.target.tagName === 'TEXTAREA' || !event.isPrimary || event.button !== 0)
                        return;

                    event.preventDefault();
                    this.pick(el.dataset.layer);
                    el.tabIndex = -1;
                    el.focus({ preventScroll: true });
                    if (!this.layer || this.layer.locked) return;

                    const rect = el.getBoundingClientRect();
                    const parent = el.parentElement.getBoundingClientRect();
                    const resize = rect.right - event.clientX < 30 && rect.bottom - event.clientY < 30;
                    const guide = doc.createElement('div');
                    guide.style.cssText =
                        'position:fixed;pointer-events:none;border:1px dashed #2563eb;z-index:99999';
                    doc.body.append(guide);
                    el.setPointerCapture(event.pointerId);
                    let changes;

                    el.onpointermove = (move) => {
                        const dx = move.clientX - event.clientX;
                        const dy = move.clientY - event.clientY;
                        if (Math.abs(dx) + Math.abs(dy) < 3) return;

                        const snap = (n) => Math.round(n / 8) * 8;
                        const limit = (n, min, max) => Math.max(min, Math.min(n, max));
                        const width = resize
                            ? limit(snap(rect.width + dx), parent.width * 0.05, parent.width)
                            : Math.max(
                                  parent.width * 0.05,
                                  Math.min(
                                      rect.width,
                                      parent.width - Math.max(0, rect.left - parent.left + dx),
                                  ),
                              );
                        const height = resize ? limit(snap(rect.height + dy), 16, 1200) : rect.height;
                        const x = limit(
                            snap(rect.left - parent.left + (resize ? 0 : dx)),
                            0,
                            parent.width - width,
                        );
                        const y = limit(snap(rect.top - parent.top + (resize ? 0 : dy)), 0, 1000);
                        const percent = (n) => Math.round((100 * n) / parent.width);
                        changes = resize
                            ? { width: limit(percent(width), 5, 100), height: Math.round(height) }
                            : { x: limit(percent(x), 0, 95), y, width: limit(percent(width), 5, 100) };

                        Object.assign(guide.style, {
                            left: parent.left + x + 'px',
                            top: parent.top + y + 'px',
                            width: width + 'px',
                            height: height + 'px',
                        });
                    };

                    el.onlostpointercapture = () => {
                        guide.remove();
                        el.onpointermove = el.onlostpointercapture = null;
                        if (changes && this.layer?.id === el.dataset.layer) {
                            this.patch({ [this.breakpoint]: { ...this.layer[this.breakpoint], ...changes } });
                        }
                    };
                },
                opts,
            );
        },
    },
};
