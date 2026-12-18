<?php

namespace Webkul\Theme;

use Illuminate\Support\Collection;

class StudioTarget
{
    /**
     * Repeating screens that can inherit edits across different slugs.
     */
    public const FAMILIES = ['product', 'category', 'content', 'account'];

    /**
     * Address visual HTML nodes only, never executable or metadata nodes.
     */
    public const TAGS = [
        'a', 'abbr', 'address', 'article', 'aside', 'b', 'blockquote', 'button', 'caption', 'code',
        'dd', 'del', 'details', 'dialog', 'div', 'dl', 'dt', 'em', 'fieldset', 'figure', 'figcaption',
        'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'img', 'input',
        'ins', 'label', 'legend', 'li', 'main', 'mark', 'nav', 'ol', 'output', 'p', 'picture', 'pre',
        'progress', 's', 'section', 'select', 'small', 'span', 'strong', 'sub', 'summary', 'sup', 'svg',
        'table', 'tbody', 'td', 'textarea', 'tfoot', 'th', 'thead', 'time', 'tr', 'u', 'ul', 'video',
    ];

    /**
     * Allow only storefront roots emitted by the shared layout and section renderers.
     */
    public const ROOT_PATTERN = '^(?:header|desktop|mobile|topbar|footer|cookie|page|intro|related|after|detail-(?:title|price|description)|(?:section|services)-[1-9][0-9]{0,18}|(?:(?:section-[1-9][0-9]{0,18}|related|page|intro)\.)?(?:card|list)-[1-9][0-9]{0,18})$';

    /**
     * Compile a bounded structural address. Never interpolate an imported CSS selector.
     */
    public static function selector(mixed $address): ?string
    {
        if (! is_string($address) || strlen($address) > 768) {
            return null;
        }

        $parts = explode('/', $address);
        $root = array_shift($parts);

        if (
            ! preg_match('~'.self::ROOT_PATTERN.'~D', $root)
            || count($parts) > 48
        ) {
            return null;
        }

        $selector = implode(' ', array_map(fn ($anchor) => '[data-studio-root="'.$anchor.'"]', explode('.', $root)));

        foreach ($parts as $part) {
            if (
                ! preg_match('/^([a-z0-9]+):([1-9][0-9]{0,3})$/D', $part, $match)
                || ! in_array($match[1], self::TAGS, true)
            ) {
                return null;
            }

            $selector .= ' > '.$match[1].':nth-of-type('.$match[2].')';
        }

        return $selector;
    }

    /**
     * Resolve shared, page-family and individual edits in increasing precedence.
     */
    public static function layers(array $layers, ?string $area, string $path): Collection
    {
        $scopes = ['*' => 0, $path => 2];

        if (in_array($area, self::FAMILIES, true)) {
            $scopes['@'.$area] = 1;
        }

        return collect($layers)
            ->filter(fn ($layer) => isset($scopes[$layer['path']]))
            ->sortBy(fn ($layer) => $scopes[$layer['path']]);
    }
}
