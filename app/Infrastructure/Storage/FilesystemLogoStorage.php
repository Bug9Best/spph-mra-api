<?php

namespace App\Infrastructure\Storage;

use App\Domain\Hospital\LogoStorage;

/**
 * Writes logos as `assets/images/logo_<time>.<ext>` under the asset root (config mra.asset_root).
 * Pointing the root at the legacy app's folder keeps its navbar showing the same logo while both apps run.
 */
final class FilesystemLogoStorage implements LogoStorage
{
    public function __construct(private string $root) {}

    public function store(string $contents, string $extension): string
    {
        $relative = 'assets/images/logo_'.time().'_'.bin2hex(random_bytes(3)).'.'.strtolower($extension);
        $target = $this->root.'/'.$relative;
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        file_put_contents($target, $contents);

        return $relative;
    }

    public function absolutePath(?string $logoPath): ?string
    {
        if ($logoPath === null || $logoPath === '' || str_contains($logoPath, '..')) {
            return null;
        }
        $path = $this->root.'/'.ltrim($logoPath, '/');

        return is_file($path) ? $path : null;
    }
}
