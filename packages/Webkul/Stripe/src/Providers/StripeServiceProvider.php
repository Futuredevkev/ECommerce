<?php

namespace Webkul\Stripe\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\Checkout\Facades\Cart;
use Webkul\Payment\Contracts\CheckoutReservations;
use Webkul\Stripe\Payment\MealCheckout;
use Webkul\Stripe\Payment\Stripe;

class StripeServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->registerConfig();
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'stripe');

        Event::listen('food.checkout.payment.supports_reservation', function (string $method, string $channel, ?string $shippingMethod) {
            if (
                $method !== 'stripe'
                || ! app(Stripe::class)->hasReservationSupport()
            ) {
                return null;
            }

            $startsAt = app(CheckoutReservations::class)->startsAt($shippingMethod);

            return app(Stripe::class)->supportsReservation($channel)
                && (! $startsAt || $startsAt > now()->addMinutes(MealCheckout::SESSION_MINUTES)->timestamp);
        });

        Event::listen('food.checkout.payment.resume', function (string $method, $cart) {
            if (
                $method === 'stripe'
                && app(Stripe::class)->hasReservationSupport()
            ) {
                return app(Stripe::class)->reservedRedirectUrl($cart->id, $cart->is_buy_now ? Cart::buyNowToken($cart->id) : null);
            }
        });

        Event::listen('food.checkout.payment.close', function (string $method, $order) {
            if ($method === 'stripe') {
                app(MealCheckout::class)->close($order);
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(function () {
                if (app(Stripe::class)->hasReservationSupport()) {
                    app(MealCheckout::class)->reconcile();
                }
            })
                ->name('stripe:reconcile-meal-checkouts')
                ->everyMinute()
                ->withoutOverlapping(5);
        });
    }

    /**
     * Merge the payment method configuration with the admin panel.
     */
    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/payment-methods.php', 'payment_methods'
        );
    }
}
