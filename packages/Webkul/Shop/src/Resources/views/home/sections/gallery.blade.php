<div class="grid gap-4 px-5 py-8 sm:grid-cols-2 lg:grid-cols-3">
    @foreach (($images['images'] ?? []) as $slide)
        @php
            $image = bagisto_theme_storage()->imageUrls($slide['image'] ?? null);
            $position = \Webkul\Theme\SectionAppearance::imagePosition($slide);
            $preserved = ($image && $position) ? bagisto_theme_storage()->resizedUrl($slide['image'], 'hero') : null;
        @endphp

        @continue(! $image)

        <figure class="min-w-0">
            @if (! empty($slide['link']))
                <a href="{{ $slide['link'] }}">
            @endif

            <img
                class="aspect-[4/3] w-full rounded-lg object-cover"
                src="{{ $preserved ?? $image['url'] }}"
                @if (! $preserved)
                    srcset="{{ $image['srcset']['small'] }} 320w, {{ $image['srcset']['medium'] }} 600w, {{ $image['srcset']['large'] }} 1200w"
                @endif
                @style(['object-position: '.$position => $position])
                sizes="(min-width: 1024px) 33vw, (min-width: 525px) 50vw, 100vw"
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
