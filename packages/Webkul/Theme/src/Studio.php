<?php

namespace Webkul\Theme;

class Studio
{
    /**
     * Components accepted in a composition.
     */
    public const TYPES = ['box', 'columns', 'text', 'image', 'button', 'video', 'products', 'carousel', 'space', 'icon'];

    /**
     * Stable storefront targets, independent of the chosen theme preset.
     */
    public const TARGETS = [
        'header' => 'header.storefront-section',
        'menu' => 'header nav',
        'footer' => 'footer',
        'page' => '#main',
        'heading' => '#main h1',
        'banner' => '[data-cover]',
        'banner-title' => '[data-cover] h2',
        'banner-image' => '[data-cover] img',
        'grid' => ':is([data-product-grid],.storefront-catalog-items[data-layout=grid])',
        'card' => '.storefront-card',
        'photo' => '.storefront-card img',
        'title' => '[data-card-title]',
        'price' => '.storefront-card-price',
        'product-price' => '[data-storefront-area=product] .storefront-price:not(.storefront-card-price)',
        'fields' => '#main :is(input,select,textarea)',
        'actions' => '#main button',
    ];

    /**
     * Numeric limits or enumerated values shared with the inspector.
     */
    public const PROPERTIES = [
        'color' => 'color', 'background-color' => 'color',
        'font-size' => [10, 120], 'font-family' => ['serif', 'sans-serif', 'monospace', 'system-ui'],
        'font-weight' => ['400', '500', '600', '700', '900'],
        'text-align' => ['start', 'center', 'end'],
        'border-radius' => [0, 150], 'border-width' => [0, 20], 'border-color' => 'color',
        'shadow' => [0, 60], 'padding' => [0, 100], 'margin-block' => [0, 200],
        'width' => [5, 100], 'height' => [16, 1200], 'columns' => [1, 6],
        'gap' => [0, 96], 'align-items' => ['start', 'center', 'end', 'stretch'],
        'justify-content' => ['start', 'center', 'end', 'space-between', 'space-around'],
        'order' => [-50, 50], 'object-fit' => ['contain', 'cover', 'fill'],
        'x' => [0, 95], 'y' => [0, 1000], 'z-index' => [0, 50],
        'opacity' => [10, 100], 'hidden' => [0, 1], 'animation' => ['fade', 'rise'],
        'hover' => ['lift', 'dim'],
    ];

    /**
     * Limit layout changes on native business controls.
     */
    public static function allowed(string $type): array
    {
        if (in_array($type, self::TYPES, true)) {
            return self::PROPERTIES;
        }

        $keys = ['color', 'background-color', 'font-size', 'font-family', 'font-weight', 'text-align', 'border-radius', 'border-color', 'border-width', 'shadow'];

        $keys = array_merge($keys, match ($type) {
            'grid' => ['columns', 'gap'],
            'photo', 'banner-image' => ['height', 'object-fit'],
            'title', 'price' => ['order', 'margin-block'],
            'banner', 'card', 'footer', 'menu' => ['padding', 'margin-block', 'hover', 'animation'],
            default => [],
        });

        return array_intersect_key(self::PROPERTIES, array_flip($keys));
    }

    /**
     * Normalize untrusted documents and allow only preceding containers as parents.
     */
    public static function clean(mixed $input, ?string $directory = null): array
    {
        $layers = $parents = [];

        foreach (array_slice(is_array($input) ? $input : [], 0, 120) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $type = $row['type'] ?? null;
            $id = $row['id'] ?? null;

            if (
                ! is_string($id)
                || ! preg_match('/^[a-z0-9-]{1,48}$/D', $id)
                || isset($layers[$id])
                || ! is_string($type)
                || (! isset(self::TARGETS[$type]) && ! in_array($type, self::TYPES, true))
            ) {
                continue;
            }

            $path = $row['path'] ?? '*';

            if (
                ! is_string($path)
                || ! preg_match('~^(?:\*|/[\pL\pN\pM/_-]{0,254})$~uD', $path)
            ) {
                continue;
            }

            $parent = $row['parent'] ?? '';
            if (
                ! is_string($parent)
                || ! isset($parents[$parent])
                || isset(self::TARGETS[$type])
            ) {
                $parent = '';
            }

            if (in_array($type, ['box', 'columns'], true)) {
                $parents[$id] = true;
            }

            $url = $row['url'] ?? '';
            $text = $row['text'] ?? '';
            $url = self::url($type, $url);

            if (
                $directory !== null
                && $type !== 'button'
                && ! str_starts_with($url, $directory)
            ) {
                $url = '';
            }

            $layers[$id] = [
                'id' => $id,
                'type' => $type,
                'path' => $parent ? $layers[$parent]['path'] : $path,
                'parent' => $parent,
                'after' => (bool) ($row['after'] ?? false),
                'locked' => (bool) ($row['locked'] ?? false),
                'text' => is_string($text) ? mb_substr($text, 0, 2000) : '',
                'url' => $url,
            ];

            foreach (['base', 'desktop', 'mobile'] as $device) {
                $styles = $row[$device] ?? [];
                $layers[$id][$device] = [];

                foreach (self::allowed($type) as $key => $rule) {
                    $value = is_array($styles) ? ($styles[$key] ?? null) : null;

                    if (! is_numeric($value) && ! is_string($value)) {
                        continue;
                    }

                    if ($rule === 'color') {
                        if (preg_match('/^#[a-f0-9]{6}$/iD', (string) $value)) {
                            $layers[$id][$device][$key] = $value;
                        }
                    } elseif (is_int($rule[0])) {
                        if (is_numeric($value)) {
                            $layers[$id][$device][$key] = max($rule[0], min($rule[1], (int) $value));
                        }
                    } elseif (in_array((string) $value, $rule, true)) {
                        $layers[$id][$device][$key] = (string) $value;
                    }
                }
            }
        }

        return array_values($layers);
    }

