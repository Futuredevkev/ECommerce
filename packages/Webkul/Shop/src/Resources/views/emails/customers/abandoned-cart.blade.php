@component('shop::emails.layout')
    <div style="margin-bottom: 24px;">
        <p style="font-weight: bold;font-size: 20px;color: #121A26;line-height: 24px;margin-bottom: 24px">
            @lang('shop::app.emails.dear', ['customer_name' => $cart->customer->name])
        </p>

        <p style="font-size: 16px;color: #384860;line-height: 24px;">
            @lang('shop::app.emails.customers.abandoned-cart.greeting')
        </p>
    </div>

    <ul style="font-size: 16px;color: #384860;line-height: 28px;margin-bottom: 32px;padding-inline-start: 20px;">
        @foreach ($cart->items as $item)
            <li>{{ $item->quantity }} × {{ $item->name }}</li>
        @endforeach
    </ul>

    <p style="margin-bottom: 40px">
        <a
            href="{{ core()->getTrustedRoute('shop.checkout.cart.index') }}"
            style="display: inline-block;padding: 16px 45px;border-radius: 2px;background: #060C3B;color: #FFFFFF;text-decoration: none;font-weight: 700;"
        >
            @lang('shop::app.emails.customers.abandoned-cart.view-cart')
        </a>
    </p>

    @if ($unsubscribeToken)
        <p style="font-size: 14px;">
            <a href="{{ core()->getTrustedRoute('shop.subscription.destroy', $unsubscribeToken) }}" style="color: #384860;">
                @lang('shop::app.emails.customers.subscribed.unsubscribe')
            </a>
        </p>
    @endif
@endcomponent
