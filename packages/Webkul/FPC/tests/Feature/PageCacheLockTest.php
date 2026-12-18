<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Spatie\ResponseCache\Facades\ResponseCache;
use Webkul\FPC\PageCache;

// ============================================================================
// Concurrent Cache Invalidation
// ============================================================================

it('keeps the file lock during a flush and releases it even if clearing fails', function () {
    $root = Storage::fake('publication')->path('');
    $previous = app()->storagePath();
    app()->useStoragePath($root);

    config(['responsecache.cache.store' => 'file']);

    $contender = Cache::build([
        'driver' => 'file',
        'path' => storage_path('framework/cache/response-locks'),
    ])->lock('clear', 60);

    ResponseCache::shouldReceive('clear')->once()->andReturnUsing(function () use ($contender) {
        expect($contender->get())->toBeFalse();

        throw new RuntimeException('Interrupted flush');
    });

    try {
        expect(fn () => PageCache::clear())->toThrow(RuntimeException::class, 'Interrupted flush');

        expect($contender->get())->toBeTrue();
    } finally {
        $contender->release();

        app()->useStoragePath($previous);
    }
});
