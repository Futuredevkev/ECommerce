<?php

namespace Webkul\Theme\Sections;

use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Theme\Models\Section;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionPlacement;
use Webkul\Theme\SectionSchema;
use Webkul\Theme\Studio;

class NativeLayout extends SectionType
{
    /**
     * The native page regions that allow an uploaded illustration.
     */
    public const ILLUSTRATED_REGIONS = ['contact', 'success', 'maintenance'];

    /**
     * Product types that show configuration controls inside the product form.
     */
    public const CONFIGURABLE_PRODUCT_TYPES = ['configurable', 'grouped', 'bundle', 'downloadable', 'booking', 'dish'];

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
        'account' => ['sections', 'page'],
        'compare' => ['sections', 'page'],
        'contact' => ['sections', 'page'],
        'success' => ['page', 'sections'],
        'not_found' => ['page', 'sections'],
        'maintenance' => ['page', 'sections'],
    ];

    /**
     * Reorderable content shared by both card modes and the product detail view.
     */
    public const DETAILS = [
        'cards' => ['title', 'price'],
        'product' => ['title', 'price', 'description'],
    ];

    /**
     * Styleable elements with translated labels and maximum font sizes.
     */
    public const ELEMENTS = [
        'header' => [
            'navigation' => ['shop::app.components.datagrid.table.page-navigation', 32],
            'search' => ['shop::app.components.layouts.header.desktop.bottom.search', 24],
            'announcement' => ['admin::app.configuration.index.general.content.header-offer.title', 28],
            'cookie_panel' => ['admin::app.configuration.index.general.gdpr.cookie.title', 24],
            'cookie_action' => ['shop::app.components.layouts.cookie.index.learn-more-and-customize', 24],
        ],
        'footer' => [
            'newsletter_title' => ['shop::app.components.layouts.footer.newsletter-text', 56],
            'newsletter_intro' => ['shop::app.components.layouts.footer.subscribe-stay-touch', 32],
            'links' => ['admin::app.appearance.sections.create.type.footer-links', 24],
            'subscribe' => ['shop::app.components.layouts.footer.subscribe', 18],
        ],
        'content' => [
            'body' => ['admin::storefront.area-content', 32],
        ],
        'catalog' => [
            'title' => ['admin::storefront.element-title', 64],
            'filters_panel' => ['shop::app.categories.filters.filters', 26],
            'image_search_panel' => ['shop::app.search.images.results.analyzed-keywords', 32],
        ],
        'category' => [
            'description' => ['admin::storefront.description', 32],
            'filters_panel' => ['shop::app.categories.filters.filters', 26],
        ],
        'product' => [
            'title' => ['admin::storefront.element-title', 72],
            'price' => ['shop::app.checkout.cart.index.price', 64],
            'description' => ['admin::storefront.description', 36],
            'add_to_cart' => ['shop::app.products.view.add-to-cart', 28],
            'buy_now' => ['shop::app.products.view.buy-now', 28],
            'related_heading' => ['shop::app.products.view.related-product-title', 64],
            'up_sell_heading' => ['shop::app.products.view.up-sell-title', 64],
            'detail_navigation' => ['shop::app.products.view.description', 32],
        ],
        'cart' => [
            'summary' => ['shop::app.checkout.cart.summary.cart-summary', 48],
            'proceed' => ['shop::app.checkout.cart.summary.proceed-to-checkout', 28],
            'mini_title' => ['shop::app.checkout.cart.mini-cart.shopping-cart', 32],
            'mini_offer' => ['admin::app.configuration.index.sales.checkout.mini-cart.mini-cart-offer-info', 26],
            'cross_sell_heading' => ['shop::app.checkout.cart.index.cross-sell.title', 64],
        ],
        'checkout' => [
            'summary' => ['shop::app.checkout.cart.summary.cart-summary', 48],
            'place_order' => ['shop::app.checkout.onepage.summary.place-order', 28],
        ],
        'account' => [
            'title' => ['admin::storefront.element-title', 64],
            'submit' => ['shop::app.components.layouts.header.desktop.bottom.submit', 28],
            'navigation' => ['admin::storefront.link', 24],
            'profile_screen' => ['shop::app.customers.account.profile.index.title', 64],
            'addresses_screen' => ['shop::app.customers.account.addresses.index.title', 64],
            'orders_screen' => ['shop::app.customers.account.orders.title', 64],
            'wishlist_screen' => ['shop::app.customers.account.wishlist.page-title', 64],
            'reviews_screen' => ['shop::app.customers.account.reviews.title', 64],
            'downloads_screen' => ['shop::app.customers.account.downloadable-products.name', 64],
            'rma_screen' => ['shop::app.rma.customer-rma-index.heading', 64],
            'gdpr_screen' => ['shop::app.customers.account.gdpr.index.title', 64],
            'withdrawal_screen' => ['shop::app.eu-withdrawal.lookup.page-title', 64],
        ],
        'compare' => [
            'title' => ['admin::storefront.element-title', 64],
            'table' => ['shop::app.compare.product-compare', 26],
            'remove_all' => ['shop::app.compare.delete-all', 24],
            'remove_item' => ['shop::app.checkout.cart.index.remove', 24],
        ],
        'contact' => [
            'title' => ['admin::storefront.element-title', 64],
            'introduction' => ['admin::storefront.description', 32],
            'action' => ['shop::app.home.contact.submit', 28],
        ],
        'success' => [
            'title' => ['admin::storefront.element-title', 64],
            'introduction' => ['admin::storefront.description', 32],
            'action' => ['shop::app.checkout.cart.index.continue-shopping', 28],
        ],
        'maintenance' => [
            'title' => ['admin::storefront.element-title', 64],
            'introduction' => ['admin::storefront.description', 32],
        ],
        'not_found' => [
            'title' => ['admin::storefront.element-title', 64],
            'introduction' => ['admin::storefront.description', 32],
            'action' => ['shop::app.errors.go-to-home', 28],
        ],
        'cards' => [
            'surface' => ['admin::storefront.card-details', 24],
            'price' => ['shop::app.checkout.cart.index.price', 32],
            'title' => ['admin::storefront.element-title', 32],
            'action' => ['shop::app.components.products.card.add-to-cart', 24],
        ],
    ];

    /**
     * The translated default and character limit for each commercial label.
     */
    public const LABELS = [
        'header' => [
            'search_hint' => ['shop::app.components.layouts.header.desktop.bottom.search-text', 90],
        ],
        'footer' => [
            'newsletter_title' => ['shop::app.components.layouts.footer.newsletter-text', 90],
            'newsletter_intro' => ['shop::app.components.layouts.footer.subscribe-stay-touch', 180],
            'subscribe' => ['shop::app.components.layouts.footer.subscribe', 36],
        ],
        'catalog' => [
            'empty' => ['shop::app.categories.view.empty', 120],
            'image_search_title' => ['shop::app.search.images.results.analyzed-keywords', 90],
        ],
        'category' => [
            'empty' => ['shop::app.categories.view.empty', 120],
        ],
        'product' => [
            'add_to_cart' => ['shop::app.products.view.add-to-cart', 48],
            'buy_now' => ['shop::app.products.view.buy-now', 48],
            'related_title' => ['shop::app.products.view.related-product-title', 90],
            'up_sell_title' => ['shop::app.products.view.up-sell-title', 90],
            'review_title' => ['shop::app.products.view.reviews.customer-review', 90],
            'review_action' => ['shop::app.products.view.reviews.write-a-review', 64],
            'review_empty' => ['shop::app.products.view.reviews.empty-review', 180],
        ],
        'cards' => [
            'action' => ['shop::app.components.products.card.add-to-cart', 48],
        ],
        'cart' => [
            'proceed' => ['shop::app.checkout.cart.summary.proceed-to-checkout', 64],
            'view_cart' => ['shop::app.checkout.cart.mini-cart.view-cart', 48],
            'continue_shopping' => ['shop::app.checkout.cart.index.continue-shopping', 64],
            'empty' => ['shop::app.checkout.cart.index.empty-product', 120],
            'cross_sell_title' => ['shop::app.checkout.cart.index.cross-sell.title', 90],
            'mini_title' => ['shop::app.checkout.cart.mini-cart.shopping-cart', 60],
            'mini_offer' => ['admin::app.configuration.index.sales.checkout.mini-cart.mini-cart-offer-info', 180],
        ],
        'checkout' => [
            'summary_title' => ['shop::app.checkout.onepage.summary.cart-summary', 90],
            'login' => ['shop::app.checkout.login.title', 64],
            'order_note_hint' => ['shop::app.checkout.onepage.order-note.placeholder', 180],
        ],
        'account' => [
            'wishlist_empty' => ['shop::app.customers.account.wishlist.empty', 120],
            'login_title' => ['shop::app.customers.login-form.page-title', 90],
            'login_intro' => ['shop::app.customers.login-form.form-login-text', 180],
            'register_title' => ['shop::app.customers.signup-form.page-title', 90],
            'register_intro' => ['shop::app.customers.signup-form.form-signup-text', 180],
            'forgot_title' => ['shop::app.customers.forgot-password.title', 90],
            'forgot_intro' => ['shop::app.customers.forgot-password.forgot-password-text', 180],
            'reset_title' => ['shop::app.customers.reset-password.title', 90],
            'addresses_empty' => ['shop::app.customers.account.addresses.index.empty-address', 150],
            'reviews_empty' => ['shop::app.customers.account.reviews.empty-review', 150],
            'orders_empty' => ['shop::app.components.datagrid.table.no-records-available', 150, 'shop::app.customers.account.orders.title'],
            'downloads_empty' => ['shop::app.components.datagrid.table.no-records-available', 150, 'shop::app.customers.account.downloadable-products.name'],
            'rma_empty' => ['shop::app.components.datagrid.table.no-records-available', 150, 'shop::app.rma.customer-rma-index.heading'],
            'gdpr_empty' => ['shop::app.components.datagrid.table.no-records-available', 150, 'shop::app.customers.account.gdpr.index.title'],
        ],
        'compare' => [
            'title' => ['shop::app.compare.title', 90],
            'empty' => ['shop::app.compare.empty-text', 120],
            'remove_all' => ['shop::app.compare.delete-all', 48],
        ],
        'contact' => [
            'title' => ['shop::app.home.contact.title', 90],
            'intro' => ['shop::app.home.contact.about', 180],
            'submit' => ['shop::app.home.contact.submit', 48],
        ],
        'success' => [
            'thanks' => ['shop::app.checkout.success.thanks', 96],
            'intro' => ['shop::app.checkout.success.info', 250, 'admin::storefront.description'],
            'continue_shopping' => ['shop::app.checkout.cart.index.continue-shopping', 64],
        ],
        'maintenance' => [
            'title' => ['shop::app.errors.503.title', 90],
        ],
        'not_found' => [
            'title' => ['shop::app.errors.404.title', 90],
            'intro' => ['shop::app.errors.404.description', 250],
            'home' => ['shop::app.errors.go-to-home', 48],
        ],
    ];

    /**
     * The maximum number of custom links displayed in the header.
     */
    public const MAX_NAVIGATION_LINKS = 12;

    /**
     * The maximum number of category display labels in the header.
     */
    public const MAX_CATEGORY_ALIASES = 100;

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
    public function getFields(?Section $section = null): array
    {
        $fields = collect(self::REGIONS)->flatMap(function (array $blocks, string $area) use ($section) {
            $label = SectionPlacement::label($area);

            $appearance = [
                'key' => $area.'_appearance',
                'type' => SectionSchema::GROUP,
                'label' => trans('admin::storefront.layout').' · '.$label,
                'fields' => array_merge(SectionAppearance::fields(), RegionFields::forArea($area)),
            ];

            if ($area === 'header') {
                $appearance['fields'][] = $this->navigationField();
                $appearance['fields'][] = $this->categoryAliasField($section);
                $appearance['fields'][] = $this->announcementField();
            } elseif (in_array($area, ['catalog', 'category'], true)) {
                $appearance['fields'][] = ['key' => 'empty_intro', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.description'), 'max' => 180];
                $appearance['fields'][] = ['key' => 'empty_link_label', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.link-label'), 'max' => 64];
                $appearance['fields'][] = ['key' => 'empty_link_url', 'type' => SectionSchema::TEXT, 'label' => $this->label('url'), 'max' => 2048];

                if ($area === 'catalog') {
                    $appearance['fields'][] = ['key' => 'image_search_intro', 'type' => SectionSchema::TEXT, 'label' => trans('shop::app.search.images.results.analyzed-keywords').' · '.trans('admin::storefront.description'), 'max' => 180];
                }
            } elseif ($area === 'product') {
                foreach (self::CONFIGURABLE_PRODUCT_TYPES as $type) {
                    $appearance['fields'][] = $this->productOptionsField($type);
                }
            } elseif ($area === 'account') {
                $appearance['fields'][] = ['key' => 'welcome_intro', 'type' => SectionSchema::TEXT, 'label' => trans('shop::app.layouts.my-account').' · '.trans('admin::storefront.description'), 'max' => 180];
            } elseif (in_array($area, self::ILLUSTRATED_REGIONS, true)) {
                $appearance['fields'][] = ['key' => 'illustration', 'type' => SectionSchema::IMAGE, 'label' => trans('admin::storefront.image')];
                $appearance['fields'][] = ['key' => 'illustration_alt', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.image-alt'), 'max' => 255];
            }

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
                        'page' => $label,
                    },
                ])->all(),
            ], $appearance];
        })->values()->all();

        $fields[] = [
            'key' => 'cards_appearance',
            'type' => SectionSchema::GROUP,
            'label' => trans('admin::storefront.product-cards'),
            'fields' => RegionFields::forArea('cards'),
        ];

        return $fields;
    }

    /**
     * Scope selectable navigation categories to the section channel.
     */
    public function getEditorFields(Section $section): array
    {
        return $this->getFields($section);
    }

    /**
     * Keep each allowed block exactly once and fill omitted blocks in default order.
     */
    public function sanitize(array $options): array
    {
        $layout = collect(self::REGIONS)->flatMap(function (array $default, string $area) use ($options) {
            $appearance = $options[$area.'_appearance'] ?? [];

            return [
                $area => $this->orderedBlocks($default, $options[$area] ?? []),
                $area.'_appearance' => $this->sanitizeAppearance($area, $appearance),
            ];
        })->all();

        $layout['cards_appearance'] = $this->sanitizeAppearance('cards', $options['cards_appearance'] ?? []);

        if ($layers = Studio::clean($options['studio'] ?? [])) {
            $layout['studio'] = $layers;
        }

        if ($versions = Studio::versions($options['studio_versions'] ?? [])) {
            $layout['studio_versions'] = $versions;
        }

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
     * Render the surface styles of an individual account or post-sale screen.
     */
    public function accountScreenSurfaceStyle(string $screen): array
    {
        $appearance = $this->current()['account_appearance'][$screen.'_screen'] ?? [];
        $background = $appearance['background'] ?? '';
        $foreground = ($appearance['foreground'] ?? '') ?: ($background ? SectionAppearance::foreground($background) : '');
        $font = SectionAppearance::FONTS[$appearance['font'] ?? ''] ?? '';
        $radius = $appearance['radius'] ?? null;

        return [
            'background-color: '.$background => filled($background),
            'color: '.$foreground => filled($foreground),
            'font-family: '.$font => filled($font),
            'border-radius: '.$radius.'px' => $radius !== null,
            'padding: 1.25rem' => filled($background),
        ];
    }

    /**
     * Render the heading styles of an individual account or post-sale screen with shared title fallback.
     */
    public function accountScreenHeadingStyle(string $screen): array
    {
        $account = $this->current()['account_appearance'];
        $base = $account['title'];
        $override = $account[$screen.'_screen'] ?? [];
        $surfaceBackground = $override['background'] ?? '';
        $foreground = ($override['foreground'] ?? '')
            ?: ($surfaceBackground ? SectionAppearance::foreground($surfaceBackground) : $base['foreground']);

        return SectionAppearance::elementStyle([
            'background' => $surfaceBackground ? '' : $base['background'],
            'foreground' => $foreground,
            'font' => ($override['font'] ?? 'default') !== 'default' ? $override['font'] : $base['font'],
            'weight' => ($override['weight'] ?? 'default') !== 'default' ? $override['weight'] : $base['weight'],
            'align' => ($override['align'] ?? 'default') !== 'default' ? $override['align'] : ($base['align'] ?? 'default'),
            'font_size' => $override['font_size'] ?? $base['font_size'],
            'font_size_mobile' => $override['font_size_mobile'] ?? $base['font_size_mobile'],
            'radius' => $surfaceBackground ? null : $base['radius'],
        ]);
    }

    /**
     * Resolve the saved label or the standard translation for this context.
     */
    public function commercialLabel(string $area, string $key, ?string $fallback = null): string
    {
        $value = $this->current()[$area.'_appearance']['label_'.$key] ?? '';

        return $value !== '' ? $value : trans($fallback ?? self::LABELS[$area][$key][0]);
    }

    /**
     * Resolve the display labels for the current header without changing the category tree.
     */
    public function categoryAliases(): array
    {
        return array_column($this->current()['header_appearance']['category_aliases'], 'title', 'category_id');
    }

    /**
     * Resolve the announcement and its installation settings for the current layout.
     */
    public function headerAnnouncement(string $device): ?array
    {
        $announcement = $this->current()['header_appearance']['announcement_content'];

        if (! in_array($announcement['visibility'], [$device, 'both'], true)) {
            return null;
        }

        $setting = fn (string $key) => core()->getConfigData('general.content.header_offer.'.$key);

        return [
            'title' => $announcement['title'] ?: $setting('title'),
            'link_label' => $announcement['link_label'] ?: $setting('redirection_title'),
            'link_url' => $announcement['link_url'] ?: ($this->sanitizeUrl($setting('redirection_link')) ?: route('shop.home.index')),
        ];
    }

    /**
     * Require a complete permutation so stale drafts cannot hide newly added content.
     */
    protected function orderedBlocks(array $default, mixed $requested): array
    {
        $order = [];

        foreach (is_array($requested) ? $requested : [] as $block) {
            if (in_array($block, $default, true)) {
                $order[$block] = $block;
            }
        }

        return count($order) === count($default) ? array_values($order) : $default;
    }

    /**
     * Normalize older region options and discard unregistered element settings.
     */
    protected function sanitizeAppearance(string $area, mixed $options): array
    {
        $options = is_array($options) ? $options : [];
        $appearance = $area === 'cards' ? [] : SectionAppearance::sanitize($options);

        if (isset(self::DETAILS[$area])) {
            $appearance['order'] = $this->orderedBlocks(self::DETAILS[$area], $options['order'] ?? []);
        }

        foreach (self::ELEMENTS[$area] ?? [] as $key => [, $maximumSize]) {
            $appearance[$key] = SectionAppearance::sanitizeElement($options[$key] ?? null, $maximumSize);
        }

        foreach (self::LABELS[$area] ?? [] as $key => [, $limit]) {
            $value = $options['label_'.$key] ?? null;
            $appearance['label_'.$key] = $this->plainText($value, $limit);
        }

        if ($area === 'header') {
            $appearance['navigation_links'] = $this->sanitizeNavigation((array) ($options['navigation_links'] ?? []));
            $appearance['category_aliases'] = $this->sanitizeCategoryAliases((array) ($options['category_aliases'] ?? []));
            $announcement = (array) ($options['announcement_content'] ?? []);
            $visibility = $announcement['visibility'] ?? 'desktop';
            $appearance['announcement_content'] = [
                'title' => $this->plainText($announcement['title'] ?? null, 100),
                'link_label' => $this->plainText($announcement['link_label'] ?? null, 40),
                'link_url' => $this->sanitizeUrl($this->plainText($announcement['link_url'] ?? null, 2048)),
                'visibility' => in_array($visibility, ['desktop', 'mobile', 'both', 'hidden'], true) ? $visibility : 'desktop',
            ];
        } elseif (in_array($area, ['catalog', 'category'], true)) {
            $appearance['empty_intro'] = $this->plainText($options['empty_intro'] ?? null, 180);
            $appearance['empty_link_label'] = $this->plainText($options['empty_link_label'] ?? null, 64);
            $appearance['empty_link_url'] = $this->sanitizeUrl($this->plainText($options['empty_link_url'] ?? null, 2048));

            if ($area === 'catalog') {
                $appearance['image_search_intro'] = $this->plainText($options['image_search_intro'] ?? null, 180);
            }
        } elseif ($area === 'product') {
            foreach (self::CONFIGURABLE_PRODUCT_TYPES as $type) {
                $group = (array) ($options[$type.'_options'] ?? []);
                $appearance[$type.'_options'] = [
                    'title' => $this->plainText($group['title'] ?? null, 90),
                    'surface' => SectionAppearance::sanitizeElement($group['surface'] ?? null, 32),
                ];
            }
        } elseif ($area === 'account') {
            $appearance['welcome_intro'] = $this->plainText($options['welcome_intro'] ?? null, 180);
        } elseif (in_array($area, self::ILLUSTRATED_REGIONS, true)) {
            $appearance['illustration'] = $this->uploadedImage($options['illustration'] ?? null);
            $appearance['illustration_alt'] = $this->plainText($options['illustration_alt'] ?? null, 255);
        }

        return $appearance;
    }

    /**
     * Describe the header links and reuse the section editor's link controls.
     */
    protected function navigationField(): array
    {
        return [
            'key' => 'navigation_links',
            'type' => SectionSchema::REPEATER,
            'label' => trans('shop::app.components.datagrid.table.page-navigation'),
            'add_label' => $this->label('add-link'),
            'max' => self::MAX_NAVIGATION_LINKS,
            'fields' => [
                ['key' => 'title', 'type' => SectionSchema::TEXT, 'label' => $this->label('footer-title'), 'max' => 55],
                ['key' => 'url', 'type' => SectionSchema::TEXT, 'label' => $this->label('url'), 'max' => 2048],
            ],
        ];
    }

    /**
     * Describe the title and surface of one native options group.
     */
    protected function productOptionsField(string $type): array
    {
        $label = trans(config('product_types.'.$type.'.name'));

        return [
            'key' => $type.'_options',
            'type' => SectionSchema::GROUP,
            'label' => $label,
            'fields' => [
                ['key' => 'title', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.element-title'), 'max' => 90],
                SectionAppearance::elementFields('surface', trans('admin::storefront.layout'), 32),
            ],
        ];
    }

    /**
     * Offer localized content and device visibility for the shared header announcement.
     */
    protected function announcementField(): array
    {
        $desktop = trans('admin::app.appearance.sections.index.desktop');
        $mobile = trans('admin::app.appearance.sections.index.mobile');

        return [
            'key' => 'announcement_content',
            'type' => SectionSchema::GROUP,
            'label' => trans('admin::app.configuration.index.general.content.header-offer.title'),
            'fields' => [
                ['key' => 'title', 'type' => SectionSchema::TEXT, 'label' => trans('admin::app.configuration.index.general.content.header-offer.offer-title'), 'max' => 100],
                ['key' => 'link_label', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.link-label'), 'max' => 40],
                ['key' => 'link_url', 'type' => SectionSchema::TEXT, 'label' => $this->label('url'), 'max' => 2048],
                ['key' => 'visibility', 'type' => SectionSchema::SELECT, 'label' => $this->label('status'), 'options' => [
                    'desktop' => $desktop,
                    'mobile' => $mobile,
                    'both' => $desktop.' + '.$mobile,
                    'hidden' => $this->label('inactive'),
                ]],
            ],
        ];
    }

    /**
     * Describe localized menu labels for the visible tree of the selected channel.
     */
    protected function categoryAliasField(?Section $section): array
    {
        $options = ['' => trans('admin::app.catalog.categories.index.title')];
        $channel = $section ? core()->getAllChannels()->firstWhere('id', $section->channel_id) : null;

        if ($channel?->root_category_id) {
            $repository = app(CategoryRepository::class);
            $ids = $repository->getVisibleCategoryIds($channel->root_category_id);
            $categories = $repository->with('translations')->findWhereIn('id', $ids);
            $options += array_column($this->categoryOptions($categories, core()->getRequestedLocaleCode()), 'label', 'value');
            unset($options[$channel->root_category_id]);
        }

        return [
            'key' => 'category_aliases',
            'type' => SectionSchema::REPEATER,
            'label' => trans('admin::app.catalog.categories.index.title').' · '.trans('shop::app.components.datagrid.table.page-navigation'),
            'add_label' => $this->label('add-link'),
            'max' => self::MAX_CATEGORY_ALIASES,
            'fields' => [
                ['key' => 'category_id', 'type' => SectionSchema::SELECT, 'label' => trans('admin::app.catalog.categories.index.title'), 'options' => $options],
                ['key' => 'title', 'type' => SectionSchema::TEXT, 'label' => $this->label('footer-title'), 'max' => 55],
            ],
        ];
    }

    /**
     * Retain one bounded label per category and remove blank overrides.
     */
    protected function sanitizeCategoryAliases(array $rows): array
    {
        $aliases = [];

        foreach (array_slice($rows, 0, self::MAX_CATEGORY_ALIASES) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = filter_var($row['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $title = $this->plainText($row['title'] ?? null, 55);

            if ($id !== false && $title !== '') {
                $aliases[$id] = ['category_id' => (string) $id, 'title' => $title];
            }
        }

        return array_values($aliases);
    }

    /**
     * Retain bounded, named links that lead to an allowed destination.
     */
    protected function sanitizeNavigation(array $rows): array
    {
        $links = [];

        foreach (array_slice($rows, 0, self::MAX_NAVIGATION_LINKS) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $title = $this->plainText($row['title'] ?? null, 55);
            $url = $row['url'] ?? null;
            $url = is_string($url) && strlen($url) <= 2048 ? $this->sanitizeUrl($url) : '';

            if ($title !== '' && $url !== '') {
                $links[] = ['title' => $title, 'url' => $url];
            }
        }

        return $links;
    }

    /**
     * Use the same labels as the existing Appearance section types.
     */
    protected function labelForType(string $key): string
    {
        return trans('admin::app.appearance.sections.create.type.'.$key);
    }
}
