@php
    $appearance = \Webkul\Theme\SectionAppearance::sanitize($data);
    $anchor = \Webkul\Theme\SectionPlacement::anchor($data['anchor'] ?? null);
    $filters = (array) ($data['filters'] ?? []);

    if (
        $section->type === \Webkul\Theme\Enums\SectionTypeEnum::CATEGORY_CAROUSEL->value
        && ($section->template_managed || ! $section->exists)
        && empty($filters['parent_id'])
    ) {
        $filters['parent_id'] = core()->getCurrentChannel()->root_category_id;
    }
@endphp

<div
    @if ($anchor !== '')
        id="{{ $anchor }}"
    @endif
    class="storefront-section scroll-mt-24"
    @if ($section->exists)
        data-studio-root="section-{{ $section->id }}"
    @endif
    data-section-type="{{ $section->type }}"
    data-section-weight="{{ $appearance['section_weight'] }}"
    data-section-spacing="{{ $appearance['section_spacing'] }}"
    @style(\Webkul\Theme\SectionAppearance::style($appearance))
>
@switch ($section->type)
    @case ('hero')
        @include('shop::home.sections.hero', ['hero' => $section->getTypeInstance()->sanitize($data)])

        @break
    @case (\Webkul\Theme\Enums\SectionTypeEnum::IMAGE_CAROUSEL->value)
        @php($images = $section->getTypeInstance()?->sanitize($data) ?? $data)

        @if (($images['layout'] ?? '') === 'grid')
            @include('shop::home.sections.gallery')
        @else
            <x-shop::carousel
                :options="$images"
                aria-label="{{ trans('shop::app.home.index.image-carousel') }}"
            />
        @endif

        @break
    @case (\Webkul\Theme\Enums\SectionTypeEnum::STATIC_CONTENT->value)
        <!-- Push Style -->
        @if (! empty($data['css']))
            @push ('styles')
                <style>
                    {!! bagisto_theme_storage()->resolveMarkup($data['css']) !!}
                </style>
            @endpush
        @endif

        <!-- Render HTML -->
        @if (! empty($data['html']))
            {!! bagisto_theme_storage()->resolveMarkup($data['html']) !!}
        @endif

        @break
    @case (\Webkul\Theme\Enums\SectionTypeEnum::CATEGORY_CAROUSEL->value)
        <!-- Categories Carousel -->
        <x-shop::categories.carousel
            :title="$data['title'] ?? ''"
            :presentation="$data"
            :src="route('shop.api.categories.index', array_merge($filters, $catalogQuery ?? []))"
            :navigation-link="($data['link_url'] ?? '') ?: (! empty($data['link_label']) ? route('shop.home.index') : '')"
            aria-label="{{ trans('shop::app.home.index.categories-carousel') }}"
        />

        @break
    @case (\Webkul\Theme\Enums\SectionTypeEnum::PRODUCT_CAROUSEL->value)
        <!-- Product Carousel -->
        <x-shop::products.carousel
            :title="$data['title'] ?? ''"
            :presentation="$data"
            :src="route('shop.api.products.index', array_merge($filters, $catalogQuery ?? []))"
            :navigation-link="($data['link_url'] ?? '') ?: route('shop.search.index', $filters)"
            aria-label="{{ trans('shop::app.home.index.product-carousel') }}"
        />

        @break
@endswitch
</div>
