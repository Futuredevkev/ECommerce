<?php

namespace Webkul\Stripe\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\Checkout\Facades\Cart;
use Webkul\Food\Fulfillment;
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
            if ($method !== 'stripe') {
                return null;
            }

            $selection = app(Fulfillment::class)->selection($shippingMethod);

            return app(Stripe::class)->supportsReservation($channel)
                && (! $selection || $selection[1] > now()->addMinutes(MealCheckout::SESSION_MINUTES)->timestamp);
        });

        Event::listen('food.checkout.payment.resume', function (string $method, $cart) {
            if ($method === 'stripe') {
                return app(Stripe::class)->reservedRedirectUrl($cart->id, $cart->is_buy_now ? Cart::buyNowToken($cart->id) : null);
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(MealCheckout::class)->reconcile())
                ->name('stripe:reconcile-meal-checkouts')
                ->everyMinute()
                ->withoutOverlapping(5);
        });
    }

    /**
     * Merge the stripe connect's configuration with the admin panel
     */
    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/payment-methods.php', 'payment_methods'
        );
    }
}
