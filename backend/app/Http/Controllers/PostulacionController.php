<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionAcademicaRequest;
use App\Policies\AccesoAcademico;
use App\Services\ArchivosPdf;
use App\Services\EscriturasAcademicas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PostulacionController extends ApiController
{
    public function index(Request $request)
    {
        $datos = $request->validate([
            'cod_convocatoria' => 'sometimes|string|max:30', 'sigla_cargo' => 'sometimes|string|max:25',
            'estado' => 'sometimes|in:PENDIENTE_PAGO,REGISTRADA,HABILITADO,INHABILITADO,GANADOR',
        ]);

        return $this->ok($this->ambito($request)->where($datos)->orderBy('id')->get());
    }

    public function show(Request $request, int $id)
    {
        $fila = $this->permitida($request, $id);
        $fila->convocatoria = DB::table('convocatoria')->where('cod_convocatoria', $fila->cod_convocatoria)->first();
        $fila->cargo = DB::table('cargo')->where('sigla', $fila->sigla_cargo)->first();
        $fila->postulante = DB::table('usuario')->where('ci', $fila->postulante_ci)->first(['ci', 'nombres', 'apellidos']);
        $fila->expedientes = DB::table('expediente')->where('postulacion_id', $id)->orderBy('id')
            ->get(['id', 'descripcion', 'nombre_archivo', 'tipo_mime', 'sha256', 'creado_en']);
        foreach ($fila->expedientes as $expediente) {
            $expediente->url_descarga = route('fase2.expediente.descargar', ['id' => $expediente->id], false);
        }
        $fila->requisitos = DB::table('evaluacion_requisito')->where('postulacion_id', $id)->orderBy('id')->get();
        $fila->checklist = \App\Services\NormativaAcademica::checklist($id);
        $fila->cumple_checklist = collect($fila->checklist)->every(fn ($r) => $r['cumple'] === true && trim((string) $r['observacion']) !== '');
        $fila->evaluacion_bloqueada = DB::table('postulacion')->where([
            'cod_convocatoria' => $fila->cod_convocatoria, 'sigla_cargo' => $fila->sigla_cargo, 'plaza_asignada' => true,
        ])->exists();
        $fila->meritos = DB::table('merito')->where('postulacion_id', $id)->orderBy('id')->get();
        $fila->examenes = DB::table('examen')->where('postulacion_id', $id)->orderBy('id')->get();
        $fila->desempate = DB::table('desempate')->where('postulacion_id', $id)->first();
        $fila->estado_pago = DB::table('pago_transaccion')->where('postulacion_id', $id)->latest('id')->value('estado')
            ?? ($fila->estado === 'PENDIENTE_PAGO' ? 'PENDIENTE' : null);

        return $this->ok($fila);
    }

    public function guardar(OperacionAcademicaRequest $request, EscriturasAcademicas $escrituras, ArchivosPdf $pdf, ?int $id = null)
    {
        AccesoAcademico::permiso($request, $request->user()->cod_rol === 'POSTULANTE');
        $ci = $request->user()->ci;
        $datos = $request->validated();
        [$bytes, $sha, $nombre] = $pdf->recibir($request->file('archivo'));
        $ruta = 'expedientes/'.bin2hex(random_bytes(24)).'.pdf';
        try {
            return $this->mutar($request, 'EXPEDIENTE_REGISTRADO', function () use ($escrituras, $pdf, $id, $datos, $ci, $bytes, $sha, $nombre, $ruta) {
                $postulacion = $id ?? $escrituras->crearPostulacion($datos['cod_convocatoria'], $datos['sigla_cargo'], $ci, $datos['modalidad']);
                $fila = DB::table('postulacion')->where('id', $postulacion)->lockForUpdate()->firstOrFail();
                if ($fila->postulante_ci !== $ci) {
                    throw new \Illuminate\Auth\Access\AuthorizationException;
                }
                abort_unless(in_array($fila->estado, ['PENDIENTE_PAGO', 'REGISTRADA'], true), 409, 'La postulación ya no admite expedientes.');
                $pdf->publicar('local', $ruta, $bytes);
                $expediente = DB::table('expediente')->insertGetId([
                    'postulacion_id' => $postulacion, 'descripcion' => $datos['descripcion_expediente'],
                    'nombre_archivo' => $nombre, 'ruta_archivo' => $ruta,
                    'tipo_mime' => 'application/pdf', 'sha256' => $sha,
                ]);

                return $this->ok(['postulacion' => $fila, 'expediente' => [
                    'id' => $expediente, 'nombre_archivo' => $nombre, 'sha256' => $sha,
                    'url_descarga' => route('fase2.expediente.descargar', ['id' => $expediente], false),
                ]], status: 201);
            }, 1);
        } catch (\Throwable $error) {
            try {
                if (!DB::table('expediente')->where('ruta_archivo', $ruta)->exists()) {
                    Storage::disk('local')->delete($ruta);
                }
            } catch (\Throwable) {
                \Illuminate\Support\Facades\Log::warning('No se confirmó la limpieza de un expediente revertido.');
            }
            throw $error;
        }
    }

    public function descargar(Request $request, ArchivosPdf $pdf, int $id)
    {
        $expediente = DB::table('expediente')->where('id', $id)->firstOrFail();
        $this->permitida($request, $expediente->postulacion_id);

        return $pdf->descargar('local', 'expedientes', $expediente->ruta_archivo, $expediente->nombre_archivo, $expediente->sha256);
    }

    private function ambito(Request $request)
    {
        $usuario = $request->user();
        $menu = $usuario->cod_rol === 'EVALUADOR' ? 'MENU_EVALUACION' : 'MENU_POSTULACIONES';
        AccesoAcademico::permiso($request, AccesoAcademico::menu($usuario, $menu));

        return AccesoAcademico::postulaciones($usuario);
    }

    private function permitida(Request $request, int $id): object
    {
        $fila = $this->ambito($request)->where('id', $id)->first();
        if (!$fila) {
            abort_unless(DB::table('postulacion')->where('id', $id)->exists(), 404);
            AccesoAcademico::permiso($request, false);
        }

        return $fila;
    }
}
