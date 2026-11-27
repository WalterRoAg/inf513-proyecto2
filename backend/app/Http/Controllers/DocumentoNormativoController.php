<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionAcademicaRequest;
use App\Policies\AccesoAcademico;
use App\Services\ArchivosPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DocumentoNormativoController extends ApiController
{
    public function index()
    {
        $filas = DB::table('documento_normativo as d')->join('usuario as u', 'u.ci', '=', 'd.actualizado_por_ci')
            ->where('d.activo', true)->orderBy('d.cod_documento')
            ->get(['d.cod_documento', 'd.titulo', 'd.descripcion', 'd.version', 'd.actualizado_en', 'd.sha256', 'u.nombres', 'u.apellidos']);
        foreach ($filas as $fila) {
            $fila->actualizado_por = $fila->nombres.' '.$fila->apellidos;
            $fila->url_descarga = route('fase2.documento.descargar', ['codigo' => $fila->cod_documento], false);
            unset($fila->nombres, $fila->apellidos);
        }

        return $this->ok($filas);
    }

    public function descargar(ArchivosPdf $pdf, string $codigo)
    {
        $fila = DB::table('documento_normativo')->where('cod_documento', $codigo)->where('activo', true)->firstOrFail();

        return $pdf->descargar('public', 'normativa', $fila->ruta_archivo, $fila->nombre_archivo, $fila->sha256);
    }

    public function guardar(OperacionAcademicaRequest $request, ArchivosPdf $pdf, ?string $codigo = null)
    {
        AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()));
        $datos = $request->safe()->except(['archivo', 'cod_documento']);
        $reemplazo = $request->hasFile('archivo') ? $pdf->recibir($request->file('archivo')) : null;
        $crear = $codigo === null;
        $codigo ??= $request->validated('cod_documento');
        $publicado = null;
        try {
            return $this->mutar($request, 'DOCUMENTO_VERSIONADO', function () use ($request, $pdf, $codigo, $datos, $crear, $reemplazo, &$publicado) {
                $this->bloquearCodigo($codigo);
                if ($crear) {
                    $version = 1;
                    $ruta = 'normativa/'.$codigo.'_v1.pdf';
                    DB::table('documento_normativo')->insert($datos + [
                        'cod_documento' => $codigo, 'nombre_archivo' => $reemplazo[2], 'ruta_archivo' => $ruta,
                        'sha256' => $reemplazo[1], 'actualizado_por_ci' => $request->user()->ci,
                    ]);
                } else {
                    $anterior = DB::table('documento_normativo')->where('cod_documento', $codigo)->lockForUpdate()->firstOrFail();
                    $version = $anterior->version + 1;
                    $ruta = 'normativa/'.$codigo.'_v'.$version.'.pdf';
                    $reemplazo ??= $this->copiaVigente($anterior);
                    DB::table('documento_normativo')->where('cod_documento', $codigo)->update($datos + [
                        'nombre_archivo' => $reemplazo[2], 'ruta_archivo' => $ruta, 'sha256' => $reemplazo[1],
                        'version' => $version, 'actualizado_por_ci' => $request->user()->ci, 'actualizado_en' => now(),
                    ]);
                }
                $pdf->publicar('public', $ruta, $reemplazo[0]);
                $publicado = [$ruta, $reemplazo[1]];
                $fila = DB::table('documento_normativo')->where('cod_documento', $codigo)->first();
                unset($fila->ruta_archivo);
                $fila->url_descarga = route('fase2.documento.descargar', ['codigo' => $codigo], false);

                return $this->ok($fila, status: $crear ? 201 : 200);
            }, 1);
        } catch (\Throwable $error) {
            if ($publicado !== null) {
                $this->compensar($codigo, ...$publicado);
            }
            throw $error;
        }
    }

    private function copiaVigente(object $anterior): array
    {
        $disco = Storage::disk('public');
        abort_unless($disco->exists($anterior->ruta_archivo), 409, 'El PDF vigente no está disponible.');
        abort_if($disco->size($anterior->ruta_archivo) > ArchivosPdf::MAX_NORMATIVO_BYTES, 409, 'El PDF vigente supera el tamaño permitido.');
        $bytes = $disco->get($anterior->ruta_archivo);
        abort_unless(is_string($bytes) && strlen($bytes) <= ArchivosPdf::MAX_NORMATIVO_BYTES
            && hash_equals((string) $anterior->sha256, hash('sha256', $bytes)), 409, 'El PDF vigente no superó la verificación de integridad.');

        return [$bytes, $anterior->sha256, $anterior->nombre_archivo];
    }

    private function bloquearCodigo(string $codigo): void
    {
        DB::selectOne('SELECT pg_advisory_xact_lock(213, hashtext(?))', [$codigo]);
    }

    private function compensar(string $codigo, string $ruta, string $sha): void
    {
        try {
            DB::transaction(function () use ($codigo, $ruta, $sha) {
                DB::statement("SET LOCAL lock_timeout = '3s'");
                $this->bloquearCodigo($codigo);
                $disco = Storage::disk('public');
                if (!DB::table('documento_normativo')->where('ruta_archivo', $ruta)->exists()
                    && $disco->exists($ruta) && hash_equals($sha, hash('sha256', $disco->get($ruta)))) {
                    $disco->delete($ruta);
                }
            });
        } catch (\Throwable) {
            Log::warning('No se confirmó la limpieza de un PDF normativo revertido.', ['codigo' => $codigo]);
        }
    }
}
