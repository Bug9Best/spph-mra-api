<?php

namespace App\Http\Resources;

use App\Domain\Mra\PsychRehab;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PsychRehab */
class PsychRehabResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'profession_id' => $this->professionId,
            'profession_name' => $this->professionName,
            'auditor_id' => $this->auditorId,
            'auditor_name' => $this->auditorName,
            'round_no' => $this->roundNo,
            'na' => $this->score->na,
            'missing' => $this->score->missing,
            'no_record' => $this->score->noRecord,
            'checked' => $this->score->checked,
            'na_columns' => $this->score->naColumns,
            'remark' => $this->remark,
            'raw_score' => $this->rawScore(),
            'max_score' => $this->fullScore(),
        ];
    }
}
