<?php

namespace App\Domain\Hait\Sampling;

use App\Domain\Hait\HaitScope;
use App\Domain\Shared\DomainException;

/**
 * Reads a round's population list (the legacy hait_sampling_parse_csv): a header row naming hn, vn / an, the date and the
 * principal diagnosis, then one row per visit or admission. Rows that cannot be matched to an audit are skipped and counted.
 */
final class PopulationCsv
{
    public const MAX_ROWS = 200000;

    public const MAX_BYTES = 20 * 1024 * 1024;

    private const HEADERS = [
        'hn' => 'hn', 'vn' => 'vn', 'an' => 'an',
        'visit_date' => 'visit_date', 'date' => 'visit_date', 'dch_date' => 'visit_date', 'dchdate' => 'visit_date',
        'vstdate' => 'visit_date', 'discharge_date' => 'visit_date', 'dchdt' => 'visit_date',
        'pdx_code' => 'pdx_code', 'pdx' => 'pdx_code', 'principal_dx' => 'pdx_code', 'icd10' => 'pdx_code', 'dx' => 'pdx_code',
    ];

    /**
     * @return array{rows: list<array{hn: string, vn: ?string, an: ?string, visit_date: ?string, pdx_code: ?string}>, errors: list<string>, skipped: int, duplicates: int, bad_dates: int, bad_codes: int}
     */
    public static function parse(string $text, HaitScope $scope): array
    {
        if (strlen($text) > self::MAX_BYTES) {
            throw new DomainException('ไฟล์ใหญ่เกิน 20 MB', 'file');
        }
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'CP874');
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $firstLine = strtok($text, "\n");
        if ($firstLine === false || trim($firstLine) === '') {
            throw new DomainException('ไม่พบข้อมูล (แถวแรกต้องเป็นหัวคอลัมน์)', 'file');
        }
        $delimiter = ',';
        $best = substr_count($firstLine, ',');
        foreach (["\t", ';'] as $d) {
            if (substr_count($firstLine, $d) > $best) {
                $best = substr_count($firstLine, $d);
                $delimiter = $d;
            }
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        try {
            return self::readRows($fh, $delimiter, $scope);
        } finally {
            fclose($fh);
        }
    }

    /** A date cell as Y-m-d: Y-m-d, Y/m/d, d/m/Y or Ymd, Buddhist years too; null when unusable. */
    public static function parseDate(string $value): ?string
    {
        $value = (string) preg_replace('/[ T].*$/', '', trim($value));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }
        if ($y >= 2400) {
            $y -= 543;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /**
     * @param  resource  $fh
     * @return array{rows: list<array{hn: string, vn: ?string, an: ?string, visit_date: ?string, pdx_code: ?string}>, errors: list<string>, skipped: int, duplicates: int, bad_dates: int, bad_codes: int}
     */
    private static function readRows($fh, string $delimiter, HaitScope $scope): array
    {
        $head = fgetcsv($fh, 0, $delimiter, '"', '') ?: [];
        $columns = [];
        foreach ($head as $i => $name) {
            $key = (string) preg_replace('/[\s\-]+/', '_', strtolower(trim((string) $name)));
            $field = self::HEADERS[$key] ?? null;
            if ($field !== null && ! isset($columns[$field])) {
                $columns[$field] = $i;
            }
        }
        if (! isset($columns['hn'], $columns['pdx_code'])) {
            throw new DomainException('หัวคอลัมน์ต้องมีอย่างน้อย hn และ pdx_code (หรือ pdx) — พบ: '.implode(', ', array_map('strval', $head)), 'file');
        }
        if ($scope === HaitScope::Ipd && ! isset($columns['an'])) {
            throw new DomainException('รอบผู้ป่วยใน (IPD) ต้องมีคอลัมน์ an', 'file');
        }
        if ($scope === HaitScope::Opd && ! isset($columns['vn']) && ! isset($columns['visit_date'])) {
            throw new DomainException('รอบผู้ป่วยนอก (OPD) ต้องมีคอลัมน์ vn หรือ visit_date อย่างน้อยหนึ่งคอลัมน์', 'file');
        }
        $get = fn (array $row, string $field): string => isset($columns[$field]) ? trim((string) ($row[$columns[$field]] ?? '')) : '';
        $compact = fn (string $v): string => (string) preg_replace('/\s+/', '', $v);

        $rows = [];
        $errors = [];
        $skipped = $duplicates = $badDates = $badCodes = 0;
        $seen = [];
        $line = 1;
        while (($row = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
            $line++;
            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new DomainException('จำนวนแถวเกิน '.number_format(self::MAX_ROWS).' แถว', 'file');
            }
            $hn = $compact($get($row, 'hn'));
            $vn = $compact($get($row, 'vn'));
            $an = $compact($get($row, 'an'));
            $rawDate = $get($row, 'visit_date');
            $date = self::parseDate($rawDate);
            if ($rawDate !== '' && $date === null) {
                $badDates++;
            }
            $pdx = HaitSampling::normalizeCode($get($row, 'pdx_code'));
            $why = match (true) {
                $hn === '' || strlen($hn) > 20 || strlen($vn) > 20 || strlen($an) > 20 => 'HN/VN/AN ว่างหรือยาวเกิน 20 ตัวอักษร',
                $scope === HaitScope::Ipd && $an === '' => 'ไม่มี AN',
                $scope === HaitScope::Opd && $vn === '' && $date === null => 'ไม่มีทั้ง VN และวันที่รับบริการ (ใช้จับคู่กับการตรวจไม่ได้)',
                strlen($pdx) > 10 => 'รหัสโรคหลักยาวเกิน 10 ตัวอักษร',
                default => null,
            };
            if ($why !== null) {
                $skipped++;
                if (count($errors) < 10) {
                    $errors[] = "บรรทัด {$line}: {$why}";
                }

                continue;
            }
            if ($pdx !== '' && ! preg_match('/^[A-Z][0-9]{2}[0-9A-Z]{0,3}$/', $pdx)) {
                $badCodes++;
            }
            $key = $hn.'|'.($scope === HaitScope::Ipd ? $an : ($vn !== '' ? $vn : (string) $date));
            if (isset($seen[$key])) {
                $duplicates++;

                continue;
            }
            $seen[$key] = true;
            $rows[] = ['hn' => $hn, 'vn' => $vn !== '' ? $vn : null, 'an' => $an !== '' ? $an : null, 'visit_date' => $date, 'pdx_code' => $pdx !== '' ? $pdx : null];
        }
        if ($rows === []) {
            throw new DomainException('ไม่พบแถวข้อมูลที่ใช้ได้'.($errors ? ' ('.$errors[0].')' : ''), 'file');
        }

        return ['rows' => $rows, 'errors' => $errors, 'skipped' => $skipped, 'duplicates' => $duplicates, 'bad_dates' => $badDates, 'bad_codes' => $badCodes];
    }
}
