<?php

namespace App\Http\Resources;

use App\Domain\Hait\Sampling\HaitRoundSample;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitRoundSample */
class HaitRoundSampleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hn' => $this->hn,
            'vn' => $this->vn,
            'an' => $this->an,
            'visit_date' => $this->visitDate,
            'stratum' => $this->stratum,
            'status' => $this->status,
            'skip_reason' => $this->skipReason,
            'audit_session_id' => $this->auditSessionId,
        ];
    }
}
