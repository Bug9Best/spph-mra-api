<?php

namespace App\Http\Resources;

use App\Domain\Mra\PsychAuditSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PsychAuditSummary */
class PsychAuditSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'an' => $this->an,
            'hn' => $this->hn,
            'patient_name' => $this->patientName,
            'discharge_date' => $this->dischargeDate,
            'total_percent' => $this->totalPercent,
            'created_at' => $this->createdAt,
            'doctor_name' => $this->doctorName,
            'auditor_name' => $this->auditorName,
            'profession_name' => $this->professionName,
            'co_auditor_name' => $this->coAuditorName,
            'rehab_professions' => $this->rehabProfessions,
            'recorder_name' => $this->recorderName,
            'recorder_id' => $this->recorderId,
        ];
    }
}
