<?php

namespace App\Http\Resources;

use App\Domain\Mra\PsychOpdAuditSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PsychOpdAuditSummary */
class PsychOpdAuditSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vn' => $this->vn,
            'hn' => $this->hn,
            'patient_name' => $this->patientName,
            'visit_date' => $this->visitDate,
            'total_percent' => $this->totalPercent,
            'created_at' => $this->createdAt,
            'department_name' => $this->departmentName,
            'doctor_name' => $this->doctorName,
            'auditor_name' => $this->auditorName,
            'rehab_professions' => $this->rehabProfessions,
            'recorder_name' => $this->recorderName,
        ];
    }
}
