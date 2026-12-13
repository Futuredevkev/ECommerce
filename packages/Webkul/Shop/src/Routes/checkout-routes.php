<?php

use Illuminate\Support\Facades\Route;
use Webkul\Shop\Http\Controllers\CartController;
use Webkul\Shop\Http\Controllers\OnepageController;
use Webkul\Shop\Http\Middleware\PreviewStorefrontPage;

/**
 * Cart routes.
 */
Route::controller(CartController::class)->prefix('checkout/cart')->group(function () {
    Route::get('', 'index')->name('shop.checkout.cart.index')->middleware(PreviewStorefrontPage::class);
});

Route::controller(OnepageController::class)->prefix('checkout/onepage')->group(function () {
    Route::get('', 'index')->name('shop.checkout.onepage.index')->middleware(PreviewStorefrontPage::class);

    Route::get('success', 'success')->name('shop.checkout.onepage.success')->middleware(PreviewStorefrontPage::class);
});
