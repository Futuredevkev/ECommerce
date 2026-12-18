@php
    $account = trans('shop::app.layouts.my-account');
    $orders = trans('shop::app.layouts.orders');
    $rma = trans('shop::app.layouts.rma');

    $pages = [
        trans('admin::storefront.area-catalog') => [
            'search' => trans('shop::app.components.layouts.header.desktop.bottom.search'),
            'compare' => trans('shop::app.compare.title'),
            'contact-us' => trans('shop::app.components.layouts.footer.contact-us'),
        ],
        trans('admin::storefront.area-checkout') => [
            'checkout/cart' => trans('shop::app.checkout.cart.mini-cart.empty-cart'),
            'checkout/cart/items' => trans('shop::app.checkout.cart.mini-cart.shopping-cart'),
            'checkout/cart/modifiers' => trans('food::app.edit-extras'),
            'checkout/onepage' => trans('admin::storefront.area-checkout'),
            'checkout/onepage/success' => trans('shop::app.checkout.success.thanks'),
        ],
        $account => [
            'customer/login' => trans('shop::app.customers.login-form.page-title'),
            'customer/register' => trans('shop::app.customers.signup-form.button-title'),
            'customer/forgot-password' => trans('shop::app.customers.forgot-password.title'),
            'customer/reset-password' => trans('shop::app.customers.reset-password.title'),
            'customer/account' => $account,
            'customer/account/profile' => trans('shop::app.layouts.profile'),
            'customer/account/profile/edit' => trans('shop::app.customers.account.profile.edit.edit-profile'),
            'customer/account/wishlist' => trans('shop::app.layouts.wishlist'),
            'customer/account/downloadable-products' => trans('shop::app.layouts.downloadable-products'),
            'customer/account/reviews' => trans('shop::app.layouts.reviews'),
            'customer/account/addresses' => trans('shop::app.customers.account.addresses.index.title'),
            'customer/account/addresses/empty' => trans('shop::app.customers.account.addresses.index.empty-address'),
            'customer/account/addresses/create' => trans('shop::app.customers.account.addresses.create.add-address'),
            'customer/account/addresses/edit' => trans('shop::app.customers.account.addresses.edit.edit'),
            'customer/account/gdpr' => trans('shop::app.layouts.gdpr-request'),
            'customer/account/your-cookie-consent-preferences' => trans('shop::app.components.layouts.cookie.consent.your-cookie-consent-preferences'),
        ],
        $orders => [
            'customer/account/orders' => $orders,
            'customer/account/orders/view' => $orders.' · '.trans('shop::app.customers.account.orders.action-view'),
            'customer/account/rma' => $rma,
            'customer/account/rma/create' => $rma.' · '.trans('shop::app.rma.customer-rma-index.create'),
            'customer/account/rma/view' => $rma.' · '.trans('shop::app.rma.customer-rma-index.view'),
            'customer/account/orders/withdraw' => $account.' · '.trans('shop::app.eu-withdrawal.form.page-title'),
            'customer/account/withdrawals' => $account.' · '.trans('shop::app.eu-withdrawal.confirmation.page-title'),
            'withdraw' => trans('shop::app.eu-withdrawal.lookup.page-title'),
            'withdraw/create' => trans('shop::app.eu-withdrawal.form.page-title'),
            'withdraw/confirmation' => trans('shop::app.eu-withdrawal.confirmation.page-title'),
        ],
    ];
@endphp

@foreach ($pages as $group => $options)
    <optgroup label="{{ $group }}">
        @foreach ($options as $path => $title)
            <option value="/{{ $path }}">{{ $title }}</option>
        @endforeach
    </optgroup>
@endforeach

<optgroup label="@lang('admin::storefront.area-content')">
    @foreach ($cmsPaths as $slug)
        <option v-pre value="/page/{{ $slug }}">{{ str($slug)->headline() }}</option>
    @endforeach
</optgroup>

<optgroup label="@lang('admin::storefront.preview')">
    <option value="/appearance-preview/not-found">@lang('shop::app.errors.404.title')</option>
    <option value="/appearance-preview/maintenance">@lang('shop::app.errors.503.title')</option>
</optgroup>
