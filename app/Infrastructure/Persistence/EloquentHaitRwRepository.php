<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\Rw\HaitRwRepository;
use Illuminate\Support\Facades\DB;

final class EloquentHaitRwRepository implements HaitRwRepository
{
    private const DEFAULT_RATE = 8350.0;

    public function count(): int
    {
        return DB::table('hait_rw_ref')->count();
    }

    public function sample(int $limit): array
    {
        return DB::table('hait_rw_ref')->orderBy('icd10')->limit($limit)->get()
            ->map(fn (object $r) => ['icd10' => (string) $r->icd10, 'avg_rw' => (float) $r->avg_rw, 'note' => $r->note])
            ->all();
    }

    public function upsert(array $rows): void
    {
        $now = now();
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('hait_rw_ref')->upsert(array_map(fn (array $r) => [...$r, 'updated_at' => $now], $chunk), ['icd10'], ['avg_rw', 'note', 'updated_at']);
        }
    }

    public function clear(): int
    {
        return DB::table('hait_rw_ref')->delete();
    }

    public function rate(): float
    {
        $v = DB::table('hait_settings')->where('setting_key', 'rw_base_rate')->value('setting_value');

        return $v !== null && (float) $v > 0 ? (float) $v : self::DEFAULT_RATE;
    }

    public function saveRate(float $rate, int $userId): void
    {
        DB::table('hait_settings')->updateOrInsert(
            ['setting_key' => 'rw_base_rate'],
            ['setting_value' => (string) $rate, 'updated_by' => $userId, 'updated_at' => now()],
        );
    }

    public function wrongPrincipals(string $start, string $end): array
    {
        return DB::table('audit_hait_icd_detail as d')
            ->join('audit_hait_icd_head as h', 'h.session_id', '=', 'd.session_id')
            ->leftJoin('hait_rw_ref as a', 'a.icd10', '=', 'd.doc_code')
            ->leftJoin('hait_rw_ref as b', 'b.icd10', '=', 'd.audit_code')
            ->where('h.scope', 'IPD')->where('d.code_type', 'PDX')
            ->where('d.assessment_code', '<>', 'Y')->where('d.assessment_code', '<>', '')
            ->whereBetween('h.visit_date', [$start, $end])
            ->orderBy('h.visit_date')->orderBy('h.an')
            ->get(['h.an', 'h.hn', 'h.visit_date', 'd.doc_code', 'd.audit_code', 'd.assessment_code', 'a.avg_rw as rw_doc', 'b.avg_rw as rw_audit'])
            ->map(fn (object $r) => [
                'an' => $r->an, 'hn' => (string) $r->hn, 'visit_date' => substr((string) $r->visit_date, 0, 10),
                'doc_code' => $r->doc_code, 'audit_code' => $r->audit_code, 'assessment' => (string) $r->assessment_code,
                'rw_doc' => $r->rw_doc === null ? null : (float) $r->rw_doc, 'rw_audit' => $r->rw_audit === null ? null : (float) $r->rw_audit,
            ])
            ->all();
    }
}
