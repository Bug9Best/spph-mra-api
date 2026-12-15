<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Rules\DxCsv;
use App\Domain\Hait\Rules\HaitDxBatch;
use App\Domain\Hait\Rules\HaitRuleRepository;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/**
 * Imported batches of diagnosis / procedure codes (legacy hait_dx_import.php, admins only). A batch names patients, so it is
 * deleted as a whole with every run of it. The import is one transaction: any failure keeps nothing.
 */
final class HaitDxBatches
{
    /** Codes buffered before the visits and codes are written. */
    private const FLUSH = 2000;

    /** Refused rows listed back to the user. */
    private const REJECTS_SHOWN = 50;

    public function __construct(
        private HaitRuleRepository $rules,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
    ) {}

    /** @return list<HaitDxBatch> */
    public function list(): array
    {
        return $this->rules->batches();
    }

    /**
     * Reads the CSV text into a new batch; a visit's sex, age, clinic and date come from its first row.
     *
     * @return array{batch_id: int, visits: int, codes: int, rows: int, skipped: int, rejected: int, rejected_list: list<array{line: int, message: string}>, period_start: ?string, period_end: ?string}
     */
    public function import(string $csv, string $name, HaitScope $scope, ?string $note, int $userId): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainException('ชื่อชุดข้อมูลต้องมีความยาว 1-120 ตัวอักษร', 'name');
        }
        if (strlen($csv) > DxCsv::MAX_BYTES) {
            throw new DomainException('ไฟล์ใหญ่เกิน 25 MB', 'file');
        }
        $note = $note !== null ? mb_substr(trim($note), 0, 255) : null;
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, $csv);
        rewind($fh);
        try {
            $result = $this->transaction->run(fn () => $this->read($fh, $name, $scope, $note === '' ? null : $note, $userId));
        } finally {
            fclose($fh);
        }
        $this->log->record(ManageHaitRules::MODULE, $result['batch_id'], $userId, 'import_batch', null, (float) $result['visits']);

        return $result;
    }

    public function delete(int $id, int $actorId): void
    {
        if (! $this->transaction->run(fn () => $this->rules->deleteBatch($id))) {
            throw new NotFoundException('ไม่พบชุดข้อมูล');
        }
        $this->log->record(ManageHaitRules::MODULE, $id, $actorId, 'delete_batch', null, null);
    }

    /** @param  resource  $fh @return array<string, mixed> */
    private function read($fh, string $name, HaitScope $scope, ?string $note, int $userId): array
    {
        $batchId = $this->rules->createBatch($name, $scope->value, $note, $userId, $this->clock->now()->format('Y-m-d H:i:s'));
        $ids = [];
        $pendingVisits = [];
        $pendingCodes = [];
        $visits = 0;
        $codes = 0;
        $rejects = [];
        [$minDate, $maxDate] = [null, null];
        $flush = function () use (&$ids, &$pendingVisits, &$pendingCodes, &$visits, &$codes, $batchId) {
            if ($pendingVisits !== []) {
                $keys = array_keys($pendingVisits);
                foreach ($this->rules->addVisits($batchId, array_values($pendingVisits)) as $i => $id) {
                    $ids[$keys[$i]] = $id;
                }
                $visits += count($keys);
                $pendingVisits = [];
            }
            if ($pendingCodes !== []) {
                $this->rules->addCodes($batchId, array_map(fn (array $c) => [
                    'visit_id' => $ids[$c[0]], 'kind' => $c[1], 'code' => $c[2], 'dx_type' => $c[3], 'seq' => $c[4],
                ], $pendingCodes));
                $codes += count($pendingCodes);
                $pendingCodes = [];
            }
        };
        $stats = DxCsv::iterate($fh, function (array $r) use (&$ids, &$pendingVisits, &$pendingCodes, &$minDate, &$maxDate, $flush) {
            $key = $r['key'];
            if (! isset($ids[$key]) && ! isset($pendingVisits[$key])) {
                $pendingVisits[$key] = ['hn' => $r['hn'], 'vn' => $r['vn'], 'an' => $r['an'], 'date' => $r['date'], 'sex' => $r['sex'], 'age' => $r['age'], 'dept' => $r['dept']];
            }
            if ($r['date'] !== null) {
                $minDate = $minDate === null || $r['date'] < $minDate ? $r['date'] : $minDate;
                $maxDate = $maxDate === null || $r['date'] > $maxDate ? $r['date'] : $maxDate;
            }
            $pendingCodes[] = [$key, $r['kind'], $r['code'], $r['dx_type'], $r['seq']];
            if (count($pendingCodes) >= self::FLUSH) {
                $flush();
            }
        }, function (int $line, string $message) use (&$rejects) {
            if (count($rejects) < self::REJECTS_SHOWN) {
                $rejects[] = ['line' => $line, 'message' => $message];
            }
        });
        if ($stats['header_errors'] !== []) {
            throw new DomainException('หัวตารางไม่ถูกต้อง: '.implode(' / ', $stats['header_errors']), 'file');
        }
        $flush();
        if ($codes === 0) {
            throw new DomainException('ไม่พบแถวข้อมูลที่ใช้ได้ในไฟล์ (ปฏิเสธ '.number_format($stats['rejected']).' แถว)', 'file');
        }
        $this->rules->finishBatch($batchId, $visits, $codes, $minDate, $maxDate);

        return [
            'batch_id' => $batchId, 'visits' => $visits, 'codes' => $codes, 'rows' => $stats['rows'], 'skipped' => $stats['skipped'],
            'rejected' => $stats['rejected'], 'rejected_list' => $rejects, 'period_start' => $minDate, 'period_end' => $maxDate,
        ];
    }
}
