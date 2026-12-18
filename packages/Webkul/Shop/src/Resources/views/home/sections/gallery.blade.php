<div class="grid grid-cols-2 gap-3 px-4 py-5 sm:gap-4 sm:px-5 sm:py-8 lg:grid-cols-3">
    @foreach (($images['images'] ?? []) as $slide)
        @php
            $sample = $slide['sample'] ?? null;
            $example = ! $section->exists && is_string($sample) && isset(\Webkul\Theme\StorefrontTemplates::DESIGNS[$sample]);
            $image = $example ? ['url' => asset('themes/shop/designs/'.$sample.'.webp')] : bagisto_theme_storage()->imageUrls($slide['image'] ?? null);
            $position = \Webkul\Theme\SectionAppearance::imagePosition($slide);
            $preserved = (! $example && $image && $position) ? bagisto_theme_storage()->resizedUrl($slide['image'], 'hero') : null;
        @endphp

        @continue(! $image)

        <figure class="min-w-0 only:col-span-full">
            @if (! empty($slide['link']))
                <a href="{{ $slide['link'] }}">
            @endif

            <img
                class="aspect-[4/3] w-full rounded-lg object-cover"
                src="{{ $preserved ?? $image['url'] }}"
                @if (! $preserved && ! $example)
                    srcset="{{ $image['srcset']['small'] }} 320w, {{ $image['srcset']['medium'] }} 600w, {{ $image['srcset']['large'] }} 1200w"
                @endif
                @style(['object-position: '.$position => $position])
                sizes="(min-width: 1024px) 33vw, 50vw"
                alt="{{ $slide['alt'] ?? $slide['title'] ?? '' }}"
                loading="lazy"
            />

            @if (! empty($slide['link']))
                </a>
            @endif

            @if (! empty($slide['title']))
                <figcaption class="mt-2 font-medium wrap-anywhere">{{ $slide['title'] }}</figcaption>
            @endif
        </figure>
    @endforeach
</div>
