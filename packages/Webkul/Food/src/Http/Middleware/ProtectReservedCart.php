<?php

namespace Webkul\Food\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Webkul\Checkout\Contracts\Cart as CartContract;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Food\Fulfillment;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Shop\Http\Resources\CartResource;

class ProtectReservedCart
{
    /**
     * Keep edits and final checkout from racing a hosted payment for the same cart.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (
            ($request->isMethodSafe() && ! $request->routeIs('shop.api.checkout.cart.index'))
            || ! $request->routeIs(
                'shop.api.checkout.cart.*',
                'shop.checkout.onepage.*',
                'shop.checkout.food_modifiers.*',
                'shop.api.customers.account.wishlist.move_to_cart',
            )
            || ! ($cart = Cart::getCart())
            || ! ($cart->shipping_method && app(Fulfillment::class)->selection($cart->shipping_method))
        ) {
            return $next($request);
        }

        return app(CartRepository::class)->withLockedPaymentCart($cart->id, function (?CartContract $locked) use ($request, $next) {
            if (! $locked || (! $locked->is_active && ! $locked->is_buy_now)) {
                return response()->json(['message' => trans('food::app.unavailable')], 409);
            }

            $reservation = app(MealReservationRepository::class)->forCart($locked->id);

            if ($reservation?->status !== 'awaiting') {
                Cart::refreshCart();

                return $next($request);
            }

            if ($request->routeIs('shop.api.checkout.cart.index')) {
                return new CartResource($locked);
            }

            if ($request->routeIs('shop.checkout.onepage.orders.store')) {
                $method = app(OrderRepository::class)->findOrFail($reservation->order_id)->payment->method;
                $url = event('food.checkout.payment.resume', [$method, $locked], true);

                if ($url) {
                    return response()->json(['data' => ['redirect' => true, 'redirect_url' => $url]]);
                }
            }

            return response()->json(['message' => trans('food::app.payment-in-progress')], 409);
        });
    }
}
