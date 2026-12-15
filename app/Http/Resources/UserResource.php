<?php

namespace App\Http\Resources;

use App\Domain\Identity\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'full_name' => $this->fullName,
            'role' => $this->role->value,
            'created_at' => $this->createdAt?->format(DATE_ATOM),
        ];
    }
}
