<?php

namespace App\Http\Resources;

use App\Domain\Hait\HaitIpdSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitIpdSummary */
class HaitIpdSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'an' => $this->an,
            'hn' => $this->hn,
            'patient_name' => $this->patientName,
            'admit_date' => $this->admitDate,
            'discharge_date' => $this->dischargeDate,
            'ward_name' => $this->ward,
            'doctor_name' => $this->doctor,
            'round_name' => $this->round,
            'recorder_name' => $this->recorder,
            'updated_at' => $this->updatedAt,
            'total_score' => $this->totalScore,
            'total_full_score' => $this->totalFullScore,
            'total_percent' => $this->totalPercent,
            'icd' => $this->icdId === null ? null : ['id' => $this->icdId, 'accuracy' => $this->accuracy],
        ];
    }
}
