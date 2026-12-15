<?php

namespace App\Domain\Hait\Rules;

use App\Domain\Shared\DomainException;

/**
 * The long-format CSV of diagnosis / procedure codes, one code per row (legacy hr_csv_*): hn, vn, an, visit_date, sex, age_y,
 * dept, kind, code, dx_type, seq, with header aliases. A visit is its VN, else its AN, else HN + date.
 */
final class DxCsv
{
    public const MAX_ROWS = 300000;

    public const MAX_BYTES = 26214400;

    private const ALIASES = [
        'hn' => ['hn', 'pid', 'patientid', 'hnno', 'patienthn'],
        'vn' => ['vn', 'visitno', 'visitnumber', 'vnno'],
        'an' => ['an', 'admitno', 'anno'],
        'visit_date' => ['visitdate', 'dateserv', 'vstdate', 'servicedate', 'date', 'dchdate', 'dischargedate', 'dateadm'],
        'sex' => ['sex', 'gender'],
        'age_y' => ['agey', 'age', 'ageyears', 'ageyear'],
        'dept' => ['dept', 'clinic', 'department', 'dep', 'clinicname', 'spclty', 'ward'],
        'kind' => ['kind', 'codekind'],
        'code' => ['code', 'icd', 'icd10', 'icd9', 'dxcode', 'diag', 'diagcode', 'proccode', 'procedcode', 'procedurecode', 'icdcode'],
        'dx_type' => ['dxtype', 'diagtype', 'diagnosistype', 'dxtypecode'],
        'seq' => ['seq', 'seqno', 'dxseq', 'order', 'rank'],
    ];

