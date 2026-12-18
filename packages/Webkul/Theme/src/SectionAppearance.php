<?php

namespace Webkul\Theme;

use Illuminate\Support\Arr;

class SectionAppearance
{
    /**
     * Storefront typefaces and platform fallbacks.
     */
    public const FONTS = [
        'system' => 'system-ui, sans-serif',
        'poppins' => 'Poppins, system-ui, sans-serif',
        'dm-serif' => 'DM Serif Display, Georgia, serif',
        'georgia' => 'Georgia, serif',
        'trebuchet' => 'Trebuchet MS, sans-serif',
        'monospace' => 'ui-monospace, monospace',
    ];

    /**
     * Offer visual settings shared by all supported section types.
     */
    public static function fields(): array
    {
        return [
            self::colorField('section_background', 'background-color', '#ffffff'),
            self::colorField('section_foreground', 'text-color', '#171717'),
            self::fontField('section_font', 'font'),
            self::selectField('section_weight', 'font-weight', ['default', 'regular', 'bold']),
            [
                'key' => 'section_spacing',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.spacing'),
                'options' => collect(['default', 'compact', 'roomy'])
                    ->mapWithKeys(fn ($value) => [$value => trans('admin::storefront.'.$value)])->all(),
            ],
        ];
    }

    /**
     * Describe a group of overrides for a heading, body text, or action.
     */
    public static function elementFields(string $key, string $label, int $maximumSize = 96): array
    {
        return [
            'key' => $key,
            'type' => SectionSchema::GROUP,
            'label' => $label,
            'fields' => [
                self::colorField('background', 'background-color', '#ffffff'),
                self::colorField('foreground', 'text-color', '#171717'),
                self::fontField('font', 'font'),
                self::selectField('weight', 'font-weight', ['default', 'regular', 'bold']),
                ...self::layoutFields(),
                self::numberField('font_size', 'font-size-desktop', 12, $maximumSize),
                self::numberField('font_size_mobile', 'font-size-mobile', 12, min($maximumSize, 64)),
                self::numberField('radius', 'corner-radius', 0, 64),
            ],
        ];
    }

