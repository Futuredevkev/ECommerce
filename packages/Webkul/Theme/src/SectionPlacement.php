<?php

namespace Webkul\Theme;

use Webkul\Theme\Enums\SectionTypeEnum;

class SectionPlacement
{
    /**
     * Insertion points around the storefront's native page content.
     */
    public const AREAS = ['home', 'header', 'footer', 'content', 'catalog', 'category', 'product', 'cart', 'checkout', 'account', 'compare', 'contact', 'success', 'not_found', 'maintenance'];

    /**
     * Types that can be placed outside the home page.
     */
    public const TYPES = [
        'hero',
        SectionTypeEnum::STATIC_CONTENT->value,
        SectionTypeEnum::IMAGE_CAROUSEL->value,
        SectionTypeEnum::CATEGORY_CAROUSEL->value,
        SectionTypeEnum::PRODUCT_CAROUSEL->value,
    ];

    /**
     * Render the area picker and optional path in the shared section editor.
     */
    public static function fields(): array
    {
        return [
            [
                'key' => 'placement',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.placement'),
                'options' => collect(self::AREAS)
                    ->mapWithKeys(fn ($key) => [$key => self::label($key)])
                    ->all(),
            ],
            ['key' => 'page_path', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.page-path')],
        ];
    }

    /**
     * Resolve the editor's translated name for a placement area.
     */
    public static function label(string $area): string
    {
        return match ($area) {
            'account' => trans('shop::app.layouts.my-account'),
            'compare' => trans('shop::app.compare.title'),
            'contact' => trans('shop::app.home.contact.title'),
            'success' => trans('shop::app.checkout.success.thanks'),
            'not_found' => trans('shop::app.errors.404.title'),
            'maintenance' => trans('shop::app.errors.503.title'),
            default => trans('admin::storefront.area-'.$area),
        };
    }

    /**
     * Normalize the optional location while preserving old section option payloads.
     */
    public static function sanitize(array $options): array
    {
        if (! array_key_exists('placement', $options)) {
            unset($options['page_path']);

            return $options;
        }

        $raw = $options['page_path'] ?? null;
        $path = is_string($raw) && strlen($raw) <= 1020 ? trim(rawurldecode($raw), "/ \t\r\n") : '';

        return [
            'placement' => in_array($options['placement'], self::AREAS, true) ? $options['placement'] : 'home',
            'page_path' => preg_match('~\A[\pL\pN\pM_-]+(?:/[\pL\pN\pM_-]+)*\z~u', $path) ? $path : '',
        ] + $options;
    }
}
