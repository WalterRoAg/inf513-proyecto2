<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreferenciasRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tema_preferido' => ['sometimes', 'required', Rule::in(['ninos', 'jovenes', 'adultos'])],
            'modo_oscuro' => ['sometimes', function (string $attribute, mixed $value, \Closure $fail): void {
                if (!is_bool($value)) {
                    $fail('El modo oscuro debe ser verdadero o falso.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return ['tema_preferido.*' => 'Seleccione un tema válido: niños, jóvenes o adultos.'];
    }
}