    /**
     * Share alignment and vertical spacing controls across all editable elements.
     */
    public static function layoutFields(): array
    {
        $fields = [];

        foreach (['' => 'desktop', '_mobile' => 'mobile'] as $suffix => $device) {
            $label = trans('admin::storefront.'.$device);
            $fields[] = [
                'key' => 'align'.$suffix,
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::storefront.alignment').' · '.$label,
                'options' => [
                    'default' => trans('admin::storefront.default'),
                    'left' => trans('admin::storefront.align-left'),
                    'center' => trans('admin::storefront.center'),
                    'right' => trans('admin::storefront.align-right'),
                ],
            ];
            $field = self::numberField('spacing'.$suffix, 'spacing', 0, 96);
            $field['label'] .= ' · '.$label.' (px)';
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Offer a fixed list of localized design options.
     */
    public static function selectField(string $key, string $label, array $values): array
    {
        return [
            'key' => $key,
            'type' => SectionSchema::SELECT,
            'label' => trans('admin::storefront.'.$label),
            'options' => collect($values)
                ->mapWithKeys(fn ($value) => [$value => trans('admin::storefront.'.$value)])->all(),
        ];
    }

    /**
     * Describe a colour field handled by the shared editor.
     */
    public static function colorField(string $key, string $label, string $fallback): array
    {
        return ['key' => $key, 'type' => SectionSchema::COLOR, 'label' => trans('admin::storefront.'.$label), 'fallback' => $fallback];
    }

    /**
     * Describe an optional numeric override with the same bounds as the storefront.
     */
    public static function numberField(string $key, string $label, int $min, int $max): array
    {
        return [
            'key' => $key,
            'type' => SectionSchema::NUMBER,
            'label' => trans('admin::storefront.'.$label),
            'fallback' => trans('admin::storefront.default'),
            'min' => $min,
            'max' => $max,
            'optionalOverride' => true,
        ];
    }

    /**
     * Offer the two image focal points as percentages.
     */
    public static function imageFocusFields(): array
    {
        return [
            ['key' => 'focus_x', 'type' => SectionSchema::NUMBER, 'label' => trans('admin::storefront.image-focus-horizontal'), 'max' => 100, 'fallback' => 50],
            ['key' => 'focus', 'type' => SectionSchema::NUMBER, 'label' => trans('admin::storefront.image-focus'), 'max' => 100, 'fallback' => 50],
        ];
    }

    /**
     * Keep both focal points within the image.
     */
    public static function imageFocus(array $options): array
    {
        return [
            'focus_x' => is_numeric($options['focus_x'] ?? null) ? max(0, min(100, (int) $options['focus_x'])) : 50,
            'focus' => is_numeric($options['focus'] ?? null) ? max(0, min(100, (int) $options['focus'])) : 50,
        ];
    }

    /**
     * Build a style only when an image moves away from its default crop.
     */
    public static function imagePosition(array $options): ?string
    {
        ['focus_x' => $horizontal, 'focus' => $vertical] = self::imageFocus($options);

        return $horizontal === 50 && $vertical === 50 ? null : $horizontal.'% '.$vertical.'%';
    }

    /**
     * Offer fonts without accepting arbitrary CSS or remote font URLs.
     */
    public static function fontField(string $key, string $label): array
    {
        return [
            'key' => $key,
            'type' => SectionSchema::SELECT,
            'label' => trans('admin::storefront.'.$label),
            'options' => ['default' => trans('admin::storefront.default'), 'system' => trans('admin::storefront.system')]
                + ['poppins' => 'Poppins', 'dm-serif' => 'DM Serif Display', 'georgia' => 'Georgia', 'trebuchet' => 'Trebuchet MS', 'monospace' => trans('admin::storefront.monospace')],
        ];
    }

    /**
     * Keep only well-formed colours and known style tokens.
     */
    public static function sanitize(array $options): array
    {
        return [
            'section_background' => self::color($options['section_background'] ?? null),
            'section_foreground' => self::color($options['section_foreground'] ?? null),
            'section_font' => self::font($options['section_font'] ?? null),
            'section_weight' => self::weight($options['section_weight'] ?? null),
            'section_spacing' => in_array($options['section_spacing'] ?? null, ['compact', 'roomy'], true) ? $options['section_spacing'] : 'default',
        ];
    }

    /**
     * Keep only supported overrides for an individual element.
     */
    public static function sanitizeElement(mixed $options, int $maximumSize = 96): array
    {
        $options = is_array($options) ? $options : [];

        return [
            'background' => self::color($options['background'] ?? null),
            'foreground' => self::color($options['foreground'] ?? null),
            'font' => self::font($options['font'] ?? null),
            'weight' => self::weight($options['weight'] ?? null),
            'align' => self::alignment($options['align'] ?? null),
            'align_mobile' => self::alignment($options['align_mobile'] ?? null),
            'spacing' => self::optionalInteger($options['spacing'] ?? null, 0, 96),
            'spacing_mobile' => self::optionalInteger($options['spacing_mobile'] ?? null, 0, 96),
            'font_size' => self::optionalInteger($options['font_size'] ?? null, 12, $maximumSize),
            'font_size_mobile' => self::optionalInteger($options['font_size_mobile'] ?? null, 12, min($maximumSize, 64)),
            'radius' => self::optionalInteger($options['radius'] ?? null, 0, 64),
        ];
    }

    /**
     * Accept any six-digit hex colour.
     */
    public static function color(mixed $value): string
    {
        return is_string($value) && preg_match('/\A#[0-9a-f]{6}\z/i', $value) ? strtolower($value) : '';
    }

    /**
     * Resolve only names supplied by the editor.
     */
    public static function font(mixed $value): string
    {
        return is_string($value) && isset(self::FONTS[$value]) ? $value : 'default';
    }

    /**
     * Keep readable custom text or choose the higher contrast against a solid colour.
     */
    public static function foreground(string $color, string $preferred = ''): string
    {
        $background = self::luminance($color);

        if ($preferred !== '') {
            $text = self::luminance($preferred);
            $contrast = (max($background, $text) + 0.05) / (min($background, $text) + 0.05);

            if ($contrast >= 4.5) {
                return $preferred;
            }
        }

        return $background > 0.179 ? '#000000' : '#ffffff';
    }

    /**
     * Convert validated settings into the CSS properties used by a section or region.
     */
    public static function style(array $options): array
    {
        $appearance = self::sanitize($options);
        $background = $appearance['section_background'];
        $foreground = $background ? self::foreground($background, $appearance['section_foreground']) : $appearance['section_foreground'];
        $font = self::FONTS[$appearance['section_font']] ?? '';

        return [
            '--section-background: '.$background => filled($background),
            '--section-foreground: '.$foreground => filled($foreground),
            '--section-font: '.$font => filled($font),
        ];
    }

    /**
     * Apply element overrides ahead of the enclosing section's styles.
     */
    public static function elementStyle(array $appearance): array
    {
        $background = $appearance['background'];
        $foreground = $background ? self::foreground($background, $appearance['foreground']) : $appearance['foreground'];
        $font = self::FONTS[$appearance['font']] ?? '';
        $weight = ['regular' => 400, 'bold' => 700][$appearance['weight']] ?? '';
        $positions = ['left' => 'start', 'center' => 'center', 'right' => 'end'];
        $align = $positions[$appearance['align'] ?? ''] ?? '';
        $compact = $positions[$appearance['align_mobile'] ?? ''] ?? '';
        $spacing = $appearance['spacing'] ?? null;
        $compactSpacing = $appearance['spacing_mobile'] ?? null;
        $desktop = $appearance['font_size'] ?? null;
        $mobile = $appearance['font_size_mobile'] ?? null;
        $radius = $appearance['radius'] ?? null;

        return [
            'background-color: '.$background => filled($background),
            'color: '.$foreground => filled($foreground),
            'font-family: '.$font => filled($font),
            'font-weight: '.$weight => filled($weight),
            'text-align: '.$align => filled($align),
            '--storefront-align: '.$align => filled($align),
            '--storefront-align-mobile: '.$compact => filled($compact),
            '--storefront-spacing: '.$spacing.'px' => $spacing !== null,
            '--storefront-spacing-mobile: '.$compactSpacing.'px' => $compactSpacing !== null,
            '--storefront-font-size-desktop: '.(($desktop ?? 0) / 16).'rem' => $desktop !== null,
            '--storefront-font-size-mobile: '.(($mobile ?? 0) / 16).'rem' => $mobile !== null,
            'border-radius: '.$radius.'px' => $radius !== null,
        ];
    }

    /**
     * Serialize an element override for a Vue style binding.
     */
    public static function elementStyleString(mixed $options, int $maximumSize = 96): string
    {
        return Arr::toCssStyles(self::elementStyle(self::sanitizeElement($options, $maximumSize)));
    }

    /**
     * Convert a validated RGB value to relative luminance.
     */
    protected static function luminance(string $color): float
    {
        $linear = array_map(function (string $hex) {
            $channel = hexdec($hex) / 255;

            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));

        return $linear[0] * 0.2126 + $linear[1] * 0.7152 + $linear[2] * 0.0722;
    }

    /**
     * Accept whole numbers within the editor bounds or fall back to the theme.
     */
    protected static function optionalInteger(mixed $value, int $min, int $max): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return $number === false ? null : $number;
    }

    /**
     * Accept only the alignment choices exposed by the editor.
     */
    protected static function alignment(mixed $value): string
    {
        return in_array($value, ['left', 'center', 'right'], true) ? $value : 'default';
    }

    /**
     * Keep the original weight when the editor supplies no override.
     */
    protected static function weight(mixed $value): string
    {
        return in_array($value, ['regular', 'bold'], true) ? $value : 'default';
    }
}
