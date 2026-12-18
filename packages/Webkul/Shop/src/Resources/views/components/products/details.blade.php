@php
    $design = app(\Webkul\Theme\Sections\NativeLayout::class);
@endphp

@foreach ($design->current()['cards_appearance']['order'] as $block)
    @if ($block === 'title')
        {!! view_render_event('bagisto.shop.components.products.card.name.before') !!}

        <p data-card-title
            @class([
                'wrap-anywhere text-base',
                'font-medium max-md:mb-1.5 max-md:whitespace-break-spaces max-md:leading-6 max-sm:text-sm max-sm:leading-4' => $grid,
            ])
            @style($design->elementStyle('cards', 'title'))
        >
            @{{ product.name }}
        </p>

        {!! view_render_event('bagisto.shop.components.products.card.name.after') !!}
    @elseif ($block === 'price')
        {!! view_render_event('bagisto.shop.components.products.card.price.before') !!}

        <div
            @class([
                'storefront-price storefront-card-price flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-lg font-semibold',
                'max-sm:text-sm max-sm:leading-6' => $grid,
            ])
            @style($design->elementStyle('cards', 'price'))
            v-html="product.price_html"
        ></div>

        {!! view_render_event('bagisto.shop.components.products.card.price.after') !!}
    @endif
@endforeach
