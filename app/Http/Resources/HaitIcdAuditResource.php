<?php

namespace App\Http\Resources;

use App\Domain\Hait\HaitIcdAudit;
use App\Domain\Mra\AuditLogEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitIcdAudit */
class HaitIcdAuditResource extends JsonResource
{
    /** @param  list<AuditLogEntry>  $history */
    public function __construct(HaitIcdAudit $audit, private array $history = [])
    {
        parent::__construct($audit);
    }

    public function toArray(Request $request): array
    {
        $names = $this->names;

        return [
            'id' => $this->id,
            'scope' => $this->scope->value,
            'session_uid' => $this->sessionUid,
            'a3_id' => $this->a3Id,
            'hn' => $this->hn,
            'vn' => $this->vn,
            'an' => $this->an,
            'patient_name' => $this->patientName,
            'visit_date' => $this->visitDate,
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
            ],
            'total_codes' => $this->icd?->totalCodes ?? 0,
            'correct_codes' => $this->icd?->correctCodes ?? 0,
            'accuracy' => $this->icd?->accuracy ?? 0.0,
            'rows' => HaitIcdRowResource::collection($this->icd->rows ?? []),
            'history' => AuditLogEntryResource::collection($this->history),
        ];
    }
}
