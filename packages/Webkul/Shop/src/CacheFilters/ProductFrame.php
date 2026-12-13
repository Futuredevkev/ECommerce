<?php

namespace Webkul\Shop\CacheFilters;

use Illuminate\Image\Image;

class ProductFrame
{
    /**
     * The largest dimension to send to a gallery image.
     */
    protected int $maximumSize = 1200;

    /**
     * Keep the whole image for framing in the storefront.
     */
    public function applyFilter(Image $image): Image
    {
        return $image->scale($this->maximumSize, $this->maximumSize);
    }
}
