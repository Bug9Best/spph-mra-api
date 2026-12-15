<?php

namespace App\Domain\Mra;

/**
 * Reads and writes the detail `remark` column: a JSON list of remark texts followed by "[NA_C<n>]" tags,
 * one per criterion marked NA. Older rows hold plain or comma-separated text, or JSON nested in JSON.
 */
final class RemarkCodec
{
    private const NA_TAG = '/^\[NA_C(\d+)\]$/i';

    /** @return array{0: list<string>, 1: list<int>} the remark texts and the NA criteria */
    public static function decode(?string $raw): array
    {
        $texts = [];
        $naColumns = [];
        foreach (self::items(trim((string) $raw)) as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (preg_match(self::NA_TAG, $item, $m)) {
                $naColumns[] = (int) $m[1];
            } else {
                $texts[] = $item;
            }
        }

        return [array_values(array_unique($texts)), array_values(array_unique($naColumns))];
    }

    /** @param  list<string>  $texts  @param  list<int>  $naColumns */
    public static function encode(array $texts, array $naColumns): string
    {
        $tags = array_map(fn (int $c) => "[NA_C$c]", $naColumns);

        return json_encode(array_values([...$texts, ...$tags]), JSON_UNESCAPED_UNICODE);
    }

    /** @return list<string> */
    private static function items(string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return str_contains($raw, ',') ? explode(',', $raw) : [$raw];
        }
        $items = [];
        foreach ($decoded as $item) {
            if (! is_string($item)) {
                continue;
            }
            $inner = str_starts_with($item, '[') || str_starts_with($item, '"') ? json_decode($item, true) : null;
            array_push($items, ...(is_array($inner) ? array_filter($inner, 'is_string') : [$item]));
        }

        return $items;
    }
}
