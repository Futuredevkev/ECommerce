<?php

namespace Webkul\FPC\Listeners;

use Webkul\FPC\PageCache;

class CoreConfig
{
    /**
     * After core configuration update.
     *
     * @return void
     */
    public function afterUpdate()
    {
        PageCache::clear();
    }
}
