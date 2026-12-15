<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RemarkRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'topic_id' => ['required', 'integer'],
            'text' => ['required', 'string', 'max:255'],
        ];
    }
}
