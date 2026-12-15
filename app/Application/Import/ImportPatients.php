<?php

namespace App\Application\Import;

use App\Domain\Import\ImportScope;
use App\Domain\Import\PatientImportStore;
use App\Domain\Shared\Transaction;

/**
 * Turns the rows of an uploaded CSV into records waiting for an audit (the legacy import_patients_handler.php):
 * a row needs its AN / VN and HN (and an OPD row its visit date); an AN / VN already in the system, or earlier in
 * the file, is counted as a duplicate and skipped; ward, clinic and doctor are matched by name (any case) and left
 * empty when unknown; dates other than YYYY-MM-DD are left empty. One batch per file, all or nothing. Legacy
 * counted a row the database refused (an OPD row with no date, a value too long) as a duplicate; here it is
 * skipped, with the reason.
 */
final class ImportPatients
{
    public const MAX_ROWS = 5000;

    /** The skipped rows reported back, at most. */
    public const MAX_PROBLEMS = 50;

    public function __construct(private PatientImportStore $store, private Transaction $transaction) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{batch_id: int, imported: int, duplicates: int, skipped: int, problems: list<array{line: int, reason: string}>}
     */
    public function run(ImportScope $scope, string $filename, array $rows, int $userId): array
    {
        return $this->transaction->run(function () use ($scope, $filename, $rows, $userId) {
            $units = $this->store->idsByName($scope->unitTable());
            $doctors = $this->store->idsByName('master_doctors');
            $batchId = $this->store->createBatch($scope, $filename, count($rows), $userId);
            $imported = $duplicates = 0;
            $problems = [];
            foreach ($rows as $index => $row) {
                $key = self::text($row[$scope->keyColumn()] ?? null);
                $hn = self::text($row['hn'] ?? null);
                $dates = [];
                foreach ($scope->dateFields() as $field) {
                    $dates[$field] = self::date($row[$field] ?? null);
                }
                $label = strtoupper($scope->keyColumn());
                $reason = match (true) {
                    $key === null || $hn === null => "ไม่มี $label หรือ HN",
                    mb_strlen($key) > $scope->maxKeyLength() || mb_strlen($hn) > $scope->maxKeyLength() => "$label หรือ HN ยาวเกิน {$scope->maxKeyLength()} ตัวอักษร",
                    array_filter($scope->requiredDates(), fn (string $f) => $dates[$f] === null) !== [] => 'ไม่มีวันที่รับบริการ หรือไม่ใช่รูปแบบ YYYY-MM-DD',
                    default => null,
                };
                if ($reason !== null) {
                    $problems[] = ['line' => $index + 2, 'reason' => $reason];

                    continue;
                }
                if ($this->store->keyExists($scope, $key)) {
                    $duplicates++;

                    continue;
                }
                $this->store->insertDraft($scope, [
                    'key' => $key,
                    'hn' => $hn,
                    'name' => mb_substr(self::text($row['pt_name'] ?? null) ?? '', 0, 150),
                    'dates' => $dates,
                    'unit_id' => $units[self::nameKey($row[$scope->unitField()] ?? null)] ?? null,
                    'doctor_id' => $doctors[self::nameKey($row['doctor_name'] ?? null)] ?? null,
                ], $batchId, $userId);
                $imported++;
            }
            $this->store->finishBatch($batchId, $imported, $duplicates);

            return [
                'batch_id' => $batchId,
                'imported' => $imported,
                'duplicates' => $duplicates,
                'skipped' => count($problems),
                'problems' => array_slice($problems, 0, self::MAX_PROBLEMS),
            ];
        });
    }

    /** How master names are matched: trimmed, any case. */
    public static function nameKey(mixed $name): string
    {
        return mb_strtolower(trim(is_scalar($name) ? (string) $name : ''));
    }

    private static function text(mixed $value): ?string
    {
        $text = trim(is_scalar($value) ? (string) $value : '');

        return $text === '' ? null : $text;
    }

    private static function date(mixed $value): ?string
    {
        $text = self::text($value);
        if ($text === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $text;
    }
}
