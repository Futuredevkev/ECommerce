@foreach ($blocks as $section)
    @php
        $data = $section->options ?? [];
        $catalogQuery = $sectionRepository->isPreviewing() ? [
            \Webkul\Shop\Http\Middleware\PreviewImageTheme::PARAMETER => $section->theme_code,
            \Webkul\Shop\Http\Middleware\PreviewChannel::PARAMETER => core()->getCurrentChannelCode(),
            \Webkul\Shop\Http\Middleware\PreviewChannel::LOCALE_PARAMETER => app()->getLocale(),
        ] : [];
    @endphp

    @if ($sectionRepository->isPreviewing() && $section->exists)
        <div data-section-id="{{ $section->id }}" data-section-name="{{ $section->name }}">
            @include('shop::home.sections.block')
        </div>
    @else
        @include('shop::home.sections.block')
    @endif
@endforeach
