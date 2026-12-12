<?php

namespace Webkul\Theme\Sections;

use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionSchema;

class NativeLayout extends SectionType
{
    /**
     * The storefront regions and their default order.
     */
    public const REGIONS = [
        'header' => ['navigation', 'sections'],
        'footer' => ['services', 'sections', 'footer-links'],
        'content' => ['sections', 'page'],
        'catalog' => ['sections', 'intro', 'page'],
        'category' => ['sections', 'intro', 'page'],
        'product' => ['sections', 'page', 'related'],
        'cart' => ['sections', 'intro', 'page', 'related'],
        'checkout' => ['sections', 'intro', 'page'],
        'account' => ['page'],
    ];

    /**
     * Styleable elements with translated labels and maximum font sizes.
     */
    public const ELEMENTS = [
        'header' => [
            'search' => ['shop::app.components.layouts.header.desktop.bottom.search', 24],
        ],
        'footer' => [
            'links' => ['admin::app.appearance.sections.create.type.footer-links', 24],
            'subscribe' => ['shop::app.components.layouts.footer.subscribe', 18],
        ],
        'content' => [
            'body' => ['admin::storefront.area-content', 32],
        ],
        'catalog' => [
            'title' => ['admin::storefront.element-title', 64],
        ],
        'category' => [
            'description' => ['admin::storefront.description', 32],
        ],
        'product' => [
            'title' => ['admin::storefront.element-title', 72],
            'add_to_cart' => ['shop::app.products.view.add-to-cart', 28],
            'buy_now' => ['shop::app.products.view.buy-now', 28],
        ],
        'cart' => [
            'summary' => ['shop::app.checkout.cart.summary.cart-summary', 48],
            'proceed' => ['shop::app.checkout.cart.summary.proceed-to-checkout', 28],
        ],
        'checkout' => [
            'summary' => ['shop::app.checkout.cart.summary.cart-summary', 48],
            'place_order' => ['shop::app.checkout.onepage.summary.place-order', 28],
        ],
        'account' => [
            'title' => ['admin::storefront.element-title', 64],
            'submit' => ['shop::app.components.layouts.header.desktop.bottom.submit', 28],
            'navigation' => ['admin::storefront.link', 24],
        ],
        'cards' => [
            'surface' => ['admin::storefront.card-details', 24],
            'title' => ['admin::storefront.element-title', 32],
            'action' => ['shop::app.components.products.card.add-to-cart', 24],
        ],
    ];

    /**
     * The code stored for the shared layout section.
     */
    protected string $code = 'native_layout';

    /**
     * The editor tile label.
     */
    protected ?string $title = 'admin::storefront.page-layout';

    /**
     * Keep a single layout configuration for the theme.
     */
    protected bool $singleton = true;

    /**
     * Keep this configuration outside the homepage block order.
     */
    protected bool $pinned = true;

    /**
     * Invalidate the full storefront when the layout changes.
     */
    protected bool $layout = true;

    /**
     * Offer the fixed blocks for each region with localized labels.
     */
    public function getFields(): array
    {
        $fields = collect(self::REGIONS)->flatMap(function (array $blocks, string $area) {
            $label = $area === 'account' ? trans('shop::app.layouts.my-account') : trans('admin::storefront.area-'.$area);

            $appearance = [
                'key' => $area.'_appearance',
                'type' => SectionSchema::GROUP,
                'label' => trans('admin::storefront.layout').' · '.$label,
                'fields' => array_merge(SectionAppearance::fields(), $this->elementGroups($area)),
            ];

            if (count($blocks) === 1) {
                return [$appearance];
            }

            return [[
                'key' => $area,
                'type' => SectionSchema::ORDER,
                'label' => $label,
                'options' => collect($blocks)->mapWithKeys(fn (string $block) => [
                    $block => match ($block) {
                        'navigation' => trans('admin::storefront.area-header'),
                        'services' => $this->labelForType('services-content'),
                        'footer-links' => $this->labelForType('footer-links'),
                        'sections' => trans('admin::storefront.custom-blocks'),
                        'intro' => $area === 'category' ? trans('admin::storefront.image') : trans('admin::storefront.area-header'),
                        'related' => $area === 'cart'
                            ? trans('shop::app.checkout.cart.index.cross-sell.title')
                            : $this->labelForType('product-carousel'),
                        'page' => trans('admin::storefront.area-'.$area),
                    },
                ])->all(),
            ], $appearance];
        })->values()->all();

        $fields[] = [
            'key' => 'cards_appearance',
            'type' => SectionSchema::GROUP,
            'label' => trans('admin::storefront.product-cards'),
            'fields' => $this->elementGroups('cards'),
        ];

        return $fields;
    }

    /**
     * Keep each allowed block exactly once and fill omitted blocks in default order.
     */
    public function sanitize(array $options): array
    {
        $layout = collect(self::REGIONS)->flatMap(function (array $default, string $area) use ($options) {
            $requested = $options[$area] ?? [];
            $order = [];

            foreach (is_array($requested) ? $requested : [] as $block) {
                if (in_array($block, $default, true)) {
                    $order[$block] = $block;
                }
            }

            $appearance = $options[$area.'_appearance'] ?? [];

            return [
                $area => count($order) === count($default) ? array_values($order) : $default,
                $area.'_appearance' => $this->sanitizeAppearance($area, $appearance),
            ];
        })->all();

        $layout['cards_appearance'] = $this->sanitizeAppearance('cards', $options['cards_appearance'] ?? []);

        return $layout;
    }

    /**
     * Populate the editor even when a section has no saved options.
     */
    public function prepareForEditor(array $options): array
    {
        return $this->sanitize($options);
    }

    /**
     * Read the localized order once for the storefront request.
     */
    public function current(): array
    {
        $attributes = request()->attributes;

        if (! $attributes->has(self::class)) {
            $channel = core()->getCurrentChannel();
            $theme = $channel->theme ?: config('themes.shop-default');
            $section = app(SectionSchema::class)->type($theme, $this->code)
                ? app(SectionRepository::class)->findOneOfType($this->code, $channel->id, $theme, app()->getLocale())
                : null;

            $attributes->set(self::class, $this->sanitize($section?->options ?? []));
        }

        return $attributes->get(self::class);
    }

    /**
     * Render the localized appearance of a registered storefront element.
     */
    public function elementStyle(string $area, string $key): array
    {
        return SectionAppearance::elementStyle($this->current()[$area.'_appearance'][$key]);
    }

    /**
     * Build nested editor groups for the elements exposed in an area.
     */
    protected function elementGroups(string $area): array
    {
        $groups = [];

        foreach (self::ELEMENTS[$area] as $key => [$label, $maximumSize]) {
            $groups[] = SectionAppearance::elementFields($key, trans($label), $maximumSize);
        }

        return $groups;
    }

    /**
     * Normalize older region options and discard unregistered element settings.
     */
    protected function sanitizeAppearance(string $area, mixed $options): array
    {
        $options = is_array($options) ? $options : [];
        $appearance = $area === 'cards' ? [] : SectionAppearance::sanitize($options);

        foreach (self::ELEMENTS[$area] as $key => [, $maximumSize]) {
            $appearance[$key] = SectionAppearance::sanitizeElement($options[$key] ?? null, $maximumSize);
        }

        return $appearance;
    }

    /**
     * Use the same labels as the existing Appearance section types.
     */
    protected function labelForType(string $key): string
    {
        return trans('admin::app.appearance.sections.create.type.'.$key);
    }
}
