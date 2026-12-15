<?php

namespace App\Http\Resources;

use App\Domain\Mra\IpdAuditSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IpdAuditSummary */
class IpdAuditSummaryResource extends JsonResource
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
            'ward_name' => $this->wardName,
            'doctor_name' => $this->doctorName,
            'auditor_name' => $this->auditorName,
            'recorder_name' => $this->recorderName,
        ];
    }
}
