<?php

namespace Webkul\Theme;

use Webkul\Theme\Enums\SectionTypeEnum;
use Webkul\Theme\Sections\NativeLayout;

class StorefrontTemplates
{
    /**
     * The layouts shipped for the default storefront, grouped by industry.
     */
    public const DESIGNS = [
        'mesa' => ['food', 'terracotta', 'center', ['categories', 'products'], 'georgia', 'dm-serif'],
        'mercado' => ['food', 'olive', 'split', ['products', 'categories'], 'trebuchet', 'georgia'],
        'sobremesa' => ['food', 'sand', 'stack', ['products', 'categories'], 'system', 'dm-serif', ['grid', 3, 2]],
        'atelier' => ['fashion', 'ink', 'split', ['products'], 'poppins', 'dm-serif'],
        'lino' => ['fashion', 'sand', 'stack', ['categories', 'products'], 'georgia', 'poppins'],
        'orilla' => ['fashion', 'olive', 'full-width-image', ['products', 'categories'], 'system', 'dm-serif', ['slider', 4, 2]],
        'circuito' => ['electronics', 'slate', 'split', ['products', 'categories'], 'system', 'monospace'],
        'volt' => ['electronics', 'cobalt', 'center', ['categories', 'products'], 'poppins', 'trebuchet'],
        'nexo' => ['electronics', 'cobalt', 'split', ['products', 'categories'], 'system', 'trebuchet', ['grid', 4, 2]],
        'barrio' => ['general', 'forest', 'center', ['products'], 'system', 'georgia'],
        'vitrina' => ['general', 'plum', 'stack', ['categories', 'products'], 'trebuchet', 'poppins'],
        'almacen' => ['general', 'forest', 'stack', ['categories', 'products'], 'trebuchet', 'georgia', ['grid', 3, 2]],
    ];

    /**
     * List the built-in templates for an eligible storefront.
     */
    public function catalog(string $theme): array
    {
        return $theme === 'default' ? self::DESIGNS : [];
    }

    /**
     * Build a layout that draws its content from this channel's live catalog.
     */
    public function sections(string $template, string $locale, string $storeName): array
    {
        $design = self::DESIGNS[$template];
        [, $style, $layout, $sources, $font, $headingFont] = $design;

        $sections = [[
            'type' => 'hero',
            'name' => trans('admin::storefront.hero', locale: $locale),
            'options' => [
                'title' => $storeName,
                'link_label' => trans('shop::app.components.products.carousel.view-all', locale: $locale),
                'style' => $style,
                'layout' => $layout,
            ],
        ]];

        foreach ($sources as $source) {
            $sections[] = $this->carousel($source, $locale, $layout, 'home', $design[6] ?? []);
        }

        $sections[] = $this->carousel('categories', $locale, $layout, 'catalog');
        $sections[] = $this->carousel($sources[0], $locale, $layout, $layout === 'split' ? 'category' : 'product');

        $pageOrder = NativeLayout::REGIONS;
        $pageOrder['product'] = ['page', 'related', 'sections'];
        $pageOrder['category'] = ['intro', 'page', 'sections'];

        if ($layout === 'stack') {
            $pageOrder['catalog'] = ['intro', 'page', 'sections'];
            $pageOrder['footer'] = ['footer-links', 'sections', 'services'];
        } elseif ($layout === 'split') {
            $pageOrder['header'] = ['sections', 'navigation'];
        }

        $sections[] = [
            'type' => 'native_layout',
            'name' => trans('admin::storefront.page-layout', locale: $locale),
            'options' => $pageOrder,
        ];

        $sections[] = [
            'type' => 'brand',
            'name' => trans('admin::storefront.brand', locale: $locale),
            'options' => [
                'palette' => $style,
                'primary' => '',
                'background' => '',
                'font' => $font,
                'heading_font' => $headingFont,
                'corners' => in_array($layout, ['split', 'stack'], true) ? 'square' : 'rounded',
                'spacing' => $layout === 'split' ? 'compact' : 'roomy',
            ],
        ];

        return $sections;
    }

    /**
     * Configure the same live-catalog blocks for home and interior pages.
     */
    protected function carousel(string $source, string $locale, string $layout, string $area, array $display = []): array
    {
        $type = $source === 'products' ? SectionTypeEnum::PRODUCT_CAROUSEL : SectionTypeEnum::CATEGORY_CAROUSEL;
        $label = trans('admin::app.appearance.sections.create.type.'.str_replace('_', '-', $type->value), locale: $locale);

        return [
            'type' => $type->value,
            'name' => $area === 'home' ? $label : $label.' · '.trans('admin::storefront.area-'.$area, locale: $locale),
            'options' => [
                'title' => $label,
                'placement' => $area,
                'layout' => $display[0] ?? ($layout === 'split' || ($layout === 'stack' && $source === 'categories') ? 'grid' : 'slider'),
                'desktop' => $display[1] ?? ($layout === 'center' ? 4 : 3),
                'mobile' => $display[2] ?? ($layout === 'stack' ? 1 : 2),
            ],
        ];
    }
}
