<?php

namespace App\Application\Report;

use App\Domain\Report\PsychModule;
use App\Domain\Report\PsychRehabEntry;
use App\Domain\Report\PsychReportSource;
use App\Domain\Report\ReportPeriod;

/**
 * The Rehabilitation record reports of Psych IPD / OPD, by audit date: the percent per profession, the percent
 * per auditor, and the rows of one profession.
 *
 * A case's rows of one profession (and auditor) count once, at their best round, as the legacy auditor and OPD
 * reports did; criteria marked NA ([NA_Cn]) leave the full score, and OPD rows score out of 7, not 9.
 */
final class PsychRehabReport
{
    public function __construct(private PsychReportSource $source) {}

    /** @return array<string, mixed> */
    public function byProfession(PsychModule $module, ReportPeriod $period): array
    {
        $entries = $this->source->rehab($module, $period->start, $period->end);
        $best = $this->best($entries, fn (PsychRehabEntry $e) => $e->case->key.'|'.$e->rehab->professionId);
        $rows = $this->tally($best, fn (PsychRehabEntry $e) => $e->rehab->professionId, fn (PsychRehabEntry $e) => [
            'profession_id' => $e->rehab->professionId,
            'name' => $e->rehab->professionName ?? 'ID '.$e->rehab->professionId,
        ]);
        usort($rows, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return ['start' => $period->start, 'end' => $period->end, 'criteria' => $module->rehabCriteria(), 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    public function byAuditor(PsychModule $module, ReportPeriod $period): array
    {
        $byHead = $module->rehabByHeadAuditor();
        $auditorId = fn (PsychRehabEntry $e) => $byHead ? $e->case->auditorId : $e->rehab->auditorId;
        $entries = array_values(array_filter(
            $this->source->rehab($module, $period->start, $period->end),
            fn (PsychRehabEntry $e) => ! $byHead || $e->case->auditorId !== null,
        ));
        $best = $this->best($entries, fn (PsychRehabEntry $e) => $e->case->key.'|'.$e->rehab->professionId.'|'.($auditorId($e) ?? 0));
        $rows = $this->tally($best, fn (PsychRehabEntry $e) => $auditorId($e) ?? 0, fn (PsychRehabEntry $e) => [
            'auditor_id' => $auditorId($e),
            'name' => ($byHead ? $e->case->auditorName : $e->rehab->auditorName) ?? '-',
        ]);
        usort($rows, fn (array $a, array $b) => [$b['records'], $a['name']] <=> [$a['records'], $b['name']]);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'criteria' => $module->rehabCriteria(),
            'by_audit_auditor' => $byHead,
            'rows' => $rows,
        ];
    }

    /**
     * Every rehab row of one profession, optionally of one rehab auditor, newest audit first.
     *
     * @return array<string, mixed>
     */
    public function detail(PsychModule $module, ReportPeriod $period, int $professionId, ?int $auditorId): array
    {
        $entries = array_values(array_filter(
            $this->source->rehab($module, $period->start, $period->end, $professionId),
            fn (PsychRehabEntry $e) => $auditorId === null || $e->rehab->auditorId === $auditorId,
        ));
        usort($entries, fn (PsychRehabEntry $a, PsychRehabEntry $b) => [$b->case->auditDate, $a->case->key, $a->rehab->roundNo]
            <=> [$a->case->auditDate, $b->case->key, $b->rehab->roundNo]);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'criteria' => $module->rehabCriteria(),
            'rows' => array_map(fn (PsychRehabEntry $e) => [
                'audit_id' => $e->case->id,
                'audit_date' => $e->case->auditDate,
                'case_key' => $e->case->key,
                'hn' => $e->case->hn,
                'patient_name' => $e->case->patientName,
                'auditor_name' => $e->rehab->auditorName,
                'round_no' => $e->rehab->roundNo,
                'raw' => $e->rehab->rawScore(),
                'full' => $e->rehab->fullScore(),
                'status' => $this->status($e),
            ], $entries),
        ];
    }

    /**
     * The best round of each group: the highest score, then the highest full score.
     *
     * @param  list<PsychRehabEntry>  $entries
     * @param  callable(PsychRehabEntry): string  $key
     * @return list<PsychRehabEntry>
     */
    private function best(array $entries, callable $key): array
    {
        $best = [];
        foreach ($entries as $entry) {
            $k = $key($entry);
            $current = $best[$k] ?? null;
            if ($current === null || [$entry->rehab->rawScore(), $entry->rehab->fullScore()] > [$current->rehab->rawScore(), $current->rehab->fullScore()]) {
                $best[$k] = $entry;
            }
        }

        return array_values($best);
    }

    /**
     * @param  list<PsychRehabEntry>  $entries
     * @param  callable(PsychRehabEntry): int  $group
     * @param  callable(PsychRehabEntry): array<string, mixed>  $label
     * @return list<array<string, mixed>>
     */
    private function tally(array $entries, callable $group, callable $label): array
    {
        $rows = [];
        foreach ($entries as $entry) {
            $g = $group($entry);
            $rows[$g] ??= [...$label($entry), 'records' => 0, 'raw' => 0, 'full' => 0];
            $rows[$g]['records']++;
            $rows[$g]['raw'] += $entry->rehab->rawScore();
            $rows[$g]['full'] += $entry->rehab->fullScore();
        }

        return array_values(array_map(fn (array $r) => [...$r, 'percent' => $r['full'] > 0 ? round($r['raw'] / $r['full'] * 100, 2) : null], $rows));
    }

    private function status(PsychRehabEntry $e): string
    {
        $score = $e->rehab->score;

        return $score->na ? 'na' : ($score->missing ? 'missing' : ($score->noRecord ? 'no_record' : 'ok'));
    }
}
