<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\Sampling\HaitRoundRepository;
use App\Domain\Hait\Sampling\HaitSampling;
use App\Domain\Hait\Sampling\PopulationCsv;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/** Replaces a round's population with a CSV list, each row in its stratum; or deletes it (it holds HN / AN) once drawn. */
final class ImportHaitRoundPopulation
{
    public function __construct(
        private HaitRoundRepository $rounds,
        private AuditLog $log,
        private Transaction $transaction,
    ) {}

    /**
     * @return array{rows: int, eligible: int, ineligible: int, no_stratum: int, skipped: int, duplicates: int, bad_dates: int, bad_codes: int, errors: list<string>}
     */
    public function import(int $id, string $csv, int $actorId): array
    {
        $round = $this->rounds->find($id) ?? throw new NotFoundException;
        if ($round->isClosed() || $round->isDrawn()) {
            throw new DomainException('รอบนี้สุ่มรายชื่อแล้วหรือปิดแล้ว — ล้างผลการสุ่มก่อนจึงจะนำเข้ารายชื่อประชากรใหม่ได้', 'file');
        }
        $parsed = PopulationCsv::parse($csv, $round->scope);
        $strata = $this->rounds->strata($round->scope);
        $stats = ['rows' => 0, 'eligible' => 0, 'ineligible' => 0, 'no_stratum' => 0];
        $rows = [];
        foreach ($parsed['rows'] as $row) {
            $a = HaitSampling::assign($row['pdx_code'], $strata);
            $stats['rows']++;
            $stats[$a['stratum'] === null ? 'no_stratum' : ($a['eligible'] ? 'eligible' : 'ineligible')]++;
            $rows[] = [...$row, 'stratum_code' => $a['stratum'], 'eligible' => $a['eligible']];
        }
        $this->transaction->run(fn () => $this->rounds->replacePopulation($id, $rows));
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'import_pop', null, (float) $stats['rows']);

        return [
            ...$stats,
            'skipped' => $parsed['skipped'],
            'duplicates' => $parsed['duplicates'],
            'bad_dates' => $parsed['bad_dates'],
            'bad_codes' => $parsed['bad_codes'],
            'errors' => $parsed['errors'],
        ];
    }

    /** The drawn records stay. */
    public function delete(int $id, int $actorId): int
    {
        $this->rounds->find($id) ?? throw new NotFoundException;
        $n = $this->rounds->deletePopulation($id);
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'delete_pop', null, (float) $n);

        return $n;
    }
}
