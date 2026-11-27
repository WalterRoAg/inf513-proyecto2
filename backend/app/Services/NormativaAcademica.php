<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class NormativaAcademica
{
    public const TIPOS_CARGO = [
        'DOCENCIA_ASIGNATURA' => 'ASIGNATURA',
        'DOCENCIA_SALA_COMPUTO' => 'SALA_COMPUTO',
        'LABORATORIO_SERVICIO' => 'LABORATORIO',
    ];

    public const REQUISITOS = [
        'PPA' => 'PPA o promedio mínimo aplicable',
        'ANTIGUEDAD' => 'Antigüedad académica o semestre requerido',
        'MATERIAS' => 'Materias aprobadas y requisitos del cargo',
        'ANTECEDENTES' => 'Antecedentes de auxiliatura',
        'DOCUMENTACION' => 'Documentación completa',
    ];

    public const RUBROS = [
        'PPA' => 'Promedio académico',
        'MATERIA' => 'Rendimiento en la materia o área',
        'ANTECEDENTES' => 'Antecedentes de auxiliatura',
        'FORMACION' => 'Formación acreditada',
    ];

    public static function checklist(int $id): array
    {
        $convocatoria = DB::table('convocatoria')->join('postulacion', 'postulacion.cod_convocatoria', '=', 'convocatoria.cod_convocatoria')
            ->where('postulacion.id', $id)->first(['ppa_minimo', 'semestre_minimo']);
        $minimos = ['PPA' => $convocatoria->ppa_minimo, 'ANTIGUEDAD' => $convocatoria->semestre_minimo];
        $ultimos = DB::table('evaluacion_requisito')->where('postulacion_id', $id)
            ->selectRaw('DISTINCT ON (requisito) requisito, cumple, observacion, valor_verificado')
            ->orderBy('requisito')->orderByDesc('fecha')->orderByDesc('id')->get()->keyBy('requisito');

        return collect(self::REQUISITOS)->map(fn ($nombre, $codigo) => [
            'codigo' => $codigo, 'nombre' => $nombre,
            'cumple' => array_key_exists($codigo, $minimos) && ($ultimos[$codigo]->cumple ?? null) === true
                ? ($minimos[$codigo] !== null && isset($ultimos[$codigo]->valor_verificado)
                    && $ultimos[$codigo]->valor_verificado >= $minimos[$codigo])
                : ($ultimos[$codigo]->cumple ?? null),
            'observacion' => $ultimos[$codigo]->observacion ?? null,
            'valor_verificado' => $ultimos[$codigo]->valor_verificado ?? null,
            'minimo' => $minimos[$codigo] ?? null,
        ])->values()->all();
    }

    public static function vigentes(Builder $query): Builder
    {
        $ahora = now('America/La_Paz')->format('Y-m-d H:i:s.u');

        return $query->where('estado', 'ABIERTA')->whereDate('fecha_inicio', '<=', substr($ahora, 0, 10))
            ->whereRaw('(fecha_fin + hora_cierre) > ?::timestamp', [$ahora]);
    }
}
