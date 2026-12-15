<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'max:200', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return ['password.confirmed' => 'รหัสผ่านใหม่และยืนยันรหัสผ่านไม่ตรงกัน'];
    }
}
