<!-- SEO Meta Content -->
@push('meta')
    <meta name="title" content="{{ $page->meta_title }}" />

    <meta name="description" content="{{ $page->meta_description }}" />

    <meta name="keywords" content="{{ $page->meta_keywords }}" />
@endPush

<!-- Page Layout -->
<x-shop::layouts storefront-area="content">
    <!-- Page Title -->
    <x-slot:title>
        {{ $page->meta_title }}
    </x-slot>

    <!-- Page Content -->
    <div
        class="rich-text container storefront-page-start px-15 max-lg:px-8"
        @style(app(\Webkul\Theme\Sections\NativeLayout::class)->elementStyle('content', 'body'))
    >
        {!! $page->html_content !!}
    </div>
</x-shop::layouts>
