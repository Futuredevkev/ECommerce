@php($order = $reservation->order)

@component('shop::emails.layout', ['mailChannel' => $order->channel])
    <div style="margin-bottom: 34px;">
        <p style="font-weight: bold;font-size: 20px;color: #121A26;line-height: 24px;margin-bottom: 24px">
            @lang('shop::app.emails.dear', ['customer_name' => e($order->customer_full_name)]), 👋
        </p>

        <p style="font-size: 16px;color: #384860;line-height: 24px;">
            @lang('food::app.status-'.($status === 'ready' ? 'ready-'.$reservation->mode : $status))
        </p>

        <p style="font-size: 16px;color: #384860;line-height: 24px;">
            <strong>#{{ $order->increment_id }}</strong> · {{ $order->shipping_title }}
        </p>
    </div>

    <p style="font-size: 16px;line-height: 24px;margin-bottom: 40px">
        <a href="{{ app(\Webkul\Food\Fulfillment::class)->statusUrl($order) }}" style="color: #2969FF;">@lang('food::app.status-link')</a>
    </p>
@endcomponent
