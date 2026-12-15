<?php

namespace App\Http\Resources;

use App\Domain\Hait\HaitOpdVisitSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitOpdVisitSummary */
class HaitOpdVisitSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hn' => $this->hn,
            'vn' => $this->vn,
            'patient_name' => $this->patientName,
            'visit_date' => $this->visitDate,
            'visit_time' => $this->visitTime,
            'department_name' => $this->department,
            'doctor_name' => $this->doctor,
            'round_name' => $this->round,
            'recorder_name' => $this->recorder,
            'updated_at' => $this->updatedAt,
            'a1' => $this->a1Id === null ? null : [
                'id' => $this->a1Id,
                'total_score' => $this->a1Score,
                'total_full_score' => $this->a1FullScore,
                'total_percent' => $this->a1Percent,
            ],
            'icd' => $this->icdId === null ? null : [
                'id' => $this->icdId,
                'total_codes' => $this->totalCodes,
                'correct_codes' => $this->correctCodes,
                'accuracy' => $this->accuracy,
                'principal_code' => $this->principalCode,
                'principal_assessment' => $this->principalAssessment,
            ],
        ];
    }
}
