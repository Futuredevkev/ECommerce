@props(['productType'])

@php
    $design = app(\Webkul\Theme\Sections\NativeLayout::class);
    $options = $design->current()['product_appearance'][$productType.'_options'] ?? [];
    $title = $options['title'] ?? '';
    $style = \Webkul\Theme\SectionAppearance::elementStyle($options['surface'] ?? \Webkul\Theme\SectionAppearance::sanitizeElement(null));
@endphp

@if ($slot->hasActualContent() && ($title !== '' || in_array(true, $style, true)))
    <div class="mt-6 min-w-0 max-w-117.5 rounded-xl border border-zinc-200 p-4" @style($style)>
        @if ($title !== '')
            <h2 class="text-xl font-medium wrap-anywhere" v-pre>{{ $title }}</h2>
        @endif

        {{ $slot }}
    </div>
@else
    {{ $slot }}
@endif
