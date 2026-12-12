<?php

namespace Webkul\Shop\CacheFilters;

use Illuminate\Image\Image;

class Hero
{
    /**
     * Limit hero images while preserving their aspect ratio and the editor's crop range.
     */
    public function applyFilter(Image $image): Image
    {
        return $image->width() > 1280 ? $image->scale(width: 1280) : $image;
    }
}
