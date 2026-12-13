<?php

namespace Webkul\Product\Repositories;

use Webkul\Product\Contracts\ProductImage;

class ProductImageRepository extends ProductMediaRepository
{
    /**
     * Specify the model class name.
     */
    public function model(): string
    {
        return ProductImage::class;
    }

    /**
     * Save supplied focal coordinates and preserve existing ones on legacy payloads.
     */
    protected function mediaAttributes(array $meta): array
    {
        $focus = array_intersect_key($meta, ['focus_x' => true, 'focus_y' => true]);

        return array_map(function (mixed $value) {
            if (! is_int($value) && ! is_string($value)) {
                return null;
            }

            $position = filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 100],
            ]);

            return $position === false ? null : $position;
        }, $focus);
    }
}
