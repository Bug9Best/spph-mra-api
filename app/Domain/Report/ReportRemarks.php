<?php

namespace App\Domain\Report;

/** Reads the issues out of a stored remark, whatever shape old audits saved it in. */
final class ReportRemarks
{
    private const IGNORED = ['', '-', 'ปกติ', '[]'];

    /**
     * The remark texts without NA tags: a JSON list (even a list nested as text) or legacy comma-separated text.
     *
     * @return list<string>
     */
    public static function issues(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '' || $raw === '[]') {
            return [];
        }
        $decoded = json_decode($raw, true);
        $items = [];
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (! is_string($item)) {
                    continue;
                }
                $inner = str_starts_with($item, '[') ? json_decode($item, true) : null;
                if (is_array($inner)) {
                    $items = [...$items, ...array_filter($inner, 'is_string')];
                } else {
                    $items[] = $item;
                }
            }
        } else {
            $items = explode(',', $raw);
        }
        $out = [];
        foreach ($items as $item) {
            $text = trim((string) preg_replace('/\[NA_C\d+\]|\[ALIVE\]/i', '', $item));
            if (! in_array($text, self::IGNORED, true)) {
                $out[] = $text;
            }
        }

        return $out;
    }

    /** How many criteria the auditor marked NA in the remark ([NA_Cn] tags). */
    public static function naTagCount(?string $raw): int
    {
        preg_match_all('/\[NA_C\d+\]/', (string) $raw, $m);

        return count(array_unique($m[0]));
    }

    /** Whether criterion $column was marked NA in the remark. */
    public static function hasNaTag(?string $raw, int $column): bool
    {
        return str_contains((string) $raw, "[NA_C$column]");
    }
}
