<?php

namespace App\Http\Requests;

use App\Support\Auditoria;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return ['correo' => ['required', 'string', 'email', 'max:160'], 'password' => ['required', 'string']];
    }

    public function messages(): array
    {
        return [
            'correo.*' => 'Ingrese un correo electrónico válido de hasta 160 caracteres.',
            'password.*' => 'Ingrese la contraseña.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $correo = $this->input('correo');
        Auditoria::registrar($this, 'LOGIN_FAIL', correo: is_string($correo) ? mb_substr($correo, 0, 160) : null);
        parent::failedValidation($validator);
    }
}
