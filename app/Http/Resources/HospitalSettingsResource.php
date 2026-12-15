<?php

namespace App\Http\Resources;

use App\Domain\Hospital\HospitalSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HospitalSettings */
class HospitalSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'address' => $this->address,
            'province' => $this->province,
            'affiliation' => $this->affiliation,
            'size' => $this->size,
            'bed_count' => $this->bedCount,
            'phone' => $this->phone,
            'logo_url' => $this->logoPath ? '/api/v1/public/hospital/logo?v='.rawurlencode(basename($this->logoPath)) : null,
        ];
    }
}
