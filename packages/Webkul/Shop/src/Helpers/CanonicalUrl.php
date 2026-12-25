<?php

namespace Webkul\Shop\Helpers;

class CanonicalUrl
{
    /**
     * The storefront areas that answer for an address with no page of its own.
     */
    protected const WITHOUT_PAGE = ['not_found', 'maintenance'];

    /**
     * The address a search engine should index the current page under, without filters, order or tracking.
     */
    public function current(?string $storefrontArea = null): ?string
    {
        if (
            ! request()->isMethod('GET')
            || request()->hasValidRelativeSignature()
            || in_array($storefrontArea, self::WITHOUT_PAGE, true)
        ) {
            return null;
        }

        if (! request()->routeIs('shop.search.index')) {
            return url()->current();
        }

        $query = request()->query('query');

        return is_string($query) && $query !== ''
            ? route('shop.search.index', ['query' => $query])
            : route('shop.search.index');
    }
}
