<?php

namespace Webkul\Theme\Sections;

use Webkul\Theme\Enums\SectionTypeEnum;
use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionPlacement;
use Webkul\Theme\SectionSchema;

class ImageCarousel extends SectionType
{
    /**
     * Code the section is stored under.
     */
    protected string $code = SectionTypeEnum::IMAGE_CAROUSEL->value;

    /**
     * Translation key of the name the editor shows.
     */
    protected ?string $title = 'admin::app.appearance.sections.create.type.image-carousel';

    /**
     * Icon class drawn on the type's tile in the editor.
     */
    protected string $icon = 'icon-image';

    /**
     * Slides, each with an image, a heading and where it links to.
     */
    public function getFields(): array
    {
        return [
            ...SectionPlacement::fields(),
            ...SectionAppearance::fields(),
            [
                'key' => 'transition',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.carousel-transition'),
                'options' => collect(['slide', 'fade', 'none'])
                    ->mapWithKeys(fn ($value) => [$value => trans('admin::storefront.motion-'.$value)])->all(),
            ],
            ['key' => 'transition_ms', 'type' => SectionSchema::NUMBER, 'label' => trans('admin::storefront.transition-speed'), 'max' => 2000, 'fallback' => 700],
            ['key' => 'autoplay_seconds', 'type' => SectionSchema::NUMBER, 'label' => trans('admin::storefront.autoplay-delay'), 'max' => 30, 'fallback' => 5],
            SectionAppearance::colorField('dot_active', 'dot-active', '#060c3b'),
            SectionAppearance::colorField('dot_inactive', 'dot-inactive', '#72727c'),
            ['key' => 'dot_size', 'type' => SectionSchema::NUMBER, 'label' => trans('admin::storefront.dot-size'), 'max' => 24, 'fallback' => 12],
            SectionAppearance::selectField('dot_shape', 'dot-shape', ['rounded', 'square']),
            [
                'key' => 'layout',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.layout'),
                'options' => [
                    'slider' => $this->getTitle(),
                    'grid' => trans('admin::storefront.grid'),
                ],
            ],
            [
                'key' => 'images',
                'type' => SectionSchema::REPEATER,
                'label' => $this->label('slider'),
                'add_label' => $this->label('slider-add-btn'),
                'max' => 24,
                'fields' => [
                    ['key' => 'image', 'type' => SectionSchema::IMAGE, 'label' => $this->label('slider-image')],
                    ['key' => 'title', 'type' => SectionSchema::TEXT, 'label' => $this->label('image-title')],
                    ['key' => 'alt', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.image-alt')],
                    ...SectionAppearance::imageFocusFields(),
                    ['key' => 'link', 'type' => SectionSchema::TEXT, 'label' => $this->label('link')],
                ],
            ],
        ];
    }

    /**
     * Clear the link of any slide whose scheme could run script.
     */
    public function sanitize(array $options): array
    {
        $options = SectionAppearance::sanitize($options) + SectionPlacement::sanitize($options) + $options;
        $options['transition'] = in_array($options['transition'] ?? null, ['slide', 'fade', 'none'], true) ? $options['transition'] : 'slide';
        $options['transition_ms'] = is_numeric($options['transition_ms'] ?? null) ? max(0, min(2000, (int) $options['transition_ms'])) : 700;
        $options['autoplay_seconds'] = is_numeric($options['autoplay_seconds'] ?? null) ? max(0, min(30, (int) $options['autoplay_seconds'])) : 5;
        $options['dot_active'] = SectionAppearance::color($options['dot_active'] ?? null);
        $options['dot_inactive'] = SectionAppearance::color($options['dot_inactive'] ?? null);
        $options['dot_size'] = is_numeric($options['dot_size'] ?? null) ? max(0, min(24, (int) $options['dot_size'])) : null;
        $options['dot_shape'] = ($options['dot_shape'] ?? null) === 'square' ? 'square' : 'rounded';

        if (array_key_exists('layout', $options)) {
            $options['layout'] = $options['layout'] === 'grid' ? 'grid' : 'slider';
        }

        if (! is_array($options['images'] ?? null)) {
            return $options;
        }

        foreach ($options['images'] as $index => $image) {
            if (! is_array($image)) {
                unset($options['images'][$index]);

                continue;
            }

            if (array_key_exists('focus', $image) || array_key_exists('focus_x', $image)) {
                $options['images'][$index] = SectionAppearance::imageFocus($image) + $image;
            }

            if (array_key_exists('link', $image)) {
                $options['images'][$index]['link'] = $this->sanitizeUrl($image['link']);
            }

            foreach (['title', 'alt', 'image'] as $field) {
                if (
                    array_key_exists($field, $image)
                    && ! is_string($image[$field])
                ) {
                    unset($options['images'][$index][$field]);
                }
            }
        }

        return $options;
    }
}
