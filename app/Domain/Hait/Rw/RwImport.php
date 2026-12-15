<?php

namespace App\Domain\Hait\Rw;

use App\Domain\Hait\IcdCode;
use App\Domain\Shared\DomainException;

/** Reads the RW reference CSV (legacy hait_rw_import.php): columns icd10 and avg_rw, note optional; Thai Windows text is converted. */
final class RwImport
{
    public const MAX_BYTES = 5242880;

    /** @return array{rows: list<array{icd10: string, avg_rw: float, note: ?string}>, skipped: int} */
    public static function parse(string $text): array
    {
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'CP874');
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $head = array_map(fn ($x) => strtolower(trim((string) $x)), (array) fgetcsv($fh, 0, ',', '"', ''));
        [$ci, $cr, $cn] = [null, null, null];
        foreach ($head as $i => $h) {
            if ($ci === null && in_array($h, ['icd10', 'icd', 'code', 'pdx', 'รหัสโรค'], true)) {
                $ci = $i;
            }
            if ($cr === null && in_array($h, ['avg_rw', 'rw', 'adjrw', 'avgrw'], true)) {
                $cr = $i;
            }
            if ($cn === null && in_array($h, ['note', 'หมายเหตุ'], true)) {
                $cn = $i;
            }
        }
        if ($ci === null || $cr === null) {
            fclose($fh);
            throw new DomainException('แถวแรกต้องมีหัวคอลัมน์ icd10 และ avg_rw', 'file');
        }
        $rows = [];
        $skipped = 0;
        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $code = IcdCode::normalize((string) ($row[$ci] ?? ''));
            $rw = str_replace(',', '', trim((string) ($row[$cr] ?? '')));
            if ($code === '' || ! is_numeric($rw) || (float) $rw < 0 || (float) $rw > 99) {
                $skipped++;

                continue;
            }
            // A code listed twice keeps its last value, as the legacy upsert did.
            $rows[mb_substr($code, 0, 10)] = [
                'icd10' => mb_substr($code, 0, 10),
                'avg_rw' => round((float) $rw, 4),
                'note' => $cn !== null && trim((string) ($row[$cn] ?? '')) !== '' ? mb_substr((string) $row[$cn], 0, 120) : null,
            ];
        }
        fclose($fh);

        return ['rows' => array_values($rows), 'skipped' => $skipped];
    }

    public static function template(): string
    {
        return "\xEF\xBB\xBFicd10,avg_rw,note\nJ189,0.9120,ปอดบวม\nE119,0.8000,เบาหวาน\n";
    }
}
