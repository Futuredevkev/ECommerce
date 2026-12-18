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
        'mercado' => ['food', 'terracotta', 'split', ['products', 'categories'], 'trebuchet', 'georgia'],
        'sobremesa' => ['food', 'ink', 'stack', ['products', 'categories'], 'system', 'dm-serif', ['grid', 3, 2]],
        'atelier' => ['fashion', 'ink', 'split', ['products'], 'poppins', 'dm-serif'],
        'lino' => ['fashion', 'sand', 'stack', ['categories', 'products'], 'georgia', 'poppins'],
        'orilla' => ['fashion', 'olive', 'full-width-image', ['products', 'categories'], 'system', 'dm-serif', ['slider', 4, 2]],
        'circuito' => ['electronics', 'slate', 'split', ['products', 'categories'], 'system', 'monospace'],
        'volt' => ['electronics', 'cobalt', 'center', ['categories', 'products'], 'poppins', 'trebuchet'],
        'nexo' => ['electronics', 'cobalt', 'split', ['products', 'categories'], 'system', 'trebuchet', ['grid', 4, 2]],
        'barrio' => ['general', 'forest', 'center', ['products'], 'system', 'georgia'],
        'vitrina' => ['general', 'plum', 'stack', ['categories', 'products'], 'trebuchet', 'poppins'],
        'almacen' => ['grocery', 'forest', 'stack', ['categories', 'products'], 'trebuchet', 'georgia', ['grid', 3, 2]],
        'nordico' => ['interiors', 'sand', 'split', ['products'], 'system', 'georgia', ['grid', 3, 1]],
        'barro' => ['interiors', 'terracotta', 'stack', ['categories', 'products'], 'georgia', 'dm-serif', ['slider', 3, 2]],
        'espacio' => ['interiors', 'ink', 'full-width-image', ['products', 'categories'], 'poppins', 'system', ['grid', 2, 1]],
        'hoja' => ['beauty', 'olive', 'split', ['categories', 'products'], 'system', 'georgia', ['slider', 3, 2]],
        'aura' => ['beauty', 'ink', 'center', ['products'], 'georgia', 'dm-serif', ['grid', 3, 1]],
        'seda' => ['beauty', 'slate', 'split-full-width-mobile', ['products', 'categories'], 'system', 'poppins', ['grid', 4, 2]],
        'miga' => ['grocery', 'sand', 'split', ['categories', 'products'], 'trebuchet', 'dm-serif', ['grid', 3, 2]],
        'huerta' => ['grocery', 'olive', 'center', ['products', 'categories'], 'system', 'trebuchet', ['slider', 4, 2]],
        'pulso' => ['sports', 'ink', 'full-width-image', ['products', 'categories'], 'system', 'poppins', ['grid', 4, 2]],
        'cumbre' => ['sports', 'forest', 'split', ['categories', 'products'], 'trebuchet', 'system', ['slider', 3, 1]],
        'fuerza' => ['sports', 'plum', 'stack', ['products'], 'poppins', 'monospace', ['grid', 3, 2]],
        'feria' => ['general', 'cobalt', 'split-full-width-mobile', ['categories', 'products'], 'system', 'poppins', ['grid', 5, 2]],
    ];

    /**
     * List the built-in templates for an eligible storefront.
     */
    public function catalog(string $theme): array
    {
        return $theme === 'default' || isset(self::DESIGNS[$theme]) ? self::DESIGNS : [];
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
                'title' => trans('admin::storefront.theme-titles.'.$template, locale: $locale),
                'description' => strtolower($storeName) === 'default' ? '' : $storeName,
                'design' => $template,
                'link_label' => trans('shop::app.components.products.carousel.view-all', locale: $locale),
                'style' => $style,
                'layout' => $layout,
            ],
        ]];

        foreach ($sources as $source) {
            $sections[] = $this->carousel($source, $locale, $layout, 'home', $design[6] ?? []);
        }

        $examples = collect(self::DESIGNS)
            ->filter(fn ($entry) => $entry[0] === $design[0])
            ->keys();

        $sections[] = [
            'type' => SectionTypeEnum::IMAGE_CAROUSEL->value,
            'name' => trans('admin::storefront.example-photos', locale: $locale),
            'options' => [
                'layout' => 'grid',
                'images' => $examples->map(fn ($example) => [
                    'sample' => $example,
                    'title' => trans('admin::storefront.theme-titles.'.$example, locale: $locale),
                    'link' => '/search',
                ])->all(),
            ],
        ];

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
                'design' => $template,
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
                'title' => trans('admin::storefront.'.($source === 'products' ? 'featured-items' : 'collections'), locale: $locale),
                'placement' => $area,
                'layout' => $display[0] ?? ($layout === 'split' || ($layout === 'stack' && $source === 'categories') ? 'grid' : 'slider'),
                'desktop' => $display[1] ?? ($layout === 'center' ? 4 : 3),
                'mobile' => $display[2] ?? ($layout === 'stack' ? 1 : 2),
            ],
        ];
    }
}
