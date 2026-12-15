<?php

namespace App\Http\Resources;

use App\Domain\Master\Auditor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Auditor */
class AuditorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'profession_id' => $this->professionId,
            'profession' => $this->profession ? new ProfessionResource($this->profession) : null,
            'active' => $this->active,
        ];
    }
}
