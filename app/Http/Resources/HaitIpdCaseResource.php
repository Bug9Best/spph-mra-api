<?php

namespace App\Http\Resources;

use App\Domain\Hait\HaitIpdCase;
use App\Domain\Hait\HaitTopicScore;
use App\Domain\Mra\AuditLogEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitIpdCase */
class HaitIpdCaseResource extends JsonResource
{
    /** @param  list<array{part: string, entry: AuditLogEntry}>  $history */
    public function __construct(HaitIpdCase $case, private array $history = [])
    {
        parent::__construct($case);
    }

    public function toArray(Request $request): array
    {
        $names = $this->names;

        return [
            'id' => $this->id,
            'an' => $this->an,
            'hn' => $this->hn,
            'patient_name' => $this->patientName,
            'admit_date' => $this->admitDate,
            'discharge_date' => $this->dischargeDate,
            'audit_date' => $this->auditDate,
            'auditor_id' => $this->auditorId,
            'department_id' => $this->departmentId,
            'ward_id' => $this->wardId,
            'doctor_id' => $this->doctorId,
            'coder_id' => $this->coderId,
            'round_id' => $this->roundId,
            'recorder_id' => $this->recorderId,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'names' => [
                'department' => $names?->department,
                'ward' => $names?->ward,
                'doctor' => $names?->doctor,
                'auditor' => $names?->auditor,
                'coder' => $names?->coder,
                'round' => $names?->round,
                'recorder' => $names?->recorder,
                'updater' => $names?->updater,
            ],
            'a3' => $this->a3 === null ? null : [
                'total_score' => $this->a3->totalScore,
                'total_full_score' => $this->a3->totalFullScore,
                'total_percent' => $this->a3->totalPercent,
                'scores' => array_map(fn (HaitTopicScore $s) => [
                    'topic_id' => $s->topicId,
                    'score' => $s->score,
                    'na' => $s->na,
                    'remarks' => $s->remarks,
                ], $this->a3->scores),
            ],
            'icd' => $this->icd === null ? null : [
                'id' => $this->icdId,
                'total_codes' => $this->icd->totalCodes,
                'correct_codes' => $this->icd->correctCodes,
                'accuracy' => $this->icd->accuracy,
                'rows' => HaitIcdRowResource::collection($this->icd->rows),
            ],
            'history' => array_map(fn (array $h) => ['part' => $h['part'], ...new AuditLogEntryResource($h['entry'])->toArray($request)], $this->history),
        ];
    }
}
