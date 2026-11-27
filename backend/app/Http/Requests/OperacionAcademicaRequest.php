<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OperacionAcademicaRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('fase2.cargo.crear') && is_string($this->input('sigla'))) {
            $this->merge(['sigla' => strtoupper(trim($this->input('sigla')))]);
        }
        if ($this->routeIs('fase2.area.guardar', 'fase2.evaluacion.examen') && is_string($this->input('area'))) {
            $this->merge(['area' => mb_strtolower(trim($this->input('area')))]);
        }
        if ($this->routeIs('fase2.visita.registrar') && is_string($this->input('ruta'))) {
            $this->merge(['ruta' => self::rutaLocal($this->input('ruta'))]);
        }
    }

    public static function rutaLocal(string $ruta): string
    {
        $ruta = trim($ruta);
        if ($ruta === '' || str_contains($ruta, '://') || str_starts_with($ruta, '//') || str_contains($ruta, '\\')) {
            return '';
        }

        return '/'.ltrim(explode('?', $ruta, 2)[0], '/');
    }

    public function rules(): array
    {
        return match ($this->route()->getName()) {
            'fase2.usuario.crear', 'fase2.usuario.actualizar' => $this->usuario(),
            'fase2.usuario.estado' => ['activo' => 'required|boolean'],
            'fase2.convocatoria.crear', 'fase2.convocatoria.actualizar' => $this->convocatoria(),
            'fase2.cargo.crear', 'fase2.cargo.actualizar' => $this->cargo(),
            'fase2.oferta.guardar' => ['sigla_cargo' => 'required|string|exists:cargo,sigla', 'plazas' => 'required|integer|min:0|max:2147483647'],
            'fase2.area.guardar' => ['area' => 'required|string|max:80', 'peso' => 'required|numeric|between:0.01,100|decimal:0,2'],
            'fase2.documento.crear', 'fase2.documento.actualizar' => $this->documento(),
            'fase2.postulacion.crear' => [
                'cod_convocatoria' => 'required|string|exists:convocatoria,cod_convocatoria',
                'sigla_cargo' => 'required|string|exists:cargo,sigla',
                'modalidad' => 'required|in:PRESENCIAL,VIRTUAL,AMBAS',
                'descripcion_expediente' => 'required|string|max:200',
                'archivo' => 'required|file|mimes:pdf|max:5120',
            ],
            'fase2.expediente.adjuntar' => ['descripcion_expediente' => 'required|string|max:200', 'archivo' => 'required|file|mimes:pdf|max:5120'],
            'fase2.evaluacion.asignar' => ['postulacion_id' => 'required|integer|min:1', 'evaluador_ci' => 'required|string|max:20', 'tipo' => 'required|string|max:80'],
            'fase2.evaluacion.requisito' => ['postulacion_id' => 'required|integer|min:1',
                'requisito' => ['required', Rule::in(array_keys(\App\Services\NormativaAcademica::REQUISITOS))],
                'cumple' => 'required|boolean', 'observacion' => 'required|string|max:1000',
                'valor_verificado' => 'nullable|numeric|between:0,100|decimal:0,2'],
            'fase2.evaluacion.habilitar' => ['estado' => 'required|in:APROBADO,RECHAZADO',
                'observacion' => 'required_if:estado,RECHAZADO|nullable|string|max:1000'],
            'fase2.evaluacion.merito', 'fase2.evaluacion.examen' => [
                'postulacion_id' => 'required|integer|min:1', 'puntaje' => 'required|numeric|between:0,100|decimal:0,2', 'observacion' => 'nullable|string',
            ] + ($this->routeIs('fase2.evaluacion.merito') ? ['criterio' => 'required|string|max:200'] : ['area' => 'required|string|max:80']),
            'fase2.ranking.desempate' => [
                'cod_convocatoria' => 'required|string|max:30', 'sigla_cargo' => 'required|string|max:25',
                'postulaciones_ordenadas' => 'required|array|list|min:2',
                'postulaciones_ordenadas.*' => 'required|integer|min:1|distinct',
                'justificacion' => 'required|string|min:10|max:500',
                'notas_examen' => 'required|array|list|min:2',
                'notas_examen.*' => 'required|numeric|between:0,100|decimal:0,2',
            ],
            'fase2.ranking.adjudicar' => ['postulacion_id' => 'required|integer|min:1', 'asignar' => 'required|boolean'],
            'fase2.visita.registrar' => ['ruta' => 'required|string|max:150', 'titulo' => 'nullable|string|max:100'],
            default => throw new \LogicException('Falta configurar la validación de la ruta.'),
        };
    }

    private function usuario(): array
    {
        $crear = $this->routeIs('fase2.usuario.crear');
        $correo = Rule::unique('usuario', 'correo');
        $registro = Rule::unique('usuario', 'registro');
        if (!$crear) {
            $correo->ignore($this->route('ci'), 'ci');
            $registro->ignore($this->route('ci'), 'ci');
        }

        return [
            'ci' => $crear ? ['required', 'string', 'regex:/\A[0-9]+\z/', 'max:20', 'unique:usuario,ci'] : 'prohibited',
            'registro' => ['nullable', 'string', 'max:20', $registro],
            'nombres' => 'required|string|min:2|max:100',
            'apellidos' => 'required|string|min:2|max:120',
            'correo' => ['required', 'email', 'max:160', $correo],
            'password' => [$crear ? 'required' : 'sometimes', 'required_with:password', 'string', 'min:8', function ($campo, $valor, $fail): void {
                if (is_string($valor) && strlen($valor) > 72) {
                    $fail('La contraseña no puede superar 72 bytes.');
                }
            }],
            'cod_rol' => 'required|exists:rol,cod_rol', 'telefono' => 'nullable|string|max:30',
            'activo' => 'sometimes|boolean',
        ];
    }

    private function convocatoria(): array
    {
        $crear = $this->routeIs('fase2.convocatoria.crear');
        return [
            'cod_convocatoria' => $crear ? 'required|string|max:30|unique:convocatoria,cod_convocatoria' : 'prohibited',
            'titulo' => 'required|string|max:200', 'gestion' => 'sometimes|string|max:15',
            'tipo_auxiliatura' => 'required|in:DOCENCIA_ASIGNATURA,DOCENCIA_SALA_COMPUTO,LABORATORIO_SERVICIO',
            'fecha_inicio' => 'required|date_format:Y-m-d', 'fecha_fin' => 'required|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'fecha_examen' => 'nullable|date_format:Y-m-d', 'fecha_resultados' => 'nullable|date_format:Y-m-d',
            'estado' => 'sometimes|in:BORRADOR,ABIERTA,CERRADA,CANCELADA,FINALIZADA',
            'plazas_totales' => 'required|integer|min:0|max:2147483647',
            'max_postulaciones' => 'sometimes|integer|min:1|max:4',
            'hora_cierre' => 'sometimes|required|date_format:H:i',
            'ppa_minimo' => 'sometimes|required|numeric|between:0,100|decimal:0,2',
            'semestre_minimo' => 'sometimes|required|integer|between:1,100',
            'baremo_meritos' => ['sometimes', 'array:'.implode(',', array_keys(\App\Services\NormativaAcademica::RUBROS))],
            'baremo_meritos.*' => 'required|numeric|between:0.01,100|decimal:0,2',
            'costo_inscripcion' => 'required|numeric|between:0,99999999.99|decimal:0,2',
        ];
    }

    private function cargo(): array
    {
        $crear = $this->routeIs('fase2.cargo.crear');
        $presencia = $crear ? 'required' : 'sometimes|required';

        return [
            'sigla' => $crear ? 'required|string|max:25|unique:cargo,sigla' : 'prohibited',
            'nombre' => $presencia.'|string|max:160', 'carrera_area' => $presencia.'|string|max:100',
            'tipo_cargo' => $presencia.'|in:ASIGNATURA,SALA_COMPUTO,LABORATORIO', 'activo' => 'sometimes|boolean',
        ];
    }

    private function documento(): array
    {
        $crear = $this->routeIs('fase2.documento.crear');
        return [
            'cod_documento' => $crear ? ['required', 'string', 'max:30', 'regex:/\A[A-Za-z0-9_-]+\z/', 'unique:documento_normativo,cod_documento'] : 'prohibited',
            'titulo' => ($crear ? 'required' : 'sometimes|required').'|string|max:200',
            'descripcion' => 'nullable|string',
            'archivo' => ($crear ? 'required' : 'nullable').'|file|mimes:pdf|max:30720',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'required_with' => 'El campo :attribute es obligatorio.',
            'observacion.required_if' => 'Indique el motivo del rechazo.',
            'string' => 'El campo :attribute debe ser texto.',
            'max' => 'El campo :attribute supera el límite de :max.',
            'min' => 'El campo :attribute debe cumplir el mínimo de :min.',
            'regex' => 'El formato de :attribute no es válido.',
            'unique' => 'Ya existe un registro con este valor de :attribute.',
            'exists' => 'El registro de :attribute no existe.',
            'in' => 'Seleccione un valor válido para :attribute.',
            'boolean' => 'El campo :attribute debe ser verdadero o falso.',
            'integer' => 'El campo :attribute debe ser un entero.',
            'numeric' => 'El campo :attribute debe ser numérico.',
            'between' => 'El campo :attribute debe estar entre :min y :max.',
            'decimal' => 'El campo :attribute admite hasta dos decimales.',
            'email' => 'Ingrese un correo electrónico válido.',
            'prohibited' => 'No se puede modificar el campo :attribute.',
            'date_format' => 'Ingrese una fecha válida para :attribute.',
            'after_or_equal' => 'La fecha de fin debe ser igual o posterior a la fecha de inicio.',
            'file' => 'Seleccione un archivo válido.',
            'uploaded' => 'No se pudo recibir el archivo.',
            'mimes' => 'Seleccione un archivo PDF válido.',
            'array' => 'El campo :attribute debe ser una lista.',
            'list' => 'El campo :attribute debe ser una lista ordenada.',
            'distinct' => 'La lista no admite elementos repetidos.',
        ];
    }
}
