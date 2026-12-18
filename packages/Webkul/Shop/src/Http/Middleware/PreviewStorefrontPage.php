<?php

namespace Webkul\Shop\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;
use Webkul\Core\Http\Middleware\SecureHeaders;
use Webkul\ImageCache\TemplateRegistry;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\Sections\Brand;
use Webkul\Theme\Sections\NativeLayout;
use Webkul\Theme\StorefrontTemplates;

class PreviewStorefrontPage
{
    /**
     * Screens whose live routes require private records or a populated cart.
     */
    public const SCREENS = [
        'customer/reset-password' => 'customers.reset-password',
        'customer/account/orders/view' => 'customers.account.orders.view',
        'customer/account/rma/create' => 'customers.account.rma.create',
        'customer/account/rma/view' => 'customers.account.rma.view',
        'customer/account/orders/withdraw' => 'customers.account.eu-withdrawals.form',
        'customer/account/withdrawals' => 'customers.account.eu-withdrawals.confirmation',
        'withdraw/create' => 'eu-withdrawals.form',
        'withdraw/confirmation' => 'eu-withdrawals.confirmation',
        'checkout/cart/items' => 'checkout.cart.index',
        'checkout/cart/modifiers' => 'food::shop.edit',
        'checkout/onepage' => 'checkout.onepage.index',
        'customer/account/profile' => 'customers.account.profile.index',
        'customer/account/profile/edit' => 'customers.account.profile.edit',
        'customer/account/orders' => 'customers.account.orders.index',
        'customer/account/wishlist' => 'customers.account.wishlist.index',
        'customer/account/downloadable-products' => 'customers.account.downloadable-products.index',
        'customer/account/reviews' => 'customers.account.reviews.index',
        'customer/account/rma' => 'customers.account.rma.index',
        'customer/account/gdpr' => 'customers.account.gdpr.index',
        'customer/account/your-cookie-consent-preferences' => 'components.layouts.cookie.consent',
    ];

    /**
     * Share the live page scope between populated and empty preview states.
     */
    public const PREVIEW_PATHS = [
        'checkout/cart/items' => 'checkout/cart',
        'customer/account/addresses/empty' => 'customer/account/addresses',
    ];

    /**
     * Match customer-specific URLs to a reusable screen without storing identifiers or tokens.
     */
    public static function path(): string
    {
        return match (request()->route()?->getName()) {
            'shop.appearance.preview_screen' => self::PREVIEW_PATHS[request()->route('screen')] ?? request()->route('screen'),
            'shop.appearance.preview_addresses_empty' => self::PREVIEW_PATHS[request()->decodedPath()],
            'shop.checkout.food_modifiers.edit' => 'checkout/cart/modifiers',
            'shop.customers.reset_password.create' => 'customer/reset-password',
            'shop.customers.account.orders.view' => 'customer/account/orders/view',
            'shop.customers.account.addresses.edit' => 'customer/account/addresses/edit',
            'shop.customers.account.rma.view' => 'customer/account/rma/view',
            'shop.customers.account.eu_withdrawal.create' => 'customer/account/orders/withdraw',
            'shop.customers.account.eu_withdrawal.show' => 'customer/account/withdrawals',
            'shop.eu_withdrawal.guest.create' => 'withdraw/create',
            'shop.eu_withdrawal.guest.confirmation' => 'withdraw/confirmation',
            default => request()->decodedPath(),
        };
    }

    /**
     * Carry the authorized page's channel, locale and theme into its catalog requests.
     */
    public static function catalogQuery(): array
    {
        if (! request()->attributes->get(SectionRepository::PREVIEWING)) {
            return [];
        }

        return [
            PreviewChannel::PARAMETER => core()->getCurrentChannelCode(),
            PreviewChannel::LOCALE_PARAMETER => app()->getLocale(),
            PreviewImageTheme::PARAMETER => request()->attributes->get(TemplateRegistry::PINNED_THEME),
        ];
    }

    /**
     * Preserve the design preview when the page changes its query.
     */
    public static function pageQuery(): array
    {
        if (! request()->attributes->get(self::class)) {
            return [];
        }

        return [
            'design_preview' => '1',
            PreviewChannel::PARAMETER => core()->getCurrentChannelCode(),
            PreviewChannel::LOCALE_PARAMETER => app()->getLocale(),
        ] + request()->only('template');
    }

    /**
     * Recognize an authorized page preview before the response cache runs.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query('design_preview') !== '1') {
            return $next($request);
        }

        abort_unless(bouncer()->hasPermission('appearance.sections'), 403);

        return app(PreviewChannel::class)->handle($request, function (Request $request) use ($next) {
            $theme = core()->getCurrentChannel()->theme ?: config('themes.shop-default');

            themes()->set($theme);

            $request->attributes->set(SectionRepository::PREVIEWING, true);
            $request->attributes->set(SecureHeaders::FRAMABLE, true);
            $request->attributes->set(TemplateRegistry::PINNED_THEME, $theme);
            $request->attributes->set(self::class, true);

            if ($request->has('template')) {
                $this->previewTemplate($request, $theme);
            }

            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        });
    }

    /**
     * Load a proposed design only after the caller has authorized the preview.
     */
    public function previewTemplate(Request $request, string $theme): Collection
    {
        $template = $request->query('template');

        abort_unless(
            is_string($template)
            && array_key_exists($template, app(StorefrontTemplates::class)->catalog($theme)),
            404
        );

        $sections = app(SectionRepository::class)->previewTemplate($theme, $template, app()->getLocale(), core()->getCurrentChannel()->name);
        $brand = app(Brand::class);
        $options = $sections->firstWhere('type', 'brand')->options;

        $request->attributes->set(Brand::class, $brand->sanitize(array_replace(
            $options,
            array_intersect_key($brand->current(), ['logo' => true, 'favicon' => true]),
        )));
        $request->attributes->set(NativeLayout::class, $sections->firstWhere('type', 'native_layout')->options);
        $request->attributes->set(SectionRepository::TEMPLATE_PREVIEW, $sections);

        return $sections;
    }
}
