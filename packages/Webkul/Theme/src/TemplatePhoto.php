<?php

namespace Webkul\Theme;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class TemplatePhoto
{
    /**
     * Copy a bundled image into its section for subsequent editing.
     */
    public static function install(string $directory, string $code): string
    {
        if (! isset(StorefrontTemplates::DESIGNS[$code])) {
            throw new RuntimeException('Unknown storefront photo.');
        }

        $path = $directory.'/'.Str::random(40).'.webp';

        if (! Storage::put($path, file_get_contents(public_path("themes/shop/designs/{$code}.webp")))) {
            throw new RuntimeException('Unable to install a storefront photo.');
        }

        return $path;
    }
}
