@props([
    'hasHeader'  => true,
    'hasFeature' => true,
    'hasFooter'  => true,
    'storefrontArea' => null,
])

@php
    $brandOptions = app(\Webkul\Theme\Sections\Brand::class);
    $brand = $brandOptions->current();
    $palette = $brandOptions->palette($brand);
    $fonts = \Webkul\Theme\SectionAppearance::FONTS;
    $bodyFont = $fonts[$brand['font'] ?? ''] ?? null;
    $headingFont = $fonts[$brand['heading_font'] ?? ''] ?? null;
    $brandFontFiles = array_filter([
        'StorefrontBody' => bagisto_theme_storage()->url($brand['body_font_file'] ?? null),
        'StorefrontHeading' => bagisto_theme_storage()->url($brand['heading_font_file'] ?? null),
    ]);
    $bodyFont = isset($brandFontFiles['StorefrontBody']) ? 'StorefrontBody, '.($bodyFont ?? 'sans-serif') : $bodyFont;
    $headingFont = isset($brandFontFiles['StorefrontHeading']) ? 'StorefrontHeading, '.($headingFont ?? 'serif') : $headingFont;
    $googleFonts = array_intersect_key([
        'Poppins' => 'Poppins:wght@400;500;600;700;800',
        'DM Serif Display' => 'DM+Serif+Display',
    ], array_flip($brandOptions->googleFonts()));
    $googleFontsUrl = $googleFonts ? 'https://fonts.googleapis.com/css2?family='.implode('&family=', $googleFonts).'&display=swap' : null;
    $accentInk = $palette ? \Webkul\Theme\SectionAppearance::foreground($palette[0]) : null;
    $shellAccent = $accentInk === '#ffffff' ? $palette[0] : '#060c3b';
    $sectionRepository = app(\Webkul\Theme\Repositories\SectionRepository::class);
    $channel = core()->getCurrentChannel();
    $pageDesignPreview = request()->attributes->get(\Webkul\Shop\Http\Middleware\PreviewStorefrontPage::class, false);
    $designPath = \Webkul\Shop\Http\Middleware\PreviewStorefrontPage::path();
    $pageBlocks = $sectionRepository->pageBlocks($channel->id, $channel->theme ?: config('themes.shop-default'), app()->getLocale(), request()->routeIs('shop.appearance.preview_screen') ? $designPath : request()->decodedPath());
    $nativeLayout = app(\Webkul\Theme\Sections\NativeLayout::class)->current();
    $studioPath = match ($storefrontArea) {
        'not_found' => '/appearance-preview/not-found',
        'maintenance' => '/appearance-preview/maintenance',
        default => request()->routeIs('shop.appearance.preview') ? '/' : '/'.trim($designPath, '/'),
    };
    $studio = \Webkul\Theme\StudioTarget::layers($nativeLayout['studio'] ?? [], $storefrontArea, $studioPath);
    $addressable = $sectionRepository->isPreviewing() || $studio->contains('type', 'element');
    $studioGroups = $studio->reject(fn ($layer) => isset(\Webkul\Theme\Studio::TARGETS[$layer['type']]))->groupBy('parent');
    $areaAppearance = $nativeLayout[$storefrontArea.'_appearance'] ?? [];
    $areaBlocks = collect($pageBlocks->get($storefrontArea, []));
    $beforeAreaBlocks = $areaBlocks->filter(fn ($section) => ($section->options['placement_position'] ?? 'default') === 'before')->values();
    $regionAreaBlocks = $areaBlocks->filter(fn ($section) => ! in_array($section->options['placement_position'] ?? 'default', ['before', 'after'], true))->values();
    $afterAreaBlocks = $areaBlocks->filter(fn ($section) => ($section->options['placement_position'] ?? 'default') === 'after')->values();
    $nativeSlots = ['intro' => $storefrontIntro ?? null, 'related' => $storefrontRelated ?? null, 'page' => $slot];
    $pageMeta = $__env->yieldPushContent('meta');
    $canonicalUrl = app(\Webkul\Shop\Helpers\CanonicalUrl::class)->current($storefrontArea);
    $pagePreviewBridge = $pageDesignPreview ? view('shop::home.preview-bridge')->render() : '';
@endphp

<!DOCTYPE html>

<html
    lang="{{ app()->getLocale() }}"
    dir="{{ core()->getCurrentLocale()->direction }}"
