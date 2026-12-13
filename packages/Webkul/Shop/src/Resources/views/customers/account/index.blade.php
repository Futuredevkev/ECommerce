<x-shop::layouts.account>
    <!-- Page Title -->
    <x-slot:title>
        @lang('shop::app.layouts.my-account')
    </x-slot>

    <!-- Breadcrumbs -->
    @if ((core()->getConfigData('general.general.breadcrumbs.shop')))
        @section('breadcrumbs')
            <x-shop::breadcrumbs name="account" />
        @endSection
    @endif

    @php($welcome = app(\Webkul\Theme\Sections\NativeLayout::class)->current()['account_appearance']['welcome_intro'])

    @if ($welcome !== '')
        <p class="mx-4 mb-5 max-w-prose text-base wrap-anywhere" v-pre>{{ $welcome }}</p>
    @endif

    <div class="mx-4">
        <x-shop::layouts.account.navigation />
    </div>

    <span class="mb-5 mt-2 w-full border-t border-zinc-300 md:hidden"></span>

    <!--Customers logout-->
    @if (
        auth()->guard('customer')->check()
        && ! request()->attributes->get(\Webkul\Shop\Http\Middleware\PreviewStorefrontPage::class)
    )
        <div class="mx-4 min-w-0 flex-auto">
            <div class="mx-auto w-100 max-w-full rounded-lg border border-navyBlue py-2.5 text-center max-sm:w-full max-sm:py-1.5">
                <x-shop::form
                    method="DELETE"
                    action="{{ route('shop.customer.session.destroy') }}"
                    id="customerLogout"
                />

                <a
                    class="flex items-center justify-center gap-1.5 text-base hover:bg-gray-100"
                    href="{{ route('shop.customer.session.destroy') }}"
                    onclick="event.preventDefault(); document.getElementById('customerLogout').submit();"
                >
                    @lang('shop::app.components.layouts.header.desktop.bottom.logout')
                </a>
            </div>
        </div>
    @endif

</x-shop::layouts.account>
