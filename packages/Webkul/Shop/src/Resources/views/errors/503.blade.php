@php
    $design = app(\Webkul\Theme\Sections\NativeLayout::class);
    $appearance = $design->current()['maintenance_appearance'];
    $illustration = bagisto_theme_storage()->url($appearance['illustration']);
    $message = core()->getCurrentChannel()->maintenance_mode_text ?: trans('shop::app.errors.503.description');
@endphp

<x-shop::layouts :has-header="false" :has-feature="false" :has-footer="false" storefront-area="maintenance">
    <x-slot:title>
        {{ $design->commercialLabel('maintenance', 'title') }}
    </x-slot>

    <div class="container storefront-page-start grid justify-items-center gap-4 px-4 pb-8 text-center">
        <p class="text-4xl font-semibold" aria-hidden="true">503</p>

        @if ($illustration)
            <img
                class="h-auto max-h-72 max-w-full object-contain"
                src="{{ $illustration }}"
                alt="{{ $appearance['illustration_alt'] }}"
            />
        @endif

        <h1 class="max-w-2xl text-balance text-3xl font-semibold" @style($design->elementStyle('maintenance', 'title')) v-pre>
            {{ $design->commercialLabel('maintenance', 'title') }}
        </h1>

        <p class="max-w-prose wrap-anywhere" @style($design->elementStyle('maintenance', 'introduction')) v-pre>
            {{ $message }}
        </p>

        <a class="primary-button max-w-full wrap-anywhere rounded-2xl px-7 py-3" href="{{ route('shop.home.index') }}">
            @lang('shop::app.errors.go-to-home')
        </a>
    </div>
</x-shop::layouts>
