<?php

namespace App\Http\Resources;

use App\Domain\Hait\Sampling\HaitSamplingRound;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitSamplingRound */
class HaitSamplingRoundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'scope' => $this->scope->value,
            'period_start' => $this->periodStart,
            'period_end' => $this->periodEnd,
            'population_visits' => $this->populationVisits,
            'sample_pct' => $this->samplePercent,
            'target_n' => $this->targetSize,
            'status' => $this->status,
            'seed' => $this->seed,
            'drawn_at' => $this->drawnAt,
            'created_at' => $this->createdAt,
            'closed_at' => $this->closedAt,
            'drawn' => $this->drawn,
            'audited' => $this->audited,
        ];
    }
}
