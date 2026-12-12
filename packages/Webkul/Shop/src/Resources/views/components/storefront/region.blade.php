@props(['appearance' => []])

@php
    $style = \Webkul\Theme\SectionAppearance::style($appearance);
    $spacing = $appearance['section_spacing'] ?? 'default';
    $weight = $appearance['section_weight'] ?? 'default';
@endphp

@if (array_filter($style) || $spacing !== 'default' || $weight !== 'default')
    <div
        class="storefront-section storefront-region"
        data-section-spacing="{{ $spacing }}"
        data-section-weight="{{ $weight }}"
        @style($style)
    >
        {{ $slot }}
    </div>
@else
    {{ $slot }}
@endif
