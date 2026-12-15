<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AuditorRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'profession_id' => ['required', 'integer'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
