<?php

namespace App\Http\Resources;

use App\Domain\Hait\HaitTopic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HaitTopic */
class HaitTopicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'min_score' => $this->minScore,
            'max_score' => $this->maxScore,
            'can_be_na' => $this->canBeNa,
            'rubric' => array_map(fn (int $score, string $text) => ['score' => $score, 'text' => $text], array_keys($this->rubric), $this->rubric),
        ];
    }
}
