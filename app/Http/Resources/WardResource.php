<?php

namespace App\Http\Resources;

use App\Domain\Master\Ward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Ward */
class WardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'department_id' => $this->departmentId,
            'department_name' => $this->departmentName,
        ];
    }
}
