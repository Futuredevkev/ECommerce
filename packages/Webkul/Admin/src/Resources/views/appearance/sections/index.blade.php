<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.appearance.sections.index.title')
    </x-slot>

    {!! view_render_event('bagisto.admin.appearance.sections.index.before') !!}

    <x-admin::appearance.sections.editor
        :sections="$sections"
        :has-previous-design="$hasPreviousDesign"
        :section-types="$sectionTypes"
        :cms-paths="$cmsPaths"
        :theme-name="$scopedThemeName"
        :channels="$channels->map(fn ($channel) => [
            'id' => $channel->id,
            'name' => $channel->name,
            'url' => route('admin.appearance.sections.index', [
                'code' => $channel->theme ?: $scopedTheme,
                'channel' => $channel->code,
            ]),
        ])->values()"
        :channel-id="$scopedChannel->id"
        :locales="$locales->sortBy('name')->map(fn ($locale) => [
            'code' => $locale->code,
            'name' => $locale->name,
            'url' => route('admin.appearance.sections.index', [
                'code' => $scopedTheme,
                'channel' => $scopedChannel->code,
                'locale' => $locale->code,
            ]),
        ])->values()"
        :locale-code="$scopedLocale->code"
        :preview-url="$previewUrl"
        :reorder-url="route('admin.appearance.sections.reorder')"
        :store-url="route('admin.appearance.sections.store', [
            'code' => $scopedTheme,
            'channel' => $scopedChannel->code,
        ])"
        :publish-url="$publishUrl"
        :discard-url="$discardUrl"
        :urls="$urls"
    >
        @include('admin::appearance.sections.templates')
    </x-admin::appearance.sections.editor>

    {!! view_render_event('bagisto.admin.appearance.sections.index.after') !!}
</x-admin::layouts>
