<?php

namespace Webkul\Theme\Sections;

use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionSchema;

class Brand extends SectionType
{
    /**
     * The brand variants and their accessible palette pairs.
     */
    public const PALETTES = [
        'terracotta' => ['#843721', '#fff7e8'],
        'olive' => ['#34401a', '#f4f6e8'],
        'ink' => ['#212124', '#fdf8ef'],
        'sand' => ['#594034', '#faf0e3'],
        'slate' => ['#222b3c', '#f4f7ff'],
        'cobalt' => ['#153c92', '#f4f7ff'],
        'forest' => ['#1e4834', '#fff9e9'],
        'plum' => ['#592852', '#fff1f5'],
    ];

    /**
     * Code the section is stored under.
     */
    protected string $code = 'brand';

    /**
     * Translation key of the name the editor shows.
     */
    protected ?string $title = 'admin::storefront.brand';

    /**
     * Keep a single brand section for the whole theme.
     */
    protected bool $singleton = true;

    /**
     * Keep the brand section out of the visual order.
     */
    protected bool $pinned = true;

    /**
     * Invalidate all storefront pages when the brand is published.
     */
    protected bool $layout = true;

    /**
     * Return the fields the shared section editor can draw.
     */
    public function getFields(): array
    {
        $bodyFont = SectionAppearance::fontField('font', 'font');
        $bodyFont['options']['serif'] = trans('admin::storefront.serif');

        return [
            ['key' => 'logo', 'type' => SectionSchema::IMAGE, 'label' => trans('admin::storefront.logo')],
            ['key' => 'favicon', 'type' => SectionSchema::IMAGE, 'label' => trans('admin::storefront.favicon')],
            $this->picker('palette', array_keys(self::PALETTES)),
            ['key' => 'primary', 'type' => SectionSchema::COLOR, 'label' => trans('admin::storefront.primary-color'), 'fallback' => '#060c3b'],
            ['key' => 'background', 'type' => SectionSchema::COLOR, 'label' => trans('admin::storefront.background-color'), 'fallback' => '#ffffff'],
            $bodyFont,
            SectionAppearance::fontField('heading_font', 'heading-font'),
            $this->picker('corners', ['default', 'square', 'rounded']),
            $this->picker('spacing', ['default', 'compact', 'roomy']),
        ];
    }

    /**
     * Accept only uploaded media paths and supported token values.
     */
    public function sanitize(array $options): array
    {
        return [
            'logo' => $this->image($options['logo'] ?? null),
            'favicon' => $this->image($options['favicon'] ?? null),
            'palette' => in_array($options['palette'] ?? null, array_keys(self::PALETTES), true) ? $options['palette'] : '',
            'primary' => SectionAppearance::color($options['primary'] ?? null),
            'background' => SectionAppearance::color($options['background'] ?? null),
            'font' => ($options['font'] ?? null) === 'serif' ? 'serif' : SectionAppearance::font($options['font'] ?? null),
            'heading_font' => SectionAppearance::font($options['heading_font'] ?? null),
            'corners' => in_array($options['corners'] ?? null, ['square', 'rounded'], true) ? $options['corners'] : 'default',
            'spacing' => in_array($options['spacing'] ?? null, ['compact', 'roomy'], true) ? $options['spacing'] : 'default',
        ];
    }

    /**
     * Get the current brand once for the storefront layout and its children.
     */
    public function current(): array
    {
        $attributes = request()->attributes;

        if (! $attributes->has(self::class)) {
            $channel = core()->getCurrentChannel();
            $section = app(SectionRepository::class)->findOneOfType(
                $this->code,
                $channel->id,
                $channel->theme ?: config('themes.shop-default'),
                app()->getLocale(),
            );

            $attributes->set(self::class, $section ? $this->sanitize($section->options ?? []) : []);
        }

        return $attributes->get(self::class);
    }

    /**
     * Resolve the published logo or the fallback configured on the channel.
     */
    public function logo(): string
    {
        return bagisto_theme_storage()->url($this->current()['logo'] ?? null)
            ?? core()->getCurrentChannel()->logo_url
            ?? bagisto_asset('images/logo.svg');
    }

    /**
     * Identify the shop logo on both storefront and purchase screens.
     */
    public function logoAlt(): string
    {
        $channel = core()->getCurrentChannel();

        return $channel->logo_alt
            ?: (filled($this->current()['logo'] ?? null) ? $channel->name : config('app.name'));
    }

    /**
     * Resolve an optional custom palette over the existing theme defaults.
     */
    public function palette(array $brand): ?array
    {
        $preset = self::PALETTES[$brand['palette'] ?? ''] ?? null;

        if (! $preset && empty($brand['primary']) && empty($brand['background'])) {
            return null;
        }

        return [
            ($brand['primary'] ?? '') ?: ($preset[0] ?? '#060c3b'),
            ($brand['background'] ?? '') ?: ($preset[1] ?? '#ffffff'),
        ];
    }

    /**
     * Build a labelled selector from a set of allowed values.
     */
    protected function picker(string $key, array $values): array
    {
        return [
            'key' => $key,
            'type' => SectionSchema::SELECT,
            'label' => trans('admin::storefront.'.$key),
            'options' => collect($values)
                ->mapWithKeys(fn ($value) => [$value => trans('admin::storefront.'.$value)])
                ->all(),
        ];
    }

    /**
     * Keep a path from the section media uploader.
     */
    protected function image(mixed $value): string
    {
        return is_string($value) && preg_match('~\Athemes/[a-zA-Z0-9_-]+/sections/[0-9]+/[a-zA-Z0-9]+\.webp\z~', $value)
            ? $value
            : '';
    }
}
