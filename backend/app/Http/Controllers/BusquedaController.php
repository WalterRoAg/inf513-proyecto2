<?php

namespace App\Http\Controllers;

use App\Policies\AccesoAcademico;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BusquedaController extends ApiController
{
    public function index(Request $request)
    {
        $q = $request->query('q');
        if (!is_string($q) || mb_strlen(trim($q)) < 2) {
            throw ValidationException::withMessages(['q' => 'Ingrese al menos dos caracteres para buscar.']);
        }
        $patron = '%'.addcslashes(trim($q), '\\%_').'%';
        $usuario = $request->user();

        $convocatorias = DB::table('convocatoria')->select('cod_convocatoria', 'titulo', 'estado');
        if (!AccesoAcademico::menu($usuario, 'MENU_CONVOCATORIAS')) {
            $hoy = now('America/La_Paz')->toDateString();
            $convocatorias->where('estado', 'ABIERTA')->where('fecha_inicio', '<=', $hoy)->where('fecha_fin', '>=', $hoy);
        }
        $postulaciones = AccesoAcademico::postulaciones($usuario)
            ->select('postulacion.id', 'cod_convocatoria', 'sigla_cargo', 'estado');
        $campos = ['cod_convocatoria', 'sigla_cargo'];
        if (AccesoAcademico::autoridad($usuario)) {
            $postulaciones->join('usuario', 'usuario.ci', '=', 'postulacion.postulante_ci');
            array_push($campos, 'postulante_ci', 'usuario.nombres', 'usuario.apellidos');
        }

        return $this->ok([
            'convocatorias' => $this->buscar($convocatorias, ['cod_convocatoria', 'titulo'], $patron, 'cod_convocatoria', '/convocatorias'),
            'cargos' => $this->buscar(DB::table('cargo')->select('sigla', 'nombre', 'carrera_area'), ['sigla', 'nombre', 'carrera_area'], $patron, 'sigla', '/convocatorias'),
            'documentos' => $this->buscar(DB::table('documento_normativo')->where('activo', true)->select('cod_documento', 'titulo'), ['cod_documento', 'titulo'], $patron, 'cod_documento', '/documentos'),
            'postulaciones' => $this->buscar($postulaciones, $campos, $patron, 'postulacion.id', '/postulaciones'),
        ], 'Resultados de búsqueda.');
    }

    private function buscar($consulta, array $campos, string $patron, string $orden, string $ruta)
    {
        return $consulta->where(function ($filtro) use ($campos, $patron) {
            foreach ($campos as $campo) {
                $filtro->orWhere($campo, 'ilike', $patron);
            }
        })->orderBy($orden)->limit(5)->get()->map(fn ($fila) => (array) $fila + ['ruta' => $ruta]);
    }
}
