<?php

namespace Webkul\Theme\Sections;

use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionPlacement;
use Webkul\Theme\SectionSchema;

class Hero extends SectionType
{
    /**
     * The storefront compositions available in the editor.
     */
    protected const LAYOUTS = ['center', 'split', 'stack', 'full-width-image', 'split-full-width-mobile'];

    /**
     * Code the section is stored under.
     */
    protected string $code = 'hero';

    /**
     * Translation key of the name the editor shows.
     */
    protected ?string $title = 'admin::storefront.hero';

    /**
     * The editable content and presentation of the hero.
     */
    public function getFields(): array
    {
        return [
            ['key' => 'title', 'type' => SectionSchema::TEXT, 'label' => $this->label('filter-title')],
            ['key' => 'description', 'type' => SectionSchema::TEXTAREA, 'label' => trans('admin::storefront.description')],
            ['key' => 'image', 'type' => SectionSchema::IMAGE, 'label' => trans('admin::storefront.image')],
            ['key' => 'alt', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.image-alt')],
            ['key' => 'focus_x', 'type' => SectionSchema::NUMBER, 'label' => trans('admin::storefront.image-focus-horizontal'), 'max' => 100, 'fallback' => 50],
            ['key' => 'focus', 'type' => SectionSchema::NUMBER, 'label' => trans('admin::storefront.image-focus'), 'max' => 100, 'fallback' => 50],
            ['key' => 'link', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.link')],
            ['key' => 'link_label', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.link-label')],
            ...SectionPlacement::fields(),
            ...SectionAppearance::fields(),
            SectionAppearance::elementFields('title_appearance', $this->label('filter-title')),
            SectionAppearance::elementFields('description_appearance', trans('admin::storefront.description'), 48),
            SectionAppearance::elementFields('link_appearance', trans('admin::storefront.link-label'), 32),
            [
                'key' => 'layout',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.layout'),
                'options' => collect(self::LAYOUTS)
                    ->mapWithKeys(fn ($key) => [$key => trans('admin::storefront.'.$key)])
                    ->all(),
            ],
            [
                'key' => 'style',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.palette'),
                'options' => collect(['terracotta', 'olive', 'ink', 'sand', 'slate', 'cobalt', 'forest', 'plum'])
                    ->mapWithKeys(fn ($key) => [$key => trans('admin::storefront.'.$key)])
                    ->all(),
            ],
        ];
    }

    /**
     * Keep text, supported links, and known layout values from the editor.
     */
    public function sanitize(array $options): array
    {
        $image = $this->text($options['image'] ?? null, 255);
        $style = $options['style'] ?? null;

        return [
            'title' => $this->text($options['title'] ?? null, 160),
            'description' => $this->text($options['description'] ?? null, 1600),
            'image' => preg_match('~\Athemes/[a-zA-Z0-9_-]+/sections/[0-9]+/[a-zA-Z0-9]+\.webp\z~', $image) ? $image : '',
            'alt' => $this->text($options['alt'] ?? null, 255),
            'focus_x' => is_numeric($options['focus_x'] ?? null) ? max(0, min(100, (int) $options['focus_x'])) : 50,
            'focus' => is_numeric($options['focus'] ?? null) ? max(0, min(100, (int) $options['focus'])) : 50,
            'link' => $this->sanitizeUrl($this->text($options['link'] ?? null, 2048)),
            'link_label' => $this->text($options['link_label'] ?? null, 80),
            'title_appearance' => SectionAppearance::sanitizeElement($options['title_appearance'] ?? null),
            'description_appearance' => SectionAppearance::sanitizeElement($options['description_appearance'] ?? null, 48),
            'link_appearance' => SectionAppearance::sanitizeElement($options['link_appearance'] ?? null, 32),
            'style' => in_array($style, ['terracotta', 'olive', 'ink', 'sand', 'slate', 'cobalt', 'forest', 'plum'], true) ? $style : 'ink',
            'layout' => in_array($options['layout'] ?? null, self::LAYOUTS, true) ? $options['layout'] : 'center',
        ] + SectionAppearance::sanitize($options) + SectionPlacement::sanitize(array_intersect_key($options, ['placement' => true, 'page_path' => true]));
    }

    /**
     * Populate the element controls for older saved hero sections.
     */
    public function prepareForEditor(array $options): array
    {
        return $this->sanitize($options);
    }

    /**
     * Bound each text value before writing it to the design.
     */
    protected function text(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
    }
}
