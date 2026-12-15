<?php

namespace App\Http\Resources;

use App\Domain\Hait\HaitOpdVisit;
use App\Domain\Hait\HaitTopicScore;
use App\Domain\Hait\IcdRow;
use App\Domain\Mra\AuditLogEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitOpdVisit */
class HaitOpdVisitResource extends JsonResource
{
    /** @param  list<array{part: string, entry: AuditLogEntry}>  $history */
    public function __construct(HaitOpdVisit $visit, private array $history = [])
    {
        parent::__construct($visit);
    }

    public function toArray(Request $request): array
    {
        $names = $this->names;

        return [
            'id' => $this->id,
            'hn' => $this->hn,
            'vn' => $this->vn,
            'patient_name' => $this->patientName,
            'visit_date' => $this->visitDate,
            'visit_time' => $this->visitTime,
            'auditor_id' => $this->auditorId,
            'department_id' => $this->departmentId,
            'doctor_id' => $this->doctorId,
            'coder_id' => $this->coderId,
            'round_id' => $this->roundId,
            'audit_date' => $this->auditDate,
            'audit_time' => $this->auditTime,
            'recorder_id' => $this->recorderId,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'names' => [
                'department' => $names?->department,
                'doctor' => $names?->doctor,
                'auditor' => $names?->auditor,
                'coder' => $names?->coder,
                'round' => $names?->round,
                'recorder' => $names?->recorder,
                'updater' => $names?->updater,
            ],
            'a1' => $this->a1 === null ? null : [
                'id' => $this->a1Id,
                'total_score' => $this->a1->totalScore,
                'total_full_score' => $this->a1->totalFullScore,
                'total_percent' => $this->a1->totalPercent,
                'scores' => array_map(fn (HaitTopicScore $s) => [
                    'topic_id' => $s->topicId,
                    'score' => $s->score,
                    'na' => $s->na,
                    'remarks' => $s->remarks,
                ], $this->a1->scores),
            ],
            'icd' => $this->icd === null ? null : [
                'id' => $this->icdId,
                'total_codes' => $this->icd->totalCodes,
                'correct_codes' => $this->icd->correctCodes,
                'accuracy' => $this->icd->accuracy,
                'rows' => array_map(fn (IcdRow $r) => [
                    'seq' => $r->seq,
                    'type' => $r->type->value,
                    'doc_code' => $r->docCode,
                    'audit_code' => $r->auditCode,
                    'diagnosis' => $r->diagnosis,
                    'assessment' => $r->assessment,
                    'reason' => $r->reason,
                    'remark' => $r->remark,
                    'hint' => $r->hint,
                ], $this->icd->rows),
            ],
            'history' => array_map(fn (array $h) => ['part' => $h['part'], ...new AuditLogEntryResource($h['entry'])->toArray($request)], $this->history),
        ];
    }
}
