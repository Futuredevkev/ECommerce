<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.appearance.themes.index.title')
    </x-slot>

    {!! view_render_event('bagisto.admin.appearance.themes.index.before') !!}

    <!-- Page Header -->
    <div class="grid gap-1.5">
        <p class="text-xl font-bold text-gray-800 dark:text-white">
            @lang('admin::app.appearance.themes.index.title')
        </p>

        <p class="text-xs font-medium text-gray-700 dark:text-gray-300">
            @lang('admin::app.appearance.themes.index.info')
        </p>
    </div>

    {!! view_render_event('bagisto.admin.appearance.themes.list.before') !!}

    <v-appearance-themes
        :industries='@json(collect(\Webkul\Theme\StorefrontTemplates::DESIGNS)->pluck(0)->unique()->mapWithKeys(fn ($key) => [$key => trans("admin::storefront.".$key)]))'
        :themes='@json($themes)'
        :channels='@json($channels->map(fn ($channel) => ['id' => $channel->id, 'code' => $channel->code, 'name' => $channel->name])->values())'
    >
        <x-admin::shimmer.image class="mt-8 h-75 w-full rounded-sm" />
    </v-appearance-themes>

    {!! view_render_event('bagisto.admin.appearance.themes.list.after') !!}

    {!! view_render_event('bagisto.admin.appearance.themes.index.after') !!}

    @pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-appearance-themes-template"
        >
            <div class="mt-8 flex flex-col gap-8">
                <div
                    v-for="group in groups"
                    :key="group.key"
                >
                    <div v-if="group.key === 'installed'" class="mb-6 flex flex-wrap gap-2">
                        <button type="button" v-for="(label, key) in {'': @js(trans('admin::storefront.all-designs')), ...industries}" :aria-pressed="filter === key" @click="filter = key" class="rounded-full border px-4 py-2 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-blue-600" :class="filter === key ? 'border-blue-700 bg-blue-700 text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-blue-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200'">@{{ label }}</button>
                    </div>

                    <div class="mb-4 flex items-center justify-end gap-1">
                        <button type="button" class="secondary-button" :aria-pressed="!mobile" @click="mobile = false" :class="{'bg-blue-50! dark:bg-gray-800!': !mobile}">@lang('admin::storefront.desktop')</button>
                        <button type="button" class="secondary-button" :aria-pressed="mobile" @click="mobile = true" :class="{'bg-blue-50! dark:bg-gray-800!': mobile}">@lang('admin::storefront.mobile')</button>
                    </div>

                    <!-- Group Heading -->
                    <div class="flex items-center gap-2">
                        <p class="text-base font-semibold text-gray-800 dark:text-white">
                            @{{ group.label }}
                        </p>

                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-950 dark:text-gray-300">
                            @{{ group.themes.length }}
                        </span>
                    </div>

                    <div class="mt-4 grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                        <div
                            class="box-shadow flex min-w-0 flex-col overflow-hidden rounded-xl border border-gray-200 bg-white transition-shadow hover:shadow-md dark:border-gray-800 dark:bg-gray-900"
                            :data-design="theme.code"
                            v-for="theme in group.themes"
                            :key="theme.code"
                        >
                            <!-- Screenshot -->
                            <div class="relative flex aspect-[16/10] items-center justify-center overflow-hidden bg-gray-100 dark:bg-gray-950">
                                <img
                                    class="h-full w-full object-cover"
                                    :src="mobile && theme.industry ? theme.screenshot.replace('.webp', '-mobile.webp') : theme.screenshot"
                                    :class="mobile && theme.industry ? 'object-contain! py-2' : ''"
                                    loading="lazy"
                                    decoding="async"
                                    :alt="theme.name"
                                    v-if="theme.screenshot && ! failed[theme.code]"
                                    v-on:error="failed[theme.code] = true"
                                />

                                <span
                                    class="icon-image text-5xl text-gray-700 dark:text-gray-300"
                                    v-else
                                ></span>

                                <!-- Active Badge -->
                                <span
                                    class="label-active absolute top-3 ltr:left-3 rtl:right-3"
                                    v-if="theme.status === 'active'"
                                >
                                    @lang('admin::app.appearance.themes.index.active')
                                </span>
                            </div>

                            <!-- Body -->
                            <div class="flex flex-1 flex-col gap-2 p-4">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-base font-semibold text-gray-800 dark:text-white">
                                        @{{ theme.name }}
                                    </p>

                                    <p
                                        class="flex shrink-0 items-center gap-1 text-xs text-gray-700 dark:text-gray-300"
                                        v-if="theme.rating"
                                    >
                                        <span class="icon-star-fill text-sm text-yellow-500"></span>

                                        @{{ theme.rating }}
                                    </p>
                                </div>

                                <p class="text-xs text-gray-700 dark:text-gray-300">
                                    <span v-if="theme.industry" class="font-medium">@{{ industries[theme.industry] }}</span>
                                    <template v-else-if="theme.author">
                                        @lang('admin::app.appearance.themes.index.by') @{{ theme.author }}
                                    </template>

                                    <template v-if="theme.version">
                                        · v@{{ theme.version }}
                                    </template>
                                </p>

                                <p
                                    class="line-clamp-3 text-xs text-gray-600 dark:text-gray-300"
                                    v-if="theme.description"
                                >
                                    @{{ theme.description }}
                                </p>

                                <!-- Active Channels -->
                                <p
                                    class="mt-1 text-xs font-medium text-green-800 dark:text-green-300"
                                    v-if="isEverywhere(theme)"
                                >
                                    @lang('admin::app.appearance.themes.index.active-on-all')
                                </p>

                                <p
                                    class="mt-1 text-xs font-medium text-green-800 dark:text-green-300"
                                    v-else-if="theme.active_on.length"
                                >
                                    @lang('admin::app.appearance.themes.index.active-on')
                                    @{{ theme.active_on.map(channel => channel.name).join(', ') }}
                                </p>

                                <p
                                    class="mt-1 text-xs text-gray-700 dark:text-gray-300"
                                    v-else-if="theme.is_installed"
                                >
                                    @lang('admin::app.appearance.themes.index.not-in-use')
                                </p>

                                <!-- Actions -->
                                <div class="mt-auto flex w-full flex-wrap items-center gap-2 pt-3">
                                    @if (bouncer()->hasPermission('appearance.themes.activate'))
                                        <button
                                            type="button"
                                            class="primary-button"
                                            v-if="theme.is_installed"
                                            :disabled="isEverywhere(theme)"
                                            @click="openActivate(theme)"
                                        >
                                            <span v-if="isEverywhere(theme)">@lang('admin::app.appearance.themes.index.active')</span>
                                            <span v-else-if="theme.active_on.length">@lang('admin::storefront.activate-another')</span>
                                            <span v-else>@lang('admin::app.appearance.themes.index.activate-btn')</span>
                                        </button>
                                    @endif

                                    <a
                                        class="primary-button"
                                        :href="theme.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        v-if="! theme.is_installed && theme.url"
                                    >
                                        @lang('admin::app.appearance.themes.index.buy-btn')
                                    </a>

                                    @if (bouncer()->hasPermission('appearance.sections'))
                                        <a v-if="theme.is_installed" class="secondary-button" target="_blank" rel="noopener" :aria-label="previewLabel + ' · ' + theme.name" :href="previewUrl(theme)">@lang('admin::storefront.view-design') ↗</a>
                                    @endif

                                    <a
                                        class="secondary-button"
                                        :href="theme.demo_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        v-if="! theme.is_installed && theme.demo_url"
                                    >
                                        @lang('admin::app.appearance.themes.index.preview-btn')
                                    </a>

                                    @if (bouncer()->hasPermission('appearance.sections'))
                                        <a
                                            class="secondary-button"
                                            :href="'{{ route('admin.appearance.sections.index', ['code' => '__CODE__']) }}'.replace('__CODE__', theme.code)"
                                            v-if="theme.status === 'active'"
                                        >
                                            @lang('admin::app.appearance.themes.index.customize-btn')
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Activate Confirmation -->
                <Teleport to="body">
                    <x-admin::form
                        v-slot="{ meta, errors, handleSubmit }"
                        as="div"
                    >
                        <form @submit="handleSubmit($event, activate)">
                            <x-admin::modal ref="activateModal">
                                <x-slot:header>
                                    <p class="text-lg font-bold text-gray-800 dark:text-white">
                                        @lang('admin::app.appearance.themes.index.activate.title')
                                    </p>
                                </x-slot>

                                <x-slot:content>
                                    <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">
                                        @lang('admin::app.appearance.themes.index.activate.info', ['theme' => '@{{ selected.name }}'])
                                    </p>

                                    <!-- Channels -->
                                    <x-admin::form.control-group>
                                        <x-admin::form.control-group.label class="required">
                                            @lang('admin::app.appearance.themes.index.activate.channels')
                                        </x-admin::form.control-group.label>

                                        <x-admin::form.control-group.control
                                            type="multiselect"
                                            name="channel_ids"
                                            class="cursor-pointer"
                                            rules="required"
                                            v-model="channelIds"
                                            :label="trans('admin::app.appearance.themes.index.activate.channels')"
                                            @change="loadImpact"
                                        >
                                            <option
                                                v-for="channel in availableChannels(selected)"
                                                :key="channel.id"
                                                :value="channel.id"
                                                v-text="channel.name"
                                            ></option>
                                        </x-admin::form.control-group.control>

                                        <x-admin::form.control-group.error control-name="channel_ids" />

                                        <p class="mt-1 text-xs text-gray-700 dark:text-gray-300">
                                            @lang('admin::app.appearance.themes.index.activate.channels-hint')
                                        </p>
                                    </x-admin::form.control-group>

                                    <fieldset v-if="selected.industry && channelIds.length && configured.length < channelIds.length" class="my-4 grid gap-2 rounded-lg bg-gray-50 p-3 text-sm text-gray-800 dark:bg-gray-950 dark:text-gray-100">
                                        <label class="flex items-center gap-2"><input type="radio" v-model="mode" value="photos" /> @lang('admin::storefront.example-photos') · @lang('admin::storefront.own-catalog')</label>
                                        <label class="flex items-center gap-2"><input type="radio" v-model="mode" value="catalog" /> @lang('admin::storefront.own-catalog')</label>
                                        <label class="flex items-center gap-2"><input type="radio" v-model="mode" value="empty" /> @lang('admin::storefront.empty-design')</label>
                                    </fieldset>

                                    <!-- Impact Warning -->
                                    <div
                                        class="mt-2 grid gap-1 rounded-sm border border-orange-200 bg-orange-50 p-3 text-xs text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-200"
                                        v-if="impact.length"
                                    >
                                        <p
                                            v-for="row in impact"
                                            :key="row.channel_id"
                                        >
                                            @lang('admin::app.appearance.themes.index.activate.warning', [
                                                'channel' => '@{{ row.channel }}',
                                                'count' => '@{{ row.customizations }}',
                                                'theme' => '@{{ row.current_theme }}',
                                            ])
                                        </p>
                                    </div>
                                </x-slot>

                                <x-slot:footer>
                                    <x-admin::button
                                        button-type="submit"
                                        class="primary-button"
                                        :title="trans('admin::app.appearance.themes.index.activate.confirm-btn')"
                                        ::loading="isLoading"
                                        ::disabled="isLoading"
                                    />
                                </x-slot>
                            </x-admin::modal>
                        </form>
                    </x-admin::form>
                </Teleport>
            </div>
        </script>

        <script type="module">
            app.component('v-appearance-themes', {
                template: '#v-appearance-themes-template',

                props: ['themes', 'channels', 'industries'],

                data() {
                    return {
                        selected: {},
                        filter: '',
                        mobile: false,
                        previewLabel: @js(trans('admin::storefront.view-design')),
                        mode: 'photos',

                        channelIds: [],

                        impact: [],
                        configured: [],

                        failed: {},

                        isLoading: false,
                    };
                },

                computed: {
                    /**
                     * Installed themes and themes on offer under headings of their own, leaving out an empty one.
                     */
                    groups() {
                        return [
                            {
                                key: 'installed',
                                label: "@lang('admin::app.appearance.themes.index.my-themes')",
                                themes: this.themes.filter(theme => theme.is_installed && (!this.filter || theme.industry === this.filter)),
                            }, {
                                key: 'available',
                                label: "@lang('admin::app.appearance.themes.index.buy-themes')",
                                themes: this.themes.filter(theme => ! theme.is_installed),
                            },
                        ].filter(group => group.themes.length);
                    },
                },

                methods: {
                    previewUrl(theme) {
                        const url = new URL(@js(route('shop.appearance.preview')));
                        url.searchParams.set('theme', theme.code);
                        if (theme.industry) {
                            url.searchParams.set('template', theme.code);
                        } else if (theme.active_on.length) {
                            const active = this.channels.find(channel => channel.id === theme.active_on[0].id);
                            if (active) url.searchParams.set('preview_channel', active.code);
                        }

                        return url.href;
                    },

                    availableChannels(theme) {
                        if (! theme?.active_on) {
                            return this.channels;
                        }

                        const live = theme.active_on.map(channel => channel.id);

                        return this.channels.filter(channel => ! live.includes(channel.id));
                    },

                    /**
                     * Live on every channel there is, so naming them adds nothing.
                     */
                    isEverywhere(theme) {
                        return theme.active_on.length > 0 && ! this.availableChannels(theme).length;
                    },

                    /**
                     * Open the activation confirmation for a theme, preselecting the only
                     * available channel when there is just one.
                     */
                    openActivate(theme) {
                        this.selected = theme;
                        this.configured = [];
                        this.mode = 'photos';

                        this.impact = [];

                        const available = this.availableChannels(theme);

                        this.channelIds = available.length === 1 ? [available[0].id] : [];

                        this.$refs.activateModal.open();

                        this.loadImpact();
                    },

                    /**
                     * Fetch what activating would strand, so the confirmation can name it.
                     */
                    loadImpact() {
                        if (! this.channelIds.length) {
                            this.impact = [];

                            return;
                        }

                        this.$axios.get("{{ route('admin.appearance.themes.impact', 'THEME_CODE') }}".replace('THEME_CODE', this.selected.code), {
                                params: { channel_ids: this.channelIds },
                            })
                            .then(response => {
                                this.impact = response.data.impact;
                                this.configured = response.data.configured;
                            })
                            .catch(() => {
                                this.impact = [];
                            });
                    },

                    /**
                     * Apply the theme to every selected channel.
                     */
                    activate() {
                        this.isLoading = true;

                        this.$axios.post("{{ route('admin.appearance.themes.activate', 'THEME_CODE') }}".replace('THEME_CODE', this.selected.code), {
                                channel_ids: this.channelIds,
                                mode: this.mode,
                            })
                            .then(response => {
                                window.location.href = response.data.redirect_url;
                            })
                            .catch(error => {
                                this.isLoading = false;

                                this.$emitter.emit('add-flash', {
                                    type: 'error',
                                    message: error.response?.data?.message ?? error.message,
                                });
                            });
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