    /** @param  list<string|null>  $header @return array{map: array<string, int>, errors: list<string>} */
    public static function headerMap(array $header): array
    {
        $map = [];
        foreach ($header as $i => $h) {
            $k = (string) preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) $h)));
            if ($k === '') {
                continue;
            }
            foreach (self::ALIASES as $field => $aliases) {
                if (! isset($map[$field]) && in_array($k, $aliases, true)) {
                    $map[$field] = $i;
                    break;
                }
            }
        }
        $errors = [];
        if (! isset($map['code'])) {
            $errors[] = 'ไม่พบคอลัมน์รหัส (code / icd10 / diag)';
        }
        if (! isset($map['hn'])) {
            $errors[] = 'ไม่พบคอลัมน์ HN';
        }
        if (! isset($map['vn']) && ! isset($map['an']) && ! isset($map['visit_date'])) {
            $errors[] = 'ต้องมีอย่างน้อยหนึ่งคอลัมน์ vn, an หรือ visit_date เพื่อระบุการรับบริการ';
        }

        return ['map' => $map, 'errors' => $errors];
    }

    /** YYYY-MM-DD, YYYYMMDD, d/m/Y or d-m-Y with an optional time; Buddhist years are converted. */
    public static function parseDate(string $s): ?string
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        $s = preg_split('/[ T]/', $s)[0];
        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $s, $m) || preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $s, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }
        if ($y > 2400) {
            $y -= 543;
        }
        if ($y < 1900 || $y > 2200 || ! checkdate($mo, $d, $y)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $y, $mo, $d);
    }

    /** 1 male, 2 female, 0 unknown or blank, null when the text is not a sex. */
    public static function parseSex(string $s): ?int
    {
        $t = mb_strtolower(trim($s));

        return match (true) {
            in_array($t, ['1', 'm', 'male', 'ช', 'ชาย'], true) => 1,
            in_array($t, ['2', 'f', 'female', 'ญ', 'หญิง'], true) => 2,
            in_array($t, ['', '0', '3', '9', 'u', 'unknown', '-', 'ไม่ทราบ', 'ไม่ระบุ'], true) => 0,
            default => null,
        };
    }

    /** Without dots, spaces or dashes, upper case, without a trailing dagger / asterisk mark. */
    public static function cleanCode(string $s): string
    {
        return rtrim(strtoupper((string) preg_replace('/[\s.\-]+/', '', trim($s))), '+*');
    }

    /**
     * One CSV row. skip: the code is blank (ignored and counted); err: why the row is refused.
     *
     * @param  array<string, int>  $map
     * @param  list<string|null>  $cols
     * @return array{rec: array{hn: string, vn: ?string, an: ?string, date: ?string, sex: ?int, age: ?int, dept: ?string, kind: string, code: string, dx_type: ?string, seq: ?int, key: string}|null, err: ?string, skip: bool}
     */
    public static function record(array $map, array $cols): array
    {
        $g = fn (string $f): string => isset($map[$f], $cols[$map[$f]]) ? trim((string) $cols[$map[$f]]) : '';
        $bad = fn (string $m): array => ['rec' => null, 'err' => $m, 'skip' => false];

        $code = self::cleanCode($g('code'));
        if ($code === '') {
            return ['rec' => null, 'err' => null, 'skip' => true];
        }
        if (! preg_match('/^[A-Z0-9]{1,12}$/', $code)) {
            return $bad('รหัสไม่ถูกต้อง: '.mb_substr($g('code'), 0, 20));
        }
        [$hn, $vn, $an] = [$g('hn'), $g('vn'), $g('an')];
        if ($hn === '') {
            return $bad('ไม่มี HN');
        }
        if (strlen($hn) > 20 || strlen($vn) > 20 || strlen($an) > 20) {
            return $bad('HN/VN/AN ยาวเกิน 20 ตัวอักษร');
        }
        $dateRaw = $g('visit_date');
        $date = self::parseDate($dateRaw);
        if ($dateRaw !== '' && $date === null) {
            return $bad('วันที่ไม่ถูกต้อง: '.mb_substr($dateRaw, 0, 20));
        }
        if ($vn === '' && $an === '' && $date === null) {
            return $bad('ไม่มี VN/AN และไม่มีวันที่รับบริการ (ระบุการรับบริการไม่ได้)');
        }
        $sexRaw = $g('sex');
        $sex = self::parseSex($sexRaw);
        if ($sex === null) {
            return $bad('เพศไม่ถูกต้อง: '.mb_substr($sexRaw, 0, 12));
        }
        $ageRaw = $g('age_y');
        $age = null;
        if ($ageRaw !== '') {
            if (! preg_match('/^\d{1,3}$/', $ageRaw) || (int) $ageRaw > 150) {
                return $bad('อายุไม่ถูกต้อง: '.mb_substr($ageRaw, 0, 12));
            }
            $age = (int) $ageRaw;
        }
        $kindRaw = mb_strtolower($g('kind'));
        if (in_array($kindRaw, ['', 'dx', 'diag', 'icd10', 'd', 'diagnosis'], true)) {
            $kind = 'dx';
        } elseif (in_array($kindRaw, ['proc', 'procedure', 'icd9', 'op', 'p', 'procedcode'], true)) {
            $kind = 'proc';
        } else {
            return $bad('ชนิดรหัส (kind) ต้องเป็น dx หรือ proc: '.mb_substr($kindRaw, 0, 12));
        }
        $tRaw = strtolower($g('dx_type'));
        $typeMap = ['pdx' => '1', 'principal' => '1', 'comorbidity' => '2', 'complication' => '3', 'other' => '4', 'external' => '5'];
        $dxType = null;
        if ($kind === 'dx' && $tRaw !== '') {
            $dxType = $typeMap[$tRaw] ?? (preg_match('/^[0-9A-Za-z]/', $tRaw) ? strtoupper($tRaw[0]) : null);
        }
        $seqRaw = $g('seq');
        $seq = ($seqRaw !== '' && preg_match('/^\d{1,5}$/', $seqRaw) && (int) $seqRaw <= 32767) ? (int) $seqRaw : null;
        $dept = mb_substr($g('dept'), 0, 60);
        $key = $vn !== '' ? 'v:'.$vn : ($an !== '' ? 'a:'.$an : 'h:'.$hn.'|'.$date);

        return ['rec' => [
            'hn' => $hn, 'vn' => $vn !== '' ? $vn : null, 'an' => $an !== '' ? $an : null, 'date' => $date,
            'sex' => $sex === 0 ? null : $sex, 'age' => $age, 'dept' => $dept !== '' ? $dept : null,
            'kind' => $kind, 'code' => $code, 'dx_type' => $dxType, 'seq' => $seq, 'key' => $key,
        ], 'err' => null, 'skip' => false];
    }

    /**
     * Streams a CSV: the BOM is dropped and the delimiter (, ; or tab) taken from the header line.
     *
     * @param  resource  $fh
     * @param  callable(array, int): void  $onRecord
     * @param  callable(int, string): void  $onReject
     * @return array{rows: int, skipped: int, rejected: int, header_errors: list<string>}
     */
    public static function iterate($fh, callable $onRecord, callable $onReject, int $maxRows = self::MAX_ROWS): array
    {
        $first = fgets($fh);
        if ($first === false) {
            return ['rows' => 0, 'skipped' => 0, 'rejected' => 0, 'header_errors' => self::headerMap([])['errors']];
        }
        if (strncmp($first, "\xEF\xBB\xBF", 3) === 0) {
            $first = substr($first, 3);
        }
        $delim = ',';
        $best = -1;
        foreach ([',', ';', "\t"] as $d) {
            $n = substr_count($first, $d);
            if ($n > $best) {
                $best = $n;
                $delim = $d;
            }
        }
        $hm = self::headerMap(str_getcsv(rtrim($first, "\r\n"), $delim, '"', ''));
        $st = ['rows' => 0, 'skipped' => 0, 'rejected' => 0, 'header_errors' => $hm['errors']];
        if ($hm['errors'] !== []) {
            return $st;
        }
        $line = 1;
        while (($cols = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            $line++;
            if ($cols === [null]) {
                continue;
            }
            if (++$st['rows'] > $maxRows) {
                throw new DomainException('ไฟล์มีจำนวนแถวเกิน '.number_format($maxRows).' แถว กรุณาแบ่งไฟล์');
            }
            if (! preg_match('//u', implode("\x1f", array_map('strval', $cols)))) {
                $st['rejected']++;
                $onReject($line, 'ตัวอักษรไม่ใช่ UTF-8');

                continue;
            }
            $r = self::record($hm['map'], $cols);
            if ($r['skip']) {
                $st['skipped']++;
            } elseif ($r['err'] !== null) {
                $st['rejected']++;
                $onReject($line, $r['err']);
            } else {
                $onRecord($r['rec'], $line);
            }
        }

        return $st;
    }

    /** The sample file offered for download (UTF-8 with BOM, so Excel reads Thai). */
    public static function template(): string
    {
        $rows = [
            ['hn', 'vn', 'an', 'visit_date', 'sex', 'age_y', 'dept', 'kind', 'code', 'dx_type', 'seq'],
            ['0000101', 'V690001', '', '2026-01-05', '2', '34', 'อายุรกรรม', 'dx', 'J00', '1', '1'],
            ['0000101', 'V690001', '', '2026-01-05', '2', '34', 'อายุรกรรม', 'dx', 'Z000', '4', '2'],
            ['0000102', 'V690002', '', '05/01/2026', 'ช', '58', 'ศัลยกรรม', 'dx', 'S72.0', '1', '1'],
            ['0000102', 'V690002', '', '05/01/2026', 'ช', '58', 'ศัลยกรรม', 'dx', 'W19', '5', '2'],
            ['0000103', 'V690003', '', '2026-01-06', 'F', '27', 'สูติ-นรีเวช', 'dx', 'O80.0', '1', '1'],
            ['0000103', 'V690003', '', '2026-01-06', 'F', '27', 'สูติ-นรีเวช', 'proc', '73.59', '', '1'],
        ];
        $fh = fopen('php://memory', 'w+');
        foreach ($rows as $r) {
            fputcsv($fh, $r, ',', '"', '');
        }
        rewind($fh);

        return "\xEF\xBB\xBF".stream_get_contents($fh);
    }
}
