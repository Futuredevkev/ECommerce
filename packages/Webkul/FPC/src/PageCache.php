<?php

namespace Webkul\FPC;

use Illuminate\Support\Facades\Cache;
use Spatie\ResponseCache\Facades\ResponseCache;

class PageCache
{
    /**
     * Serialize recursive file cache clears with a lock outside the directory being flushed.
     */
    public static function clear(): void
    {
        $store = config('responsecache.cache.store');

        if (config("cache.stores.{$store}.driver") !== 'file') {
            ResponseCache::clear();

            return;
        }

        Cache::build([
            'driver' => 'file',
            'path' => storage_path('framework/cache/response-locks'),
        ])->lock('clear', 60)->block(30, fn () => ResponseCache::clear());
    }
}
