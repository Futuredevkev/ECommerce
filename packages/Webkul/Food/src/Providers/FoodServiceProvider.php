<?php

namespace Webkul\Food\Providers;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Webkul\Core\Contracts\Channel;
use Webkul\Core\Http\Middleware\PreventRequestsDuringMaintenance;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Food\Fulfillment;
use Webkul\Food\Http\Controllers\CartModifierController;
use Webkul\Food\Http\Controllers\DishChoicesController;
use Webkul\Food\Http\Controllers\KitchenController;
use Webkul\Food\Http\Controllers\KitchenTicketController;
use Webkul\Food\Http\Controllers\MealHoldController;
use Webkul\Food\Http\Controllers\MealReportController;
use Webkul\Food\Http\Controllers\MealStatusController;
use Webkul\Food\Http\Controllers\MealTrackingController;
use Webkul\Food\Http\Controllers\ModifierGroupController;
use Webkul\Food\Http\Middleware\ProtectReservedCart;
use Webkul\Food\Listeners\OrderFulfillment;
use Webkul\Food\Modifiers;
use Webkul\Food\Repositories\DishScheduleRepository;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Food\ReservedCheckout;
use Webkul\Food\SystemHealth\MealServiceCheck;
use Webkul\Payment\Contracts\CheckoutReservations;
use Webkul\Theme\ViewRenderEventManager;

