<?php

namespace App\Http\Resources;

use App\Domain\Hait\IcdRow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IcdRow */
class HaitIcdRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'seq' => $this->seq,
            'type' => $this->type->value,
            'doc_code' => $this->docCode,
            'audit_code' => $this->auditCode,
            'diagnosis' => $this->diagnosis,
            'assessment' => $this->assessment,
            'reason' => $this->reason,
            'remark' => $this->remark,
            'hint' => $this->hint,
        ];
    }
}
