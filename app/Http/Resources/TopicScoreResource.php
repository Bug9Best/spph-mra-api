<?php

namespace App\Http\Resources;

use App\Domain\Mra\TopicScore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TopicScore */
class TopicScoreResource extends JsonResource
{
    /** @param  array<int, int>  $maxCriteria  topic id => criteria count */
    public function __construct(TopicScore $score, private array $maxCriteria = [])
    {
        parent::__construct($score);
    }

    public function toArray(Request $request): array
    {
        $max = $this->maxCriteria[$this->topicId] ?? TopicScore::COLUMNS;

        return [
            'topic_id' => $this->topicId,
            'na' => $this->na,
            'missing' => $this->missing,
            'no_record' => $this->noRecord,
            'checked' => $this->checked,
            'na_columns' => $this->naColumns,
            'remarks' => $this->remarks,
            'raw_score' => $this->rawScore($max),
            'max_score' => $this->fullScore($max),
        ];
    }
}
