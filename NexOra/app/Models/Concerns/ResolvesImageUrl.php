<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Turns the stored image_path into a browser URL, whatever way it was saved:
 *  - full URL                         → used as is
 *  - "images/..." or "img/..."       → file inside public/
 *  - "storage/..."                    → public/storage symlink
 *  - "rooms/abc.png" (storage disk)   → public/storage/rooms/abc.png
 */
trait ResolvesImageUrl
{
    public function getUrlAttribute(): ?string
    {
        $path = trim((string) $this->image_path);

        if ($path === '') {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://', '//'])) {
            return $path;
        }

        $path = ltrim(str_replace('\\', '/', $path), '/');

        if (Str::startsWith($path, ['images/', 'img/', 'storage/'])) {
            return asset($path);
        }

        return asset('storage/' . $path);
    }
}
