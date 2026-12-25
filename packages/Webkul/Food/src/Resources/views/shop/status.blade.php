<x-shop::layouts
    :has-header="true"
    :has-feature="false"
    :has-footer="true"
>
    <x-slot:title>#{{ $order->increment_id }}</x-slot>

    @push('meta')
        <meta name="robots" content="noindex" />
        <meta name="referrer" content="no-referrer" />
    @endpush

    <div class="container mx-auto max-w-xl px-6 py-12">
        @include('food::shop.progress')
    </div>
</x-shop::layouts>
