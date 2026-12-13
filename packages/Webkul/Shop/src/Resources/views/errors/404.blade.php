@php($design = app(\Webkul\Theme\Sections\NativeLayout::class))

<x-shop::layouts storefront-area="not_found">
    <x-slot:title>
        {{ $design->commercialLabel('not_found', 'title') }}
    </x-slot>

    <div class="container storefront-page-start grid justify-items-center gap-4 px-15 pb-8 text-center max-lg:px-8 max-sm:px-4">
        <p class="text-4xl font-semibold text-navyBlue max-sm:text-3xl" aria-hidden="true">
            404
        </p>

        <h1
            class="max-w-2xl text-balance text-3xl font-semibold max-md:text-xl"
            @style($design->elementStyle('not_found', 'title'))
            v-pre
        >
            {{ $design->commercialLabel('not_found', 'title') }}
        </h1>

        <p
            class="max-w-xl wrap-anywhere text-base"
            @style($design->elementStyle('not_found', 'introduction'))
            v-pre
        >
            {{ $design->commercialLabel('not_found', 'intro') }}
        </p>

        <a
            href="{{ route('shop.home.index') }}"
            class="primary-button max-w-full wrap-anywhere rounded-2xl px-7 py-3"
            @style($design->elementStyle('not_found', 'action'))
            v-pre
        >
            {{ $design->commercialLabel('not_found', 'home') }}
        </a>
    </div>
</x-shop::layouts>
