@props(['area'])

@php
    $design = app(\Webkul\Theme\Sections\NativeLayout::class);
    $appearance = $design->current()[$area.'_appearance'];
@endphp

<div class="m-auto grid w-full place-content-center items-center justify-items-center gap-y-2 px-4 py-32 text-center" v-pre>
    <img
        class="max-md:h-25 max-md:w-25"
        src="{{ bagisto_asset('images/thank-you.png') }}"
        alt=""
        loading="lazy"
        decoding="async"
    />

    <h2 class="text-xl wrap-anywhere max-md:text-sm">
        {{ $design->commercialLabel($area, 'empty') }}
    </h2>

    @if ($appearance['empty_intro'] !== '')
        <p class="max-w-prose wrap-anywhere text-zinc-600">
            {{ $appearance['empty_intro'] }}
        </p>
    @endif

    @if ($appearance['empty_link_url'] !== '' && $appearance['empty_link_label'] !== '')
        <a class="secondary-button mt-2 max-w-full rounded-xl px-4 py-2 wrap-anywhere" href="{{ $appearance['empty_link_url'] }}">
            {{ $appearance['empty_link_label'] }}
        </a>
    @endif
</div>