class FoodServiceProvider extends ServiceProvider
{
    /**
     * Register the optional carrier and its channel settings.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/carriers.php', 'carriers');
        $this->mergeConfigFrom(__DIR__.'/../Config/system.php', 'core');
        $this->mergeConfigFrom(__DIR__.'/../Config/acl.php', 'acl');
        $this->mergeConfigFrom(__DIR__.'/../Config/product-types.php', 'product_types');
        $this->mergeConfigFrom(__DIR__.'/../Config/menu.php', 'menu.admin');
        $this->mergeConfigFrom(__DIR__.'/../Config/notification-types.php', 'notification_types');
        $this->mergeConfigFrom(__DIR__.'/../Config/product-import-columns.php', 'product_import_columns');

        $this->app->bind(CheckoutReservations::class, ReservedCheckout::class);
    }

    /**
     * Connect the module to shipping, payments and order persistence.
     */
    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'food');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'food');
        config(['system_health.checks' => config('system_health.checks', []) + ['food.service_incomplete' => MealServiceCheck::class]]);
        $this->app->booted(fn () => $router->pushMiddlewareToGroup('shop', ProtectReservedCart::class));

        Route::get(config('app.admin_url').'/sales/kitchen', KitchenController::class)
            ->middleware(['web', 'admin'])
            ->name('admin.sales.kitchen.index');

        Route::get(config('app.admin_url').'/sales/kitchen/report', MealReportController::class)
            ->middleware(['web', 'admin'])
            ->name('admin.sales.kitchen.report');

        Route::get(config('app.admin_url').'/sales/kitchen/{orderId}/ticket', KitchenTicketController::class)
            ->middleware(['web', 'admin'])
            ->whereNumber('orderId')
            ->name('admin.sales.kitchen.ticket');

        Route::get('meal-status/{orderId}', MealTrackingController::class)
            ->middleware(['web', 'shop', PreventRequestsDuringMaintenance::class, 'signed:relative'])
            ->whereNumber('orderId')
            ->name('shop.meal_status');

        Route::post(config('app.admin_url').'/sales/orders/{orderId}/meal-status', MealStatusController::class)
            ->middleware(['web', 'admin'])
            ->whereNumber('orderId')
            ->name('admin.sales.orders.meal_status');

        Route::get(config('app.admin_url').'/sales/orders/create/{cartId}/dishes/{productId}', DishChoicesController::class)
            ->middleware(['web', 'admin'])
            ->whereNumber('cartId')
            ->name('admin.sales.orders.dish_choices');

        Route::post(config('app.admin_url').'/sales/orders/{orderId}/meal-hold', MealHoldController::class)
            ->middleware(['web', 'admin'])
            ->whereNumber('orderId')
            ->name('admin.sales.orders.meal_hold');

        Route::middleware(['web', 'admin'])
            ->prefix(config('app.admin_url').'/catalog/food-modifiers')
            ->controller(ModifierGroupController::class)
            ->group(function () {
                Route::get('', 'index')->name('admin.catalog.food_modifiers.index');
                Route::post('', 'store')->name('admin.catalog.food_modifiers.store');
                Route::get('search', 'search')->name('admin.catalog.food_modifiers.search');
                Route::delete('{id}', 'destroy')->whereNumber('id')->name('admin.catalog.food_modifiers.delete');
                Route::post('ingredients', 'saveIngredient')->name('admin.catalog.food_modifiers.ingredients');
            });

        Route::middleware(['web', 'shop', PreventRequestsDuringMaintenance::class])
            ->prefix('checkout/cart/modifiers/{itemId}')
            ->where(['itemId' => '[0-9]+'])
            ->controller(CartModifierController::class)
            ->group(function () {
                Route::get('', 'edit')->name('shop.checkout.food_modifiers.edit');
                Route::put('', 'update')->block()->name('shop.checkout.food_modifiers.update');
            });

        View::composer('food::admin.dish-schedule', function ($view) {
            $id = $view->getData()['product']->id;
            $schedules = app(DishScheduleRepository::class);
            $windows = $schedules->forDishes([$id])->get($id)?->windows ?? [];

            $view->with('windows', array_map(fn ($day) => $schedules->ranges($windows, $day), array_combine(range(1, 7), range(1, 7))));
        });

        Event::listen('bagisto.admin.catalog.product.edit.form.price.after', function (ViewRenderEventManager $view) {
            $product = $view->getParam('product');

            if (
                $product->type === 'dish'
                && bouncer()->hasPermission('catalog.food_modifiers')
            ) {
                $view->addTemplate('food::admin.dish-options', [
                    'product' => $product,
                    'selected' => old('dish_options.editing') ? old('dish_options.groups', []) : app(ModifierGroupRepository::class)->forDish($product->id)->pluck('id')->all(),
                ]);
            }
        });

        Event::listen('bagisto.shop.products.short_description.after', function (ViewRenderEventManager $view) {
            $product = $view->getParam('product');

            if ($product->type === 'dish' && app(Fulfillment::class)->enabled(core()->getCurrentChannelCode())) {
                $view->addTemplate('food::shop.choices', ['groups' => app(Modifiers::class)->forDisplay($product->id)]);
            }
        });

        Event::listen('bagisto.admin.sales.order.left_component.before', function (ViewRenderEventManager $view) {
            $order = $view->getParam('order');

            if (app(Fulfillment::class)->selection($order->shipping_method)) {
                $view->addTemplate('food::admin.order-fulfillment', [
                    'reservation' => app(MealReservationRepository::class)->findOneWhere(['order_id' => $order->id]),
                ]);
            }
        });

        Event::listen('bagisto.shop.customers.account.orders.view.before', function (ViewRenderEventManager $view) {
            $order = $view->getParam('order');

            if ($reservation = app(MealReservationRepository::class)->findOneWhere(['order_id' => $order->id])) {
                $view->addTemplate('food::shop.progress', compact('order', 'reservation'));
            }
        });

        Event::listen('bagisto.shop.checkout.success.continue-shopping.before', function (ViewRenderEventManager $view) {
            $order = $view->getParam('order');

            if ($order && app(Fulfillment::class)->selection($order->shipping_method)) {
                $view->addTemplate('food::shop.status-link', compact('order'));
            }
        });

        Event::listen('bagisto.admin.sales.order.create.product_options.after', fn (ViewRenderEventManager $view) => $view->addTemplate('food::admin.order-dish'));

        foreach (['cart.item.listing', 'onepage.shipping_methods'] as $place) {
            Event::listen("bagisto.shop.checkout.{$place}.before", function (ViewRenderEventManager $view) {
                if (app(Fulfillment::class)->mixesCatalog(core()->getCurrentChannelCode())) {
                    $view->addTemplate('food::shop.mixed-cart');
                }
            });
        }

        Event::listen('core.channel.create.after', fn (Channel $channel) => app(MealReservationRepository::class)->openAgenda($channel->id));

        Event::listen('core.channel.profiles.changed', function (Channel $channel, array $previous) {
            $industries = $channel->catalog_industries;
            $active = in_array('food', $industries, true);

            if (! $active && ! in_array('food', $previous, true)) {
                return;
            }

            app(CoreConfigRepository::class)->create([
                'channel' => $channel->code,
                'sales' => ['carriers' => ['meal' => [
                    'active' => (int) $active,
                    'mixed' => (int) ($active && count($industries) > 1),
                ]]],
            ]);
        });

        Event::listen('checkout.shipping.carriers', function ($cart, array $carriers) {
            if ($cart->channel && app(Fulfillment::class)->serves($cart->channel->code, $cart->items)) {
                return array_intersect_key($carriers, ['meal' => true]);
            }
        });

        Event::listen('checkout.payment.allowed', function ($cart, string $method) {
            if (
                $cart?->channel
                && $cart->haveStockableItems()
                && app(Fulfillment::class)->serves($cart->channel->code, $cart->items)
                && ! app(Fulfillment::class)->allowsPayment($method, $cart->channel->code, $cart->shipping_method)
            ) {
                return false;
            }
        });

        Event::listen('checkout.order.save.before', OrderFulfillment::class.'@beforeOrder');
        Event::listen('checkout.order.save.after', OrderFulfillment::class.'@afterOrder');
        Event::listen('sales.order.cancel.after', OrderFulfillment::class.'@afterCancellation');
        Event::listen('sales.refund.save.after', OrderFulfillment::class.'@afterRefund');
        Event::listen('checkout.cart.validate.items.after', OrderFulfillment::class.'@refreshQuote');
    }
}
