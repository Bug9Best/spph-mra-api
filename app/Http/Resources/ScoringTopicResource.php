<?php

namespace App\Http\Resources;

use App\Domain\Mra\ScoringTopic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ScoringTopic */
class ScoringTopicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'max_criteria' => $this->maxCriteria,
            'can_be_na' => $this->canBeNa,
        ];
    }
}
