<?php

namespace App\Infrastructure\Spreadsheet;

use App\Domain\Shared\DomainException;
use SimpleXMLElement;
use ZipArchive;

/**
 * The first worksheet of an .xlsx file as CSV text (the legacy includes/xlsx_lib.php), so imports take Excel files too.
 * Formulas give their cached values and date-formatted cells become YYYY-MM-DD. Not a general spreadsheet reader.
 */
final class XlsxToCsv
{
    private const MAX_UNZIPPED = 60 * 1024 * 1024;

    private const MAX_ROWS = 200000;

    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const RELS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public static function looksLike(string $bytes): bool
    {
        return str_starts_with($bytes, "PK\x03\x04");
    }

    public static function convert(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new DomainException('ไฟล์ .xlsx ไม่ถูกต้อง', 'file');
        }
        try {
            $read = function (string $name) use ($zip): ?string {
                $stat = $zip->statName($name);
                if ($stat === false) {
                    return null;
                }
                if ($stat['size'] > self::MAX_UNZIPPED) {
                    throw new DomainException('ไฟล์ .xlsx ใหญ่เกินกำหนด', 'file');
                }
                $data = $zip->getFromName($name);

                return $data === false ? null : $data;
            };
            $sheet = $read(self::firstSheet($read('xl/workbook.xml'), $read('xl/_rels/workbook.xml.rels')))
                ?? throw new DomainException('อ่านแผ่นงานแรกของไฟล์ .xlsx ไม่ได้', 'file');

            return self::sheetToCsv($sheet, self::sharedStrings($read('xl/sharedStrings.xml')), self::dateStyles($read('xl/styles.xml')));
        } finally {
            $zip->close();
        }
    }

    private static function xml(?string $text, int $flags = 0): ?SimpleXMLElement
    {
        if ($text === null) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $x = simplexml_load_string($text, SimpleXMLElement::class, LIBXML_NONET | $flags);
        libxml_use_internal_errors($previous);

        return $x === false ? null : $x;
    }

    private static function firstSheet(?string $workbook, ?string $rels): string
    {
        $wb = self::xml($workbook);
        $r = self::xml($rels);
        if ($wb && $r) {
            $wb->registerXPathNamespace('m', self::MAIN);
            $first = $wb->xpath('//m:sheets/m:sheet[1]');
            $id = $first ? (string) $first[0]->attributes(self::RELS)['id'] : '';
            foreach ($r->Relationship as $rel) {
                if ((string) $rel['Id'] === $id) {
                    return str_replace('xl//xl/', 'xl/', 'xl/'.ltrim((string) $rel['Target'], '/'));
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** @return list<string> */
    private static function sharedStrings(?string $text): array
    {
        $out = [];
        foreach (self::xml($text)?->si ?? [] as $si) {
            $t = '';
            if (isset($si->t)) {
                $t = (string) $si->t;
            } else {
                foreach ($si->r as $run) {
                    $t .= (string) $run->t;
                }
            }
            $out[] = $t;
        }

        return $out;
    }

    /** @return array<int, bool> cell style index => is a date */
    private static function dateStyles(?string $text): array
    {
        $styles = self::xml($text);
        if (! $styles) {
            return [];
        }
        $custom = [];
        foreach ($styles->numFmts->numFmt ?? [] as $nf) {
            $custom[(int) $nf['numFmtId']] = (string) $nf['formatCode'];
        }
        $out = [];
        foreach ($styles->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            $isDate = ($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47);
            if (! $isDate && isset($custom[$id])) {
                $isDate = (bool) preg_match('/[dmy]/i', (string) preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $custom[$id]));
            }
            $out[] = $isDate;
        }

        return $out;
    }

    /**
     * @param  list<string>  $strings
     * @param  array<int, bool>  $dates
     */
    private static function sheetToCsv(string $sheet, array $strings, array $dates): string
    {
        $x = self::xml($sheet, LIBXML_COMPACT | LIBXML_PARSEHUGE);
        if (! $x || ! isset($x->sheetData)) {
            throw new DomainException('อ่านข้อมูลในไฟล์ .xlsx ไม่ได้', 'file');
        }
        $fh = fopen('php://temp', 'r+');
        $rowNo = 0;
        foreach ($x->sheetData->row as $row) {
            if (++$rowNo > self::MAX_ROWS) {
                break;
            }
            $cells = [];
            $max = -1;
            foreach ($row->c as $c) {
                $i = self::columnIndex((string) $c['r']);
                $type = (string) $c['t'];
                $v = isset($c->v) ? (string) $c->v : '';
                if ($type === 's') {
                    $v = $strings[(int) $v] ?? '';
                } elseif ($type === 'inlineStr') {
                    $v = isset($c->is->t) ? (string) $c->is->t : '';
                    foreach ($c->is->r ?? [] as $run) {
                        $v .= (string) $run->t;
                    }
                } elseif ($type === 'b') {
                    $v = $v === '1' ? 'TRUE' : 'FALSE';
                } elseif ($v !== '' && is_numeric($v)) {
                    if (! empty($dates[(int) $c['s']]) && (float) $v > 0) {
                        $v = gmdate('Y-m-d', (int) round(((float) $v - 25569) * 86400));
                    } elseif (str_contains($v, 'E') || str_contains($v, '.')) {
                        $v = rtrim(rtrim(sprintf('%.10F', (float) $v), '0'), '.');
                    }
                }
                $cells[$i] = $v;
                $max = max($max, $i);
            }
            $line = [];
            for ($i = 0; $i <= $max; $i++) {
                $line[] = $cells[$i] ?? '';
            }
            fputcsv($fh, $line, ',', '"', '');
        }
        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);

        return $csv;
    }

    private static function columnIndex(string $ref): int
    {
        $c = 0;
        for ($i = 0, $l = strlen($ref); $i < $l; $i++) {
            $ch = ord($ref[$i]);
            if ($ch < 65 || $ch > 90) {
                break;
            }
            $c = $c * 26 + ($ch - 64);
        }

        return max(0, $c - 1);
    }
}