>
    <head>

        {!! view_render_event('bagisto.shop.layout.head.before') !!}

        <title>{{ $title ?? '' }}</title>

        <meta charset="UTF-8">

        <meta
            http-equiv="X-UA-Compatible"
            content="IE=edge"
        >
        <meta
            http-equiv="content-language"
            content="{{ app()->getLocale() }}"
        >

        <meta
            name="viewport"
            content="width=device-width, initial-scale=1"
        >
        <meta
            name="base-url"
            content="{{ url()->to('/') }}"
        >
        <meta
            name="currency"
            content="{{ core()->getCurrentCurrency()->toJson() }}"
        >
        <meta 
            name="generator" 
            content="Bagisto"
        >

        @stack('meta')

        @if ($canonicalUrl && ! str_contains($pageMeta, 'rel="canonical"'))
            <link rel="canonical" href="{{ $canonicalUrl }}">
        @endif

        @if ($canonicalUrl && ! str_contains($pageMeta, 'property="og:title"'))
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="{{ $channel->name }}">
            <meta property="og:title" content="{{ trim(html_entity_decode((string) ($title ?? ''), ENT_QUOTES)) }}">
            <meta property="og:url" content="{{ $canonicalUrl }}">
        @endif

        <link
            rel="icon"
            sizes="16x16"
            href="{{ bagisto_theme_storage()->url($brand['favicon'] ?? null) ?? core()->getCurrentChannel()->favicon_url ?? bagisto_asset('images/favicon.ico') }}"
        />

        @bagistoVite(['src/Resources/assets/css/app.css', 'src/Resources/assets/js/app.js'])

        @if ($googleFontsUrl)
            <link
                rel="preconnect"
                href="https://fonts.googleapis.com"
                crossorigin
            />

            <link
                rel="preconnect"
                href="https://fonts.gstatic.com"
                crossorigin
            />

            <link
                rel="preload" as="style"
                href="{{ $googleFontsUrl }}"
            />

            <link
                rel="stylesheet"
                href="{{ $googleFontsUrl }}"
                media="print"
                onload="this.media='all'"
            />

            <noscript>
                <link
                    rel="stylesheet"
                    href="{{ $googleFontsUrl }}"
                />
            </noscript>
        @endif

        @if ($brandFontFiles)
            <style>
                @foreach ($brandFontFiles as $fontFamily => $fontUrl)
                    @font-face {
                        font-family: {{ $fontFamily }};
                        src: url(@json($fontUrl, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES));
                        font-display: swap;
                    }
                @endforeach
            </style>
        @endif

        @stack('styles')

        @if ($studio->isNotEmpty())
            <style>
                @keyframes studio-fade { from { opacity: 0 } }
                @keyframes studio-rise { from { translate: 0 12px } }
                .studio-stage, .studio-group { display: grid; grid-template-columns: minmax(0, 1fr); isolation: isolate; overflow: clip }
                .studio-stage [data-layer] { min-width: 0; max-width: 100%; overflow-wrap: anywhere; box-sizing: border-box; overflow: clip }
                .studio-stage :is(video,img) { max-width: 100% }
                .studio-stage [data-kind=columns] { grid-template-columns: repeat(auto-fit,minmax(min(240px,100%),1fr)) }
                .studio-stage [data-kind=space] { height: 48px }
                [data-product-grid] > * { min-width: 0 }
                {!! \Webkul\Theme\Studio::css($studio->values()->all()) !!}
            </style>
        @endif

        <style>
            {!! core()->getConfigData('general.content.custom_scripts.custom_css') !!}
        </style>

        @if(core()->getConfigData('general.content.speculation_rules.enabled'))
            <script type="speculationrules">
                @json(core()->getSpeculationRules(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            </script>
        @endif

        {!! view_render_event('bagisto.shop.layout.head.after') !!}

    </head>

    <body
        @if ($brand)
            data-design="{{ $brand['design'] ?? '' }}"
            data-brand-font="{{ $brand['font'] }}"
            data-brand-corners="{{ $brand['corners'] }}"
            data-brand-spacing="{{ $brand['spacing'] }}"
        @endif
        @style([
            '--color-navyBlue: '.$shellAccent => $palette,
            '--color-lightOrange: '.($palette[1] ?? '') => $palette,
            '--storefront-background: '.($palette[1] ?? '') => $palette,
            '--storefront-accent: '.($palette[0] ?? '') => $palette,
            '--storefront-accent-ink: '.$accentInk => $palette,
            '--font-poppins: '.$bodyFont => $bodyFont,
            '--font-dmserif: '.$headingFont => $headingFont,
        ])
    >
        {!! view_render_event('bagisto.shop.layout.body.before') !!}

        <a
            href="#main"
            class="skip-to-main-content-link"
        >
            @lang('shop::app.skip-to-content')
        </a>

        <!-- Built With Bagisto -->
        <div id="app">
            <!-- Flash Message Blade Component -->
            <x-shop::flash-group />

            <!-- Confirm Modal Blade Component -->
            <x-shop::modal.confirm />

            <!-- Page Header Blade Component -->
            @if ($hasHeader)
                @foreach ($nativeLayout['header'] as $block)
                    @if ($block === 'navigation')
                        <x-shop::layouts.header :appearance="$nativeLayout['header_appearance'] ?? []" />
                    @else
                        @include('shop::home.sections.placement', ['blocks' => $pageBlocks->get('header', [])])
                    @endif
                @endforeach
            @endif

            @if(
                core()->getConfigData('general.gdpr.settings.enabled')
                && core()->getConfigData('general.gdpr.cookie.enabled')
            )
                <x-shop::layouts.cookie />
            @endif

            {!! view_render_event('bagisto.shop.layout.content.before') !!}

            <!-- Page Content Blade Component -->
            <main
                id="main"
                @if ($storefrontArea)
                    data-storefront-area="{{ $storefrontArea }}"
                @endif
                @class(['bg-white', 'storefront-section storefront-region' => $areaAppearance])
                data-section-spacing="{{ $areaAppearance['section_spacing'] ?? 'default' }}"
                data-section-weight="{{ $areaAppearance['section_weight'] ?? 'default' }}"
                @style(\Webkul\Theme\SectionAppearance::style($areaAppearance))
            >
                @include('shop::home.studio', ['after' => false])

                @if ($beforeAreaBlocks->isNotEmpty())
                    @include('shop::home.sections.placement', ['blocks' => $beforeAreaBlocks])
                @endif

                @foreach ($nativeLayout[$storefrontArea] ?? ['page'] as $block)
                    @if ($block === 'sections')
                        @include('shop::home.sections.placement', ['blocks' => $regionAreaBlocks])
                    @elseif ($nativeSlots[$block]?->isNotEmpty())
                        @if ($pageDesignPreview)
                            <div inert>
                        @endif
                        @if ($addressable)
                            <div style="display:contents" data-studio-root="{{ $block }}">{{ $nativeSlots[$block] }}</div>
                        @else
                            {{ $nativeSlots[$block] }}
                        @endif
                        @if ($pageDesignPreview)
                            </div>
                        @endif
                    @endif
                @endforeach

                @if ($afterAreaBlocks->isNotEmpty())
                    @include('shop::home.sections.placement', ['blocks' => $afterAreaBlocks])
                @endif

                @include('shop::home.studio', ['after' => true])

                @if ($addressable && isset($storefrontAfter))
                    <div style="display:contents" data-studio-root="after">{{ $storefrontAfter }}</div>
                @else
                    {{ $storefrontAfter ?? '' }}
                @endif
            </main>

            {!! view_render_event('bagisto.shop.layout.content.after') !!}

            <x-shop::storefront.region :appearance="($hasFeature || $hasFooter) ? ($nativeLayout['footer_appearance'] ?? []) : []">
                @foreach ($nativeLayout['footer'] as $block)
                    @if ($block === 'services' && $hasFeature)
                        <x-shop::layouts.services />
                    @elseif ($block === 'sections' && $hasFooter)
                        @include('shop::home.sections.placement', ['blocks' => $pageBlocks->get('footer', [])])
                    @elseif ($block === 'footer-links' && $hasFooter)
                        <x-shop::layouts.footer />
                    @endif
                @endforeach
            </x-shop::storefront.region>
        </div>

        {!! $pagePreviewBridge !!}

        {!! view_render_event('bagisto.shop.layout.body.after') !!}

        <!-- WebMCP Tool Registration For AI Agents -->
        <x-shop::layouts.webmcp />

        @stack('scripts')

        {!! view_render_event('bagisto.shop.layout.vue-app-mount.before') !!}
        <script>
            /**
             * Mount the application as soon as the DOM is ready instead of waiting
             * for the `load` event. All `Vue` components are registered through
             * deferred `type="module"` scripts, which always finish executing
             * before `DOMContentLoaded` fires, so every component is available
             * by the time `app.mount()` runs. Mounting on `DOMContentLoaded`
             * avoids blocking the storefront behind every image/font download.
             */
            function mountApp() {
                app.mount("#app");
            }

            if (document.readyState === "loading") {
                document.addEventListener("DOMContentLoaded", mountApp);
            } else {
                mountApp();
            }
        </script>

        {!! view_render_event('bagisto.shop.layout.vue-app-mount.after') !!}

        <script type="text/javascript">
            {!! core()->getConfigData('general.content.custom_scripts.custom_javascript') !!}
        </script>
    </body>
</html>
