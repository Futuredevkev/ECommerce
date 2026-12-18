<?php

namespace Webkul\Theme\Sections;

use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionPlacement;
use Webkul\Theme\SectionSchema;
use Webkul\Theme\StorefrontTemplates;

class Hero extends SectionType
{
    /**
     * The storefront compositions available in the editor.
     */
    protected const LAYOUTS = ['overlay', 'center', 'split', 'stack', 'full-width-image', 'split-full-width-mobile'];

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
            ...SectionAppearance::imageFocusFields(),
            ...$this->compositionFields(),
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
                    ->mapWithKeys(fn ($key) => [$key => $key === 'overlay' ? trans('admin::storefront.image').' + '.trans('admin::storefront.hero') : trans('admin::storefront.'.$key)])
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
        $style = $options['style'] ?? null;

        return [
            'design' => is_string($options['design'] ?? null) && isset(StorefrontTemplates::DESIGNS[$options['design']]) ? $options['design'] : '',
            'title' => $this->text($options['title'] ?? null, 160),
            'description' => $this->text($options['description'] ?? null, 1600),
            'image' => $this->uploadedImage($options['image'] ?? null),
            'alt' => $this->text($options['alt'] ?? null, 255),
            ...SectionAppearance::imageFocus($options),
            ...$this->composition($options),
            'link' => $this->sanitizeUrl($this->text($options['link'] ?? null, 2048)),
            'link_label' => $this->text($options['link_label'] ?? null, 80),
            'title_appearance' => SectionAppearance::sanitizeElement($options['title_appearance'] ?? null),
            'description_appearance' => SectionAppearance::sanitizeElement($options['description_appearance'] ?? null, 48),
            'link_appearance' => SectionAppearance::sanitizeElement($options['link_appearance'] ?? null, 32),
            'style' => in_array($style, ['terracotta', 'olive', 'ink', 'sand', 'slate', 'cobalt', 'forest', 'plum'], true) ? $style : 'ink',
            'layout' => in_array($options['layout'] ?? null, self::LAYOUTS, true) ? $options['layout'] : 'center',
        ] + SectionAppearance::sanitize($options) + SectionPlacement::sanitize(array_intersect_key($options, [
            'placement' => true,
            'placement_position' => true,
            'page_path' => true,
            'anchor' => true,
        ]));
    }

    /**
     * Populate the element controls for older saved hero sections.
     */
    public function prepareForEditor(array $options): array
    {
        return $this->sanitize($options);
    }

    /**
     * Offer responsive controls with inheritance from the desktop layout.
     */
    protected function compositionFields(): array
    {
        $fields = [];
        $default = trans('admin::storefront.default');

        foreach (['', 'mobile_'] as $prefix) {
            $device = trans('admin::storefront.'.($prefix ? 'mobile' : 'desktop')).' · ';
            $fields[] = ['key' => $prefix.'align_x', 'type' => SectionSchema::SELECT, 'label' => $device.trans('admin::storefront.alignment').' ↔', 'options' => [
                'auto' => $default, 'start' => trans('admin::storefront.align-left'), 'center' => trans('admin::storefront.center'), 'end' => trans('admin::storefront.align-right'),
            ]];
            $fields[] = ['key' => $prefix.'align_y', 'type' => SectionSchema::SELECT, 'label' => $device.trans('admin::storefront.alignment').' ↕', 'options' => [
                'auto' => $default, 'start' => '↑', 'center' => trans('admin::storefront.center'), 'end' => '↓',
            ]];
            $fields[] = ['key' => $prefix.'inset', 'type' => SectionSchema::NUMBER, 'label' => $device.trans('admin::storefront.spacing').' (px)', 'max' => 160, 'optionalOverride' => true];
        }

        foreach (SectionAppearance::imageFocusFields() as $field) {
            $fields[] = ['key' => 'mobile_'.$field['key'], 'label' => $device.$field['label'], 'optionalOverride' => true] + $field;
        }

        return $fields;
    }

    /**
     * Keep only safe CSS keywords and bounded numeric overrides.
     */
    protected function composition(array $options): array
    {
        $values = [];

        foreach (['align_x', 'align_y', 'mobile_align_x', 'mobile_align_y'] as $key) {
            $values[$key] = in_array($options[$key] ?? null, ['start', 'center', 'end'], true) ? $options[$key] : 'auto';
        }

        foreach (['inset' => 160, 'mobile_inset' => 160, 'mobile_focus' => 100, 'mobile_focus_x' => 100] as $key => $limit) {
            $values[$key] = is_numeric($options[$key] ?? null) ? max(0, min($limit, (int) $options[$key])) : null;
        }

        return $values;
    }

    /**
     * Bound each text value before writing it to the design.
     */
    protected function text(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
    }
}
