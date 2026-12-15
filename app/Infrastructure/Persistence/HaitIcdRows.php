<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\IcdRow;
use App\Domain\Hait\IcdType;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The rows of an ICD audit head (audit_hait_icd_detail), shared by the A1+A2 visits and the standalone A2 / A4 audits. */
final class HaitIcdRows
{
    /** @return list<IcdRow> */
    public function read(int $headId): array
    {
        return DB::table('audit_hait_icd_detail')->where('session_id', $headId)
            ->orderByRaw('COALESCE(seq, 9999)')->orderBy('id')->get()
            ->map(fn (object $d) => new IcdRow(
                IcdType::fromLegacy($d->icd_type, (string) $d->code_type),
                $d->doc_code,
                $d->audit_code,
                $d->assessment_code,
                $d->diagnosis_text,
                $d->reason_code,
                $d->remark,
                $d->auto_hint,
                (int) $d->seq,
            ))
            ->values()
            ->all();
    }

    /** Replaces the head's rows. @param  list<IcdRow>  $rows */
    public function write(int $headId, array $rows): void
    {
        DB::table('audit_hait_icd_detail')->where('session_id', $headId)->delete();
        foreach ($rows as $row) {
            DB::table('audit_hait_icd_detail')->insert([
                'session_id' => $headId,
                'code_type' => $row->type->legacyCodeType(),
                'icd_type' => $row->type->value,
                'doc_code' => $row->docCode,
                'audit_code' => $row->auditCode,
                'assessment_code' => $row->assessment,
                'diagnosis_text' => $row->diagnosis,
                'reason_code' => $row->reason,
                'remark' => $row->remark,
                'auto_hint' => $row->hint,
                'seq' => $row->seq,
            ]);
        }
    }

    /**
     * The principal diagnosis row of each head: its code (the audited one, else the coder's) and its letter.
     *
     * @param  iterable<int>  $headIds
     * @return array<int, array{code: ?string, assessment: ?string}>
     */
    public function principals(iterable $headIds): array
    {
        $ids = collect($headIds)->filter()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return DB::table('audit_hait_icd_detail')
            ->whereIn('session_id', $ids)
            ->where(fn (Builder $q) => $q->where('icd_type', '1')->orWhere(fn (Builder $w) => $w->whereNull('icd_type')->where('code_type', 'PDX')))
            ->orderBy('id')
            ->get(['session_id', 'audit_code', 'doc_code', 'assessment_code'])
            ->unique('session_id')
            ->mapWithKeys(fn (object $p) => [(int) $p->session_id => ['code' => $p->audit_code ?: $p->doc_code, 'assessment' => $p->assessment_code]])
            ->all();
    }

    public function delete(int $headId): void
    {
        DB::table('audit_hait_icd_detail')->where('session_id', $headId)->delete();
    }
}
