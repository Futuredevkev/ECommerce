<?php

namespace Webkul\Shipping;

class PostcodeList
{
    /**
     * Whether a postcode is in a comma separated list of exact values, prefixes ending in `*`, or a lone
     * `*` for every address.
     */
    public static function matches(string $list, string $postcode): bool
    {
        $postcode = static::normalize($postcode);

        foreach (preg_split('/[\s,]+/', strtoupper($list), -1, PREG_SPLIT_NO_EMPTY) as $pattern) {
            if (
                $pattern === '*'
                || $pattern === $postcode
            ) {
                return true;
            }

            if (
                str_ends_with($pattern, '*')
                && str_starts_with($postcode, substr($pattern, 0, -1))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * A postcode without spaces and in capitals, as the lists are compared.
     */
    public static function normalize(string $postcode): string
    {
        return preg_replace('/\s+/', '', strtoupper($postcode));
    }
}
