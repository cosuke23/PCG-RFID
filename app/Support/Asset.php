<?php

namespace App\Support;

/**
 * URL for a file in public/ with its last-change time added (?v=...), so browsers
 * load the new file as soon as it changes instead of showing a cached old copy.
 */
class Asset
{
    public static function url(string $path): string
    {
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
