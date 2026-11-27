<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public const DUPLICADOS = [
        'ci' => 'Ya existe un usuario con este CI.',
        'correo' => 'Ya existe un usuario con este correo.',
        'registro' => 'Ya existe un usuario con este registro.',
    ];

    public function rules(): array
    {
        return [
            'ci' => ['bail', 'required', 'string', 'regex:/\A[0-9]+\z/', 'max:20', 'unique:usuario,ci'],
            'registro' => ['bail', 'nullable', 'string', 'max:20', 'unique:usuario,registro'],
            'nombres' => ['required', 'string', 'max:100'],
            'apellidos' => ['required', 'string', 'max:120'],
            'correo' => ['bail', 'required', 'string', 'email', 'max:160', 'unique:usuario,correo'],
            'password' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('La contraseña no puede superar 72 bytes.');
                }
            }],
            'telefono' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'ci.unique' => self::DUPLICADOS['ci'],
            'correo.unique' => self::DUPLICADOS['correo'],
            'registro.unique' => self::DUPLICADOS['registro'],
            'ci.*' => 'Ingrese un CI de hasta 20 dígitos.',
            'registro.*' => 'Ingrese un registro de hasta 20 caracteres.',
            'nombres.*' => 'Ingrese los nombres, hasta 100 caracteres.',
            'apellidos.*' => 'Ingrese los apellidos, hasta 120 caracteres.',
            'correo.*' => 'Ingrese un correo electrónico válido de hasta 160 caracteres.',
            'password.*' => 'Ingrese la contraseña.',
            'telefono.*' => 'Ingrese un teléfono de hasta 30 caracteres.',
        ];
    }
}
