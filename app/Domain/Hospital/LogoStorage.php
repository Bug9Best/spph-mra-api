<?php

namespace App\Domain\Hospital;

interface LogoStorage
{
    /** Stores the image and returns the path to keep in `hospital_settings.logo_path`. */
    public function store(string $contents, string $extension): string;

    /** The file behind a stored path, or null when it is missing. */
    public function absolutePath(?string $logoPath): ?string;
}
