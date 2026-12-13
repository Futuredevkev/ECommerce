@php
    $design = app(\Webkul\Theme\Sections\NativeLayout::class);
@endphp

<x-shop::layouts storefront-area="account">
    <x-slot:title>
        @lang('shop::app.eu-withdrawal.confirmation.page-title')
    </x-slot>

    <div class="container storefront-page-start mx-auto max-w-3xl px-5 pb-8 max-md:px-4">
        <div @style($design->accountScreenSurfaceStyle('withdrawal'))>
            @include('shop::customers.account.eu-withdrawals.receipt', ['withdrawal' => $withdrawal, 'isGuest' => true])
        </div>
    </div>
</x-shop::layouts>
