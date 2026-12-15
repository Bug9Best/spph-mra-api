<?php

namespace App\Http\Resources;

use App\Domain\Mra\AuditLogEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLogEntry */
class AuditLogEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'timestamp' => $this->timestamp,
            'user_name' => $this->userName,
            'action' => $this->action,
            'score_before' => $this->scoreBefore,
            'score_after' => $this->scoreAfter,
        ];
    }
}
