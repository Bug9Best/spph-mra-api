<?php

namespace App\Domain\Mra;

/**
 * Reads and writes a rehab row's `remark` column: the typed text followed by "[NA_C<n>]" tags,
 * one per criterion marked NA, separated by spaces, as the legacy rehab modal kept it.
 */
final class RehabRemark
{
    private const NA_TAG = '/\[NA_C(\d+)\]/i';

    /** @return array{0: string, 1: list<int>} the text and the NA criteria */
    public static function decode(?string $raw): array
    {
        $raw = (string) $raw;
        preg_match_all(self::NA_TAG, $raw, $m);
        $text = trim((string) preg_replace('/\s{2,}/', ' ', (string) preg_replace(self::NA_TAG, '', $raw)));

        return [$text, array_values(array_unique(array_map('intval', $m[1])))];
    }

    /** @param  list<int>  $naColumns */
    public static function encode(string $text, array $naColumns): ?string
    {
        $tags = implode(' ', array_map(fn (int $c) => "[NA_C$c]", $naColumns));
        $remark = trim($text.' '.$tags);

        return $remark === '' ? null : $remark;
    }
}
