<?php

namespace App\Http\Resources;

use App\Domain\Hait\Sampling\HaitQuotaProgress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitQuotaProgress */
class HaitQuotaProgressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'label' => $this->label,
            'quota_pct' => $this->quotaPercent,
            'quota' => $this->quota,
            'population' => $this->population,
            'drawn' => $this->drawn,
            'audited' => $this->audited,
            'skipped' => $this->skipped,
            'remaining' => $this->remaining(),
            'shortage' => $this->shortage(),
        ];
    }
}
