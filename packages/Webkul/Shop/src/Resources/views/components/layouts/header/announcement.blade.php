@props(['device'])

@php
    $design = app(\Webkul\Theme\Sections\NativeLayout::class);
    $announcement = $design->headerAnnouncement($device);
@endphp

@if ($announcement && (filled($announcement['title']) || filled($announcement['link_label'])))
    <p
        @class(['min-w-0 wrap-anywhere text-center text-xs font-medium', 'w-full px-2 py-1' => $device === 'mobile', 'py-3' => $device === 'desktop'])
        @style($design->elementStyle('header', 'announcement'))
        v-pre
    >
        {{ $announcement['title'] }}

        @if (filled($announcement['link_label']))
            <a href="{{ $announcement['link_url'] }}" class="underline">
                {{ $announcement['link_label'] }}
            </a>
        @endif
    </p>
@endif
