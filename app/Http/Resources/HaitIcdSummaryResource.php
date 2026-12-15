<?php

namespace App\Http\Resources;

use App\Domain\Hait\HaitIcdSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitIcdSummary */
class HaitIcdSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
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
            'department_name' => $this->department,
            'doctor_name' => $this->doctor,
            'round_name' => $this->round,
            'recorder_name' => $this->recorder,
            'updated_at' => $this->updatedAt,
            'total_codes' => $this->totalCodes,
            'correct_codes' => $this->correctCodes,
            'accuracy' => $this->accuracy,
            'principal_code' => $this->principalCode,
            'principal_assessment' => $this->principalAssessment,
        ];
    }
}
