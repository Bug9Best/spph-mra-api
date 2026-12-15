<?php

namespace App\Http\Requests;

use App\Domain\Identity\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'password' => [$this->isMethod('POST') ? 'required' : 'nullable', 'string', 'max:200'],
            'full_name' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::enum(Role::class)],
        ];
    }
}
