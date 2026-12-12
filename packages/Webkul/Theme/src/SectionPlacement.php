<?php

namespace Webkul\Theme;

use Webkul\Theme\Enums\SectionTypeEnum;

class SectionPlacement
{
    /**
     * Insertion points around the storefront's native page content.
     */
    public const AREAS = ['home', 'header', 'footer', 'content', 'catalog', 'category', 'product', 'cart', 'checkout'];

    /**
     * Types that can be placed outside the home page.
     */
    public const TYPES = [
        'hero',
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
                    ->mapWithKeys(fn ($key) => [$key => trans('admin::storefront.area-'.$key)])
                    ->all(),
            ],
            ['key' => 'page_path', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.page-path')],
        ];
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
