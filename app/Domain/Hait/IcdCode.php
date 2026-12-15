<?php

namespace App\Domain\Hait;

/** ICD codes are kept without dots, spaces or dashes, upper case: "e11.9" is stored as "E119". */
final class IcdCode
{
    public static function normalize(?string $code): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]/u', '', trim((string) $code)));
    }
}
