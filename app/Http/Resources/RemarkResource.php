<?php

namespace App\Http\Resources;

use App\Domain\Master\StandardRemark;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StandardRemark */
class RemarkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'topic_id' => $this->topicId,
            'topic_name' => $this->topicName,
            'text' => $this->text,
        ];
    }
}
