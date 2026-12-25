@php
    $channel = core()->getCurrentChannel();
@endphp

<!-- SEO Meta Content -->
@push ('meta')
    <meta
        name="title"
        content="{{ $channel->home_seo['meta_title'] ?? '' }}"
    />

    <meta
        name="description"
        content="{{ $channel->home_seo['meta_description'] ?? '' }}"
    />

    <meta
        name="keywords"
        content="{{ $channel->home_seo['meta_keywords'] ?? '' }}"
    />

    <meta
        property="og:description"
        content="{{ $channel->home_seo['meta_description'] ?? '' }}"
    />
@endPush

@push ('scripts')
    @if (! empty($categories))
        <script>
            localStorage.setItem('categories:{{ $channel->code }}:{{ app()->getLocale() }}', JSON.stringify(@json($categories)));
        </script>
    @endif
@endPush

<x-shop::layouts>
    <!-- Page Title -->
    <x-slot:title>
        {{ $channel->home_seo['meta_title'] ?? '' }}
    </x-slot>

    @unless ($sections->contains(fn ($section) => str_contains($section->options['html'] ?? '', '<h1')))
        <h1 class="sr-only" v-pre>{{ ($channel->home_seo['meta_title'] ?? '') ?: $channel->name }}</h1>
    @endunless

    <!-- Storefront Sections -->
    @foreach ($sections as $section)
        @continue($section->getTypeInstance()?->rendersInLayout())

        @php
            $data = $section->options;

            $marks = ($preview ?? false) && $section->exists;
        @endphp

        @continue(in_array($section->type, \Webkul\Theme\SectionPlacement::TYPES, true) && ($data['placement'] ?? 'home') !== 'home')

        @if ($marks)
            <div
                data-section-id="{{ $section->id }}"
                data-section-name="{{ $section->name }}"
            >
        @endif

        @include('shop::home.sections.block', ['data' => (array) $data])

        @if ($marks)
            </div>
        @endif
    @endforeach

    @if ($preview ?? false)
        @include('shop::home.preview-bridge')
    @endif
</x-shop::layouts>
