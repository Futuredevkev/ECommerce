<?php

namespace Webkul\Product\Helpers;

class ProductWeight
{
    /**
     * Kilograms in one pound.
     */
    public const KILOGRAMS_PER_POUND = 0.45359237;

    /**
     * The weight unit configured for the given channel.
     */
    public static function unit(?string $channelCode = null): string
    {
        return core()->getConfigData('general.general.locale_options.weight_unit', $channelCode) === 'lbs' ? 'lbs' : 'kg';
    }

    /**
     * Display a stored kilogram weight in the channel's unit with form precision.
     */
    public static function display(mixed $kilograms, string $unit): mixed
    {
        if (! is_numeric($kilograms)) {
            return $kilograms;
        }

        $value = $unit === 'lbs' ? (float) $kilograms / self::KILOGRAMS_PER_POUND : (float) $kilograms;

        return self::decimal($value, 4);
    }

    /**
     * Convert an edited value to kilograms, preserving stored precision when the display value is unchanged.
     */
    public static function store(string|int|float $value, string $unit, mixed $original): string
    {
        if (is_numeric($original) && (float) $value === (float) self::display($original, $unit)) {
            return (string) $original;
        }

        return $unit === 'lbs' ? self::decimal((float) $value * self::KILOGRAMS_PER_POUND, 8) : (string) $value;
    }

    /**
     * Format a numeric input without grouping or a locale-specific decimal separator.
     */
    protected static function decimal(float $value, int $precision): string
    {
        return rtrim(rtrim(number_format($value, $precision, '.', ''), '0'), '.');
    }
}
