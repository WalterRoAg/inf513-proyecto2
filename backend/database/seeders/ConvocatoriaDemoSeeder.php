<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ConvocatoriaDemoSeeder extends Seeder
{
    public function run(): void
    {
        $materias = [
            'INF110' => 'Introducción a la Informática', 'INF120' => 'Programación I',
            'INF210' => 'Programación II', 'INF220' => 'Estructura de Datos I',
            'INF310' => 'Estructura de Datos II', 'INF312' => 'Bases de Datos I',
            'INF322' => 'Bases de Datos II', 'INF323' => 'Sistemas Operativos I',
            'INF413' => 'Sistemas de Información I', 'INF433' => 'Redes de Computadoras II',
            'INF513' => 'Tecnología Web', 'MAT101' => 'Cálculo I', 'MAT102' => 'Cálculo II',
            'MAT103' => 'Álgebra Lineal', 'MAT202' => 'Ecuaciones Diferenciales',
            'MAT302' => 'Probabilidad y Estadística', 'FIS100' => 'Física I',
            'LAB-COMP' => 'Sala de Cómputo', 'LAB-REDES' => 'Laboratorio de Redes',
            'LAB-SOFT' => 'Laboratorio de Software', 'LAB-ELEC' => 'Laboratorio de Electrónica',
            'LAB-SERV' => 'Laboratorio de Servicio',
        ];
        foreach ($materias as $sigla => $nombre) {
            $tipo = match (true) {
                $sigla === 'LAB-SERV' => 'LABORATORIO',
                str_starts_with($sigla, 'LAB-') => 'SALA_COMPUTO',
                default => 'ASIGNATURA',
            };
            DB::table('cargo')->updateOrInsert(['sigla' => $sigla], [
                'nombre' => $nombre, 'tipo_cargo' => $tipo,
                'carrera_area' => $tipo === 'ASIGNATURA' ? 'FICCT' : 'Laboratorios FICCT',
            ]);
        }

        $docencia = ['escrito' => 60, 'practico' => 40];
        foreach ([
            ['DOC', 'Docencia de asignatura', 'DOCENCIA_ASIGNATURA', 20, [
                'INF513' => [5, $docencia], 'INF312' => [5, $docencia],
                'INF220' => [5, $docencia], 'MAT302' => [5, $docencia],
            ]],
            ['SALA', 'Docencia de sala de cómputo', 'DOCENCIA_SALA_COMPUTO', 32, [
                'LAB-COMP' => [20, ['soporte_tecnico' => 50, 'redes' => 25, 'software' => 25]],
                'LAB-REDES' => [3, []], 'LAB-SOFT' => [6, []], 'LAB-ELEC' => [3, []],
            ]],
            ['LAB', 'Laboratorio de servicio', 'LABORATORIO_SERVICIO', 2, [
                'LAB-SERV' => [2, ['practico' => 60, 'teorico' => 40]],
            ]],
        ] as [$sufijo, $titulo, $tipo, $plazas, $ofertas]) {
          foreach (['01' => '15:30', '02' => '18:00'] as $numero => $cierre) {
            DB::transaction(function () use ($numero, $cierre, $sufijo, $titulo, $tipo, $plazas, $ofertas): void {
                $codigo = 'CONV-'.$numero.'-2026-'.$sufijo;
                DB::table('convocatoria')->insertOrIgnore([
                    'cod_convocatoria' => $codigo, 'titulo' => ($numero === '01' ? $titulo : $titulo.' · 02/2026 (demo)'), 'tipo_auxiliatura' => $tipo,
                    'plazas_totales' => $plazas, 'costo_inscripcion' => '50.00', 'estado' => 'ABIERTA',
                    'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31', 'hora_cierre' => $cierre,
                    'ppa_minimo' => 60, 'semestre_minimo' => 3,
                    'baremo_meritos' => json_encode(['PPA' => 40, 'MATERIA' => 30, 'ANTECEDENTES' => 20, 'FORMACION' => 10]),
                ]);
                DB::table('convocatoria')->where('cod_convocatoria', $codigo)->where('hora_cierre', '23:59:59.999999')
                    ->update(['hora_cierre' => $cierre]);
                DB::table('convocatoria')->where('cod_convocatoria', $codigo)->lockForUpdate()->first();
                foreach ($ofertas as $sigla => [$cupo, $areas]) {
                    $clave = ['cod_convocatoria' => $codigo, 'sigla_cargo' => $sigla];
                    if (!DB::table('oferta')->where($clave)->exists()) {
                        DB::table('oferta')->insert($clave + ['plazas' => $cupo]);
                    }
                    DB::table('oferta')->where($clave)->lockForUpdate()->first();
                    foreach ($areas as $area => $peso) {
                        DB::table('area_examen')->insertOrIgnore($clave + compact('area', 'peso'));
                    }
                }
            });
          }
        }
    }
}