    /**
     * Keep named snapshots within the same bounded document format.
     */
    public static function versions(mixed $input, ?string $directory = null): array
    {
        $versions = [];
        $remaining = 480;

        foreach (array_slice(is_array($input) ? $input : [], 0, 12) as $row) {
            if (
                ! is_array($row)
                || ! is_string($row['name'] ?? null)
                || ! is_array($row['layers'] ?? null)
                || count($row['layers']) > $remaining
            ) {
                continue;
            }

            $layers = self::clean($row['layers'], $directory);
            $remaining -= count($layers);
            $versions[] = ['name' => mb_substr($row['name'], 0, 80), 'layers' => $layers];
        }

        return $versions;
    }

    /**
     * Compile only validated declarations for the current page.
     */
    public static function css(array $layers): string
    {
        $css = '';

        foreach (self::clean($layers) as $layer) {
            $selector = self::TARGETS[$layer['type']] ?? '[data-layer="'.$layer['id'].'"]';

            foreach (['desktop' => 'min-width:768px', 'mobile' => 'width < 768px'] as $device => $query) {
                $styles = array_replace($layer['base'], $layer[$device]);
                $rules = $extra = $motion = '';

                foreach ($styles as $key => $value) {
                    if ($key === 'columns' && in_array($layer['type'], ['products', 'carousel'], true)) {
                        $extra .= $selector." .storefront-catalog-items{--catalog-columns:{$value}!important}";

                        continue;
                    }

                    $rules .= match ($key) {
                        'x', 'y', 'hover', 'animation' => '',
                        'hidden' => $value ? 'display:none!important;' : '',
                        'shadow' => "box-shadow:0 4px {$value}px #0003!important;",
                        'columns' => "display:grid!important;grid-template-columns:repeat({$value},minmax(0,1fr))!important;",
                        'border-width' => "border-style:solid;border-width:{$value}px!important;",
                        'width', 'opacity' => "{$key}:{$value}%!important;",
                        'order', 'z-index' => "{$key}:{$value}!important;",
                        default => "{$key}:".$value.(is_int($value) ? 'px' : '').'!important;',
                    };
                }

                if (isset($styles['x']) || isset($styles['y'])) {
                    $x = $styles['x'] ?? 0;
                    $y = $styles['y'] ?? 0;
                    $rules .= "grid-area:1/1;align-self:start;justify-self:start;margin-left:{$x}%;margin-top:{$y}px;max-width:calc(100% - {$x}%);";
                }

                if (isset($styles['animation'])) {
                    $motion .= $selector.'{animation:studio-'.$styles['animation'].' .45s ease-out}';
                }

                if (isset($styles['hover'])) {
                    $motion .= $selector.':hover{'.($styles['hover'] === 'lift' ? 'translate:0 -3px' : 'filter:brightness(.85)').'}';
                }

                $css .= "@media ({$query}){{$selector}{{$rules}}{$extra}@media(prefers-reduced-motion:no-preference){{$motion}}}";
            }
        }

        return $css;
    }

    /**
     * Accept site links and stored section media of the matching kind.
     */
    protected static function url(string $type, mixed $url): string
    {
        if (! is_string($url)) {
            return '';
        }

        $pattern = match ($type) {
            'button' => '~^/(?!/)[a-zA-Z0-9_./%-]{1,512}$~D',
            'image' => '~^themes/[\w-]+/sections/\d+/[a-zA-Z0-9]+\.webp$~D',
            'video' => '~^themes/[\w-]+/sections/\d+/[a-zA-Z0-9]+\.(?:webm|mp4)$~D',
            default => null,
        };

        return $pattern && preg_match($pattern, $url) ? $url : '';
    }
}
