<?php

namespace Webkul\Theme\Sections;

use Illuminate\Support\Arr;
use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionPlacement;
use Webkul\Theme\SectionSchema;

abstract class CatalogCarousel extends SectionType
{
    /**
     * Keep the existing filter options while bounding presentation controls.
     */
    public function sanitize(array $options): array
    {
        return [
            'layout' => in_array($options['layout'] ?? null, ['slider', 'grid'], true) ? $options['layout'] : '',
            'scroll_motion' => ($options['scroll_motion'] ?? null) === 'motion-none' ? 'motion-none' : 'motion-slide',
            'desktop' => $this->columns($options['desktop'] ?? null, [2, 3, 4, 5, 6], 4),
            'mobile' => $this->columns($options['mobile'] ?? null, [1, 2, 3], 2),
            'title_appearance' => SectionAppearance::sanitizeElement($options['title_appearance'] ?? null, 64),
            'link_label' => $this->plainText($options['link_label'] ?? null, 64),
            'link_url' => $this->sanitizeUrl($this->plainText($options['link_url'] ?? null, 2048)),
            'empty_text' => $this->plainText($options['empty_text'] ?? null, 180),
            'show_arrows' => in_array($options['show_arrows'] ?? '1', ['0', 0], true) ? '0' : '1',
        ] + SectionAppearance::sanitize($options) + SectionPlacement::sanitize($options) + $options;
    }

    /**
     * Pass only the shared presentation controls to the storefront carousel.
     */
    public static function presentation(array $options): object
    {
        return (object) (Arr::only($options, ['layout', 'desktop', 'mobile', 'scroll_motion']) + [
            'titleStyle' => SectionAppearance::elementStyleString($options['title_appearance'] ?? null, 64),
            'linkLabel' => $options['link_label'] ?? '',
            'emptyText' => $options['empty_text'] ?? '',
            'showArrows' => ($options['show_arrows'] ?? '1') !== '0',
        ]);
    }

    /**
     * Populate the visual controls for carousels saved before element styling.
     */
    public function prepareForEditor(array $options): array
    {
        return $this->sanitize($options);
    }

    /**
     * Presentation fields shared by the product and category blocks.
     */
    protected function layoutFields(): array
    {
        return [
            ...SectionPlacement::fields(),
            ...SectionAppearance::fields(),
            SectionAppearance::elementFields('title_appearance', trans('admin::storefront.element-title'), 64),
            ['key' => 'link_label', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.link-label'), 'max' => 64],
            ['key' => 'link_url', 'type' => SectionSchema::TEXT, 'label' => $this->label('url'), 'max' => 2048],
            ['key' => 'empty_text', 'type' => SectionSchema::TEXT, 'label' => trans('shop::app.categories.view.empty'), 'max' => 180],
            [
                'key' => 'show_arrows',
                'type' => SectionSchema::SELECT,
                'label' => trans('shop::app.components.carousel.previous').' / '.trans('shop::app.components.carousel.next'),
                'options' => ['1' => trans('admin::app.appearance.sections.edit.active'), '0' => trans('admin::app.appearance.sections.edit.inactive')],
            ],
            SectionAppearance::selectField('scroll_motion', 'carousel-transition', ['motion-slide', 'motion-none']),
            [
                'key' => 'layout',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.layout'),
                'options' => [
                    '' => trans('admin::storefront.default'),
                    'slider' => $this->getTitle(),
                    'grid' => trans('admin::storefront.grid'),
                ],
            ],
            [
                'key' => 'desktop',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::app.appearance.sections.index.desktop'),
                'options' => array_combine(range(2, 6), range(2, 6)),
            ],
            [
                'key' => 'mobile',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::app.appearance.sections.index.mobile'),
                'options' => array_combine(range(1, 3), range(1, 3)),
            ],
        ];
    }

    /**
     * Allow only positive column counts offered by the editor.
     */
    protected function columns(mixed $value, array $allowed, int $default): int
    {
        return (is_int($value) || is_string($value)) && in_array((int) $value, $allowed, true)
            ? (int) $value
            : $default;
    }
}
