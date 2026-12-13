<?php

namespace Webkul\Shop\CacheFilters;

class ProductFrameThumbnail extends ProductFrame
{
    /**
     * The largest dimension to send to a gallery thumbnail.
     */
    protected int $maximumSize = 200;
}
