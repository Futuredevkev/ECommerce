<?php

namespace Webkul\Theme;

use Illuminate\Support\Str;
use Webkul\Theme\Enums\SectionTypeEnum;

class SectionPlacement
{
    /**
     * Insertion points around the storefront's native page content.
     */
    public const AREAS = ['home', 'header', 'footer', 'content', 'catalog', 'category', 'product', 'cart', 'checkout', 'account', 'compare', 'contact', 'success', 'not_found', 'maintenance'];

    /**
     * Positions offered around native page content.
     */
    public const POSITIONS = ['default', 'before', 'after'];

    /**
     * Element IDs already used by the shared storefront shell.
     */
    public const RESERVED_ANCHORS = ['app', 'main', 'storefront-newsletter-title'];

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
     * Render the area picker, position, optional path and anchor in the shared section editor.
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
            [
                'key' => 'placement_position',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.placement-position'),
                'options' => [
                    'default' => trans('admin::storefront.default'),
                    'before' => trans('admin::storefront.before-content'),
                    'after' => trans('admin::storefront.after-content'),
                ],
            ],
            ['key' => 'page_path', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.page-path')],
            ['key' => 'anchor', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.section-anchor'), 'max' => 64],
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
     * Normalize an internal anchor identifier without reserving layout IDs or allowing markup.
     */
    public static function anchor(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $trimmed = ltrim(trim($value), '#');
        $ascii = strtolower(Str::ascii($trimmed));
        $normalized = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', $ascii), '-_');
        $bounded = substr($normalized, 0, 64);

        if (
            $bounded === ''
            || ! preg_match('/\A[a-z0-9][a-z0-9_-]*\z/', $bounded)
            || in_array($bounded, self::RESERVED_ANCHORS, true)
        ) {
            return '';
        }

        return $bounded;
    }

    /**
     * Normalize the optional location while preserving old section option payloads.
     */
    public static function sanitize(array $options): array
    {
        $hasPlacement = array_key_exists('placement', $options) || array_key_exists('placement_position', $options);
        $hasAnchor = array_key_exists('anchor', $options);

        if (! $hasPlacement && ! $hasAnchor) {
            unset($options['page_path']);

            return $options;
        }

        $sanitized = [];

        if ($hasPlacement) {
            $raw = $options['page_path'] ?? null;
            $path = is_string($raw) && strlen($raw) <= 1020 ? trim(rawurldecode($raw), "/ \t\r\n") : '';
            $position = $options['placement_position'] ?? null;

            $sanitized['placement'] = in_array($options['placement'] ?? null, self::AREAS, true) ? $options['placement'] : 'home';
            $sanitized['placement_position'] = in_array($position, self::POSITIONS, true) ? $position : 'default';
            $sanitized['page_path'] = preg_match('~\A[\pL\pN\pM_-]+(?:/[\pL\pN\pM_-]+)*\z~u', $path) ? $path : '';
        } else {
            unset($options['page_path']);
        }

        if ($hasAnchor || $hasPlacement) {
            $sanitized['anchor'] = self::anchor($options['anchor'] ?? null);
        }

        return $sanitized + $options;
    }
}
