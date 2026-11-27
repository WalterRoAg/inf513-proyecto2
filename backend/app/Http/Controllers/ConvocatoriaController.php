<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionAcademicaRequest;
use App\Policies\AccesoAcademico;
use App\Services\EscriturasAcademicas;
use App\Services\NormativaAcademica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConvocatoriaController extends ApiController
{
    public function index(Request $request)
    {
        $datos = $request->validate([
            'estado' => 'sometimes|in:BORRADOR,ABIERTA,CERRADA,CANCELADA,FINALIZADA',
            'tipo_auxiliatura' => 'sometimes|in:DOCENCIA_ASIGNATURA,DOCENCIA_SALA_COMPUTO,LABORATORIO_SERVICIO',
            'gestion' => 'sometimes|string|max:15',
        ]);
        $consulta = $this->consulta($request)->where($datos)
            ->select('convocatoria.*')
            ->selectSub(DB::table('oferta')->selectRaw('count(*)')->whereColumn('oferta.cod_convocatoria', 'convocatoria.cod_convocatoria'), 'ofertas_count');
        if ($request->boolean('vigente')) {
            NormativaAcademica::vigentes($consulta);
        }
        if ($request->user()) {
            $consulta->selectSub(DB::table('postulacion')->selectRaw('count(*)')->whereColumn('postulacion.cod_convocatoria', 'convocatoria.cod_convocatoria'), 'postulaciones_count');
        }

        return $this->ok($consulta->orderBy('cod_convocatoria')->get());
    }

    public function show(Request $request, string $codigo)
    {
        $convocatoria = $this->consulta($request)->where('cod_convocatoria', $codigo)->firstOrFail();
        $convocatoria->inscripcion_abierta = NormativaAcademica::vigentes(DB::table('convocatoria')->where('cod_convocatoria', $codigo))->exists();
        $convocatoria->tipo_cargo_esperado = NormativaAcademica::TIPOS_CARGO[$convocatoria->tipo_auxiliatura];
        $convocatoria->ofertas = DB::table('oferta')->where('cod_convocatoria', $codigo)->orderBy('sigla_cargo')->get();
        $areas = DB::table('area_examen')->where('cod_convocatoria', $codigo)->orderBy('area')->get()->groupBy('sigla_cargo');
        $cargos = DB::table('cargo')->whereIn('sigla', $convocatoria->ofertas->pluck('sigla_cargo'))->get()->keyBy('sigla');
        foreach ($convocatoria->ofertas as $oferta) {
            $oferta->cargo = $cargos[$oferta->sigla_cargo];
            $oferta->areas_examen = $areas->get($oferta->sigla_cargo, []);
        }

        return $this->ok($convocatoria);
    }

    public function guardar(OperacionAcademicaRequest $request, EscriturasAcademicas $escrituras, ?string $codigo = null)
    {
        $datos = $request->validated();
        if (isset($datos['baremo_meritos'])) {
            if (array_sum(array_map(fn ($peso) => (int) round($peso * 100), $datos['baremo_meritos'])) !== 10000) {
                throw \Illuminate\Validation\ValidationException::withMessages(['baremo_meritos' => 'Los pesos del baremo deben sumar 100 %.']);
            }
            $datos['baremo_meritos'] = json_encode($datos['baremo_meritos'], JSON_THROW_ON_ERROR);
        }

        return $this->mutar($request, 'CONVOCATORIA_GUARDADA', function () use ($escrituras, $codigo, $datos) {
            if ($codigo === null) {
                DB::table('convocatoria')->insert($datos);
            } else {
                $actual = DB::table('convocatoria')->where('cod_convocatoria', $codigo)->lockForUpdate()->firstOrFail();
                abort_if($datos['tipo_auxiliatura'] !== $actual->tipo_auxiliatura &&
                    DB::table('oferta')->where('cod_convocatoria', $codigo)->exists(),
                    409, 'Retire las ofertas antes de cambiar el tipo de auxiliatura.');
                if (collect(['ppa_minimo', 'semestre_minimo'])->contains(fn ($campo) =>
                    isset($datos[$campo]) && ($actual->{$campo} === null || $datos[$campo] != $actual->{$campo}))) {
                    DB::table('oferta')->where('cod_convocatoria', $codigo)->orderBy('sigla_cargo')->lockForUpdate()->get();
                    abort_if(DB::table('postulacion')->where('cod_convocatoria', $codigo)->where('decision_evaluacion', 'APROBADO')->exists(),
                        409, 'No se pueden cambiar los mínimos después de aprobar postulaciones.');
                }
                if (isset($datos['baremo_meritos']) && json_decode($datos['baremo_meritos'], true) != json_decode($actual->baremo_meritos, true)) {
                    DB::table('oferta')->where('cod_convocatoria', $codigo)->orderBy('sigla_cargo')->lockForUpdate()->get();
                    abort_if(DB::table('merito')->join('postulacion', 'postulacion.id', '=', 'merito.postulacion_id')
                        ->where('postulacion.cod_convocatoria', $codigo)->exists(), 409, 'El baremo ya tiene méritos registrados.');
                }
                $escrituras->actualizarLimites($codigo, $datos['plazas_totales'], $datos['max_postulaciones'] ?? $actual->max_postulaciones);
                DB::table('convocatoria')->where('cod_convocatoria', $codigo)->update($datos);
            }

            return $this->ok(DB::table('convocatoria')->where('cod_convocatoria', $codigo ?? $datos['cod_convocatoria'])->first(), status: $codigo === null ? 201 : 200);
        });
    }

    public function oferta(OperacionAcademicaRequest $request, EscriturasAcademicas $escrituras, string $codigo)
    {
        $datos = $request->validated();

        return $this->mutar($request, 'OFERTA_GUARDADA', function () use ($escrituras, $codigo, $datos) {
            $escrituras->guardarOferta($codigo, $datos['sigla_cargo'], $datos['plazas']);

            return $this->ok(['cod_convocatoria' => $codigo] + $datos);
        });
    }

    public function eliminarOferta(Request $request, string $codigo, string $sigla)
    {
        return $this->mutar($request, 'OFERTA_ELIMINADA', function () use ($codigo, $sigla) {
            $clave = ['cod_convocatoria' => $codigo, 'sigla_cargo' => $sigla];
            DB::table('convocatoria')->where('cod_convocatoria', $codigo)->lockForUpdate()->firstOrFail();
            DB::table('oferta')->where($clave)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('postulacion')->where($clave)->exists(), 409, 'La oferta tiene postulaciones registradas.');
            DB::table('oferta')->where($clave)->delete();

            return $this->ok();
        });
    }

    public function area(OperacionAcademicaRequest $request, EscriturasAcademicas $escrituras, string $codigo, string $sigla)
    {
        $datos = $request->validated();

        return $this->mutar($request, 'AREA_GUARDADA', function () use ($escrituras, $codigo, $sigla, $datos) {
            $escrituras->guardarArea($codigo, $sigla, $datos['area'], (string) $datos['peso']);

            return $this->ok(['cod_convocatoria' => $codigo, 'sigla_cargo' => $sigla] + $datos);
        });
    }

    public function eliminarArea(Request $request, string $codigo, string $sigla, string $area)
    {
        return $this->mutar($request, 'AREA_ELIMINADA', function () use ($codigo, $sigla, $area) {
            $clave = ['cod_convocatoria' => $codigo, 'sigla_cargo' => $sigla];
            DB::table('oferta')->where($clave)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('examen')->whereIn('postulacion_id', DB::table('postulacion')->where($clave)->select('id'))->exists(), 409, 'La oferta ya tiene exámenes registrados.');
            abort_if(!DB::table('area_examen')->where($clave + ['area' => $area])->delete(), 404);

            return $this->ok();
        });
    }

    private function consulta(Request $request)
    {
        $consulta = DB::table('convocatoria');
        if ($request->user()) {
            AccesoAcademico::permiso($request, AccesoAcademico::menu($request->user(), 'MENU_CONVOCATORIAS'));

            return $consulta;
        }

        return NormativaAcademica::vigentes($consulta);
    }
}
