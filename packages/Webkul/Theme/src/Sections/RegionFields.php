<?php

namespace Webkul\Theme\Sections;

use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionSchema;

class RegionFields
{
    /**
     * Build the appearance controls shared by native regions and product cards.
     */
    public static function forArea(string $area): array
    {
        return array_merge(self::elementGroups($area), self::labelFields($area));
    }

    /**
     * Show the standard translation as a placeholder for an optional label.
     */
    protected static function labelFields(string $area): array
    {
        $fields = [];

        foreach (NativeLayout::LABELS[$area] ?? [] as $key => $definition) {
            [$translation, $limit] = $definition;
            $text = trans($translation);
            $fields[] = [
                'key' => 'label_'.$key,
                'type' => SectionSchema::TEXT,
                'label' => trans($definition[2] ?? $translation),
                'placeholder' => $text,
                'max' => $limit,
            ];
        }

        return $fields;
    }

    /**
     * Build nested editor groups for the elements exposed in an area.
     */
    protected static function elementGroups(string $area): array
    {
        $groups = [];

        if (isset(NativeLayout::DETAILS[$area])) {
            $groups[] = [
                'key' => 'order',
                'type' => SectionSchema::ORDER,
                'label' => trans('admin::storefront.layout'),
                'options' => collect(NativeLayout::DETAILS[$area])->mapWithKeys(fn ($key) => [
                    $key => trans(NativeLayout::ELEMENTS[$area][$key][0]),
                ])->all(),
            ];
        }

        foreach (NativeLayout::ELEMENTS[$area] ?? [] as $key => [$label, $maximumSize]) {
            $groups[] = SectionAppearance::elementFields($key, trans($label), $maximumSize);
        }

        return $groups;
    }
}
