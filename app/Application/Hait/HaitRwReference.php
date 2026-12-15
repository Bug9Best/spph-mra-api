<?php

namespace App\Application\Hait;

use App\Domain\Hait\Rw\HaitRwRepository;
use App\Domain\Hait\Rw\RwImport;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/**
 * The RW reference and the payment per RW (legacy hait_rw_import.php), and the optional estimate of what wrong principal
 * diagnoses of audited IPD cases are worth (report/hait_financial_impact.php). Admins only: the estimate lists AN / HN.
 * It is an estimate from the hospital's own average RW per code, not a DRG grouping.
 */
final class HaitRwReference
{
    private const SAMPLE = 15;

    public function __construct(
        private HaitRwRepository $rw,
        private AuditLog $log,
        private Transaction $transaction,
    ) {}

    /** @return array{count: int, rate: float, sample: list<array{icd10: string, avg_rw: float, note: ?string}>} */
    public function overview(): array
    {
        return ['count' => $this->rw->count(), 'rate' => $this->rw->rate(), 'sample' => $this->rw->sample(self::SAMPLE)];
    }

    /** @return array{imported: int, skipped: int} */
    public function import(string $text, int $userId): array
    {
        if (strlen($text) > RwImport::MAX_BYTES) {
            throw new DomainException('ไฟล์ใหญ่เกิน 5 MB', 'file');
        }
        $parsed = RwImport::parse($text);
        $this->transaction->run(fn () => $this->rw->upsert($parsed['rows']));
        $this->log->record(ManageHaitRules::MODULE, 0, $userId, 'rw_import', null, (float) count($parsed['rows']));

        return ['imported' => count($parsed['rows']), 'skipped' => $parsed['skipped']];
    }

    public function clear(int $userId): int
    {
        $n = $this->rw->clear();
        $this->log->record(ManageHaitRules::MODULE, 0, $userId, 'rw_clear', null, null);

        return $n;
    }

    public function saveRate(float $rate, int $userId): void
    {
        if ($rate <= 0 || $rate > 100000) {
            throw new DomainException('อัตราจ่ายต่อ RW ไม่ถูกต้อง', 'rate');
        }
        $this->rw->saveRate($rate, $userId);
    }

    /**
     * Per case: (RW of the audited code − RW of the original code) × rate, when both codes are in the reference.
     *
     * @return array{rate: float, reference: int, unmatched: int, up: float, down: float, net: float, rows: list<array<string, mixed>>}
     */
    public function impact(string $start, string $end): array
    {
        $rate = $this->rw->rate();
        $rows = [];
        [$unmatched, $up, $down] = [0, 0.0, 0.0];
        foreach ($this->rw->wrongPrincipals($start, $end) as $r) {
            if ($r['rw_doc'] === null || $r['rw_audit'] === null || (string) $r['audit_code'] === '') {
                $unmatched++;

                continue;
            }
            $delta = round($r['rw_audit'] - $r['rw_doc'], 4);
            $delta > 0 ? $up += $delta : $down += $delta;
            $rows[] = [...$r, 'delta' => $delta, 'baht' => round($delta * $rate, 2)];
        }
        [$up, $down] = [round($up, 4), round($down, 4)];

        return ['rate' => $rate, 'reference' => $this->rw->count(), 'unmatched' => $unmatched, 'up' => $up, 'down' => $down,
            'net' => round($up + $down, 4), 'rows' => $rows];
    }
}
