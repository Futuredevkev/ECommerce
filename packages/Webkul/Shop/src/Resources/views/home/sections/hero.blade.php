@php
    $colors = [
        'terracotta' => ['#843721', '#fff7e8'],
        'olive'      => ['#d8dfa8', '#222c16'],
        'ink'        => ['#212124', '#fdf8ef'],
        'sand'       => ['#f0dec4', '#392326'],
        'slate'      => ['#222b3c', '#f4f7ff'],
        'cobalt'     => ['#153c92', '#ffffff'],
        'forest'     => ['#1e4834', '#fff9e9'],
        'plum'       => ['#592852', '#fff1f5'],
    ];

    [$background, $foreground] = $colors[$hero['style']];

    $image = bagisto_theme_storage()->resizedUrl($hero['image'] ?: null, 'hero');
    $wideImage = $hero['layout'] === 'full-width-image' && $image;
    $wideMobile = $hero['layout'] === 'split-full-width-mobile' && $image;
    $split = in_array($hero['layout'], ['split', 'split-full-width-mobile'], true);
    $horizontalFocus = $hero['focus_x'] === 50 ? 'center' : $hero['focus_x'].'%';
@endphp

<section
    @class([
        'grid min-w-0 items-center',
        'gap-8 px-[clamp(1.25rem,7vw,8rem)] py-[var(--storefront-section-spacing,clamp(3rem,9vw,8rem))]' => ! $wideImage,
        'max-md:px-0 max-md:pb-0' => $wideMobile,
        'text-center' => $hero['layout'] === 'center' || $hero['layout'] === 'full-width-image',
        'md:grid-cols-2' => $split && $image,
        'border-s-[clamp(0.5rem,3vw,3rem)] border-current' => $split && ! $image,
        'justify-items-start border-y-8 border-double border-current' => $hero['layout'] === 'stack',
    ])
    style="background-color: var(--section-background, {{ $background }}); color: var(--section-foreground, {{ $foreground }})"
>
    <div @class([
        'min-w-0 [overflow-wrap:anywhere]',
        'mx-auto max-w-5xl px-5 py-[var(--storefront-section-spacing,clamp(2rem,5vw,5rem))]' => $wideImage,
        'max-md:px-[clamp(1.25rem,7vw,8rem)]' => $wideMobile,
    ])>
        @if ($hero['title'])
            <h2
                class="font-dmserif text-[clamp(2.25rem,6vw,5rem)] leading-tight"
                @style(\Webkul\Theme\SectionAppearance::elementStyle($hero['title_appearance']))
            >{{ $hero['title'] }}</h2>
        @endif

        @if ($hero['description'])
            <p
                class="mt-4 whitespace-pre-line text-lg"
                @style(\Webkul\Theme\SectionAppearance::elementStyle($hero['description_appearance']))
            >{{ $hero['description'] }}</p>
        @endif

        @if ($hero['link_label'])
            <a
                class="mt-6 inline-block rounded-lg border border-current px-6 py-3 font-semibold"
                href="{{ $hero['link'] ?: route('shop.search.index') }}"
                @style(\Webkul\Theme\SectionAppearance::elementStyle($hero['link_appearance']))
            >
                {{ $hero['link_label'] }}
            </a>
        @endif
    </div>

    @if ($image)
        <img
            @class([
                'block w-full object-cover',
                'mx-auto aspect-[16/10] rounded-lg' => ! $wideImage,
                'h-[clamp(15rem,46vw,37rem)]' => $wideImage,
                'max-md:rounded-none' => $wideMobile,
            ])
            style="object-position: {{ $horizontalFocus }} {{ $hero['focus'] }}%"
            src="{{ $image }}"
            alt="{{ $hero['alt'] }}"
        />
    @endif
</section>
