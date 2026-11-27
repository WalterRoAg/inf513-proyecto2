<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PagoRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cod_plan'))) {
            $this->merge(['cod_plan' => strtoupper(trim($this->input('cod_plan')))]);
        }
        $this->merge(['clave_intento' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return match ($this->route()->getName()) {
            'fase3.metodo.crear' => [
                'tipo' => 'required|in:TARJETA_STRIPE,QR,TRANSFERENCIA',
                'marca' => 'required_if:tipo,TARJETA_STRIPE|nullable|string|max:30',
                'ultimos_digitos' => ['required_if:tipo,TARJETA_STRIPE', 'nullable', 'string', 'regex:/\A[0-9]{4}\z/'],
                'stripe_payment_method_id' => ['nullable', 'string', 'max:120', 'regex:/\Apm_[A-Za-z0-9_]+\z/'],
                'predeterminado' => 'sometimes|boolean',
                'numero_tarjeta' => 'prohibited', 'pan' => 'prohibited', 'cvv' => 'prohibited', 'cvc' => 'prohibited',
            ],
            'fase3.plan.crear' => [
                'cod_plan' => 'required|string|max:30|unique:plan_pago,cod_plan', 'nombre' => 'required|string|max:100',
                'numero_cuotas' => 'required|integer|min:1|max:2147483647', 'descripcion' => 'nullable|string|max:200',
            ],
            'fase3.plan.actualizar' => [
                'nombre' => 'sometimes|required|string|max:100', 'descripcion' => 'nullable|string|max:200',
                'activo' => 'sometimes|boolean', 'numero_cuotas' => 'prohibited', 'cod_plan' => 'prohibited',
            ],
            'fase3.pago.procesar' => [
                'postulacion_id' => 'required|integer|min:1', 'cod_plan' => 'required|string|max:30',
                'metodo_pago_id' => 'sometimes|required|integer|min:1', 'clave_intento' => 'nullable|string|max:255',
            ],
            'fase3.cuota.pagar' => ['metodo_pago_id' => 'sometimes|required|integer|min:1', 'clave_intento' => 'nullable|string|max:255'],
            'fase3.metodo.predeterminado' => [],
            'fase3.pago.checkout.verificar' => [
                'session_id' => ['nullable', 'string', 'regex:/\Acs_test_[A-Za-z0-9_]{1,150}\z/'],
                'cancelar' => 'sometimes|boolean',
            ],
        };
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'required_if' => 'El campo :attribute es obligatorio para este tipo de método.',
            'integer' => 'Ingrese un entero válido en :attribute.',
            'min' => 'El valor de :attribute debe ser al menos :min.',
            'max' => 'El valor de :attribute supera el límite permitido.',
            'string' => 'El campo :attribute debe ser texto.',
            'boolean' => 'El campo :attribute debe ser verdadero o falso.',
            'in' => 'Seleccione un tipo de método válido.',
            'unique' => 'Ya existe un registro con ese valor de :attribute.',
            'regex' => 'El formato de :attribute no es válido.',
            'prohibited' => 'El campo :attribute no está permitido.',
        ];
    }
}
