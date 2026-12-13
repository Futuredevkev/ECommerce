@php
    $design = app(\Webkul\Theme\Sections\NativeLayout::class);
    $appearance = $design->current()['success_appearance'];
    $illustration = bagisto_theme_storage()->url($appearance['illustration']);
    $continueShopping = $appearance['label_continue_shopping'] ?: $design->commercialLabel('cart', 'continue_shopping');
@endphp

<x-shop::layouts
	:has-header="true"
	:has-feature="false"
	:has-footer="true"
    storefront-area="success"
>
    <!-- Page Title -->
    <x-slot:title>
        {{ $design->commercialLabel('success', 'thanks') }}
    </x-slot>

	<!-- Page content -->
	<div class="container storefront-page-start px-15 max-lg:px-8">
		<div class="grid place-items-center gap-y-5 max-md:gap-y-2.5">
			@if ($order)
				{{ view_render_event('bagisto.shop.checkout.success.image.before', ['order' => $order]) }}
			@endif

			<img
                @class(["max-md:h-25 max-md:w-25" => ! $illustration, "h-auto max-w-48 object-contain max-md:max-w-25" => $illustration])
                src="{{ $illustration ?? bagisto_asset('images/thank-you.png') }}"
                alt="{{ $illustration ? $appearance['illustration_alt'] : trans('shop::app.checkout.success.thanks') }}"
                loading="lazy"
                decoding="async"
			>

			@if ($order)
				{{ view_render_event('bagisto.shop.checkout.success.image.after', ['order' => $order]) }}
			@endif

			<p class="text-xl max-md:text-sm">
				@if (! $order)
					@lang('shop::app.checkout.success.order-id-info', ['order_id' => '000000'])
				@elseif (auth()->guard('customer')->user())
					@lang('shop::app.checkout.success.order-id-info', [
						'order_id' => '<a class="text-blue-700" href="'.route('shop.customers.account.orders.view', $order->id).'">'.$order->increment_id.'</a>'
					])
				@else
					@lang('shop::app.checkout.success.order-id-info', ['order_id' => $order->increment_id])
				@endif
			</p>

			<p class="wrap-anywhere font-medium md:text-2xl" @style($design->elementStyle('success', 'title')) v-pre>
				{{ $design->commercialLabel('success', 'thanks') }}
			</p>

			<p class="wrap-anywhere text-xl text-zinc-500 max-md:text-center max-md:text-xs" @style($design->elementStyle('success', 'introduction')) v-pre>
				@if (! empty($order->checkout_message))
					{!! nl2br(e($order->checkout_message)) !!}
				@else
					{{ $design->commercialLabel('success', 'intro') }}
				@endif
			</p>

			@if ($order)
				{{ view_render_event('bagisto.shop.checkout.success.continue-shopping.before', ['order' => $order]) }}
			@endif

			<a class="max-w-full" href="{{ route('shop.home.index') }}">
				<div class="max-w-full cursor-pointer rounded-2xl bg-navyBlue px-11 py-3 text-center text-base font-medium text-white max-md:rounded-lg max-md:px-6 max-md:py-1.5" @style($design->elementStyle('success', 'action'))>
					<span class="wrap-anywhere" v-pre>{{ $continueShopping }}</span>
				</div>
			</a>

			@if ($order)
				{{ view_render_event('bagisto.shop.checkout.success.continue-shopping.after', ['order' => $order]) }}
			@endif
		</div>
	</div>
</x-shop::layouts>
