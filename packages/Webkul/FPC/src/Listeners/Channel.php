<?php

namespace Webkul\FPC\Listeners;

use Webkul\FPC\PageCache;

class Channel
{
    /**
     * After channel update.
     *
     * @param  \Webkul\Core\Contracts\Channel  $channel
     * @return void
     */
    public function afterUpdate($channel)
    {
        PageCache::clear();
    }
}
