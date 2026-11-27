<?php

namespace App\Policies;

use App\Models\Usuario;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccesoAcademico
{
    public static function autoridad(Usuario $usuario): bool
    {
        return in_array($usuario->cod_rol, ['ADMIN', 'DECANO', 'VICEDECANO'], true);
    }

    public static function permiso(Request $request, bool $permitido): void
    {
        if (!$permitido) {
            throw new \Illuminate\Auth\Access\AuthorizationException;
        }
    }

    public static function menu(Usuario $usuario, string $codigo, string $operacion = 'puede_leer'): bool
    {
        return DB::table('rol_menu')->where('cod_rol', $usuario->cod_rol)
            ->where('cod_menu', $codigo)->where($operacion, true)->exists();
    }

    public static function postulaciones(Usuario $usuario): Builder
    {
        $consulta = DB::table('postulacion');
        if (self::autoridad($usuario)) {
            return $consulta;
        }

        return match ($usuario->cod_rol) {
            'POSTULANTE' => $consulta->where('postulacion.postulante_ci', $usuario->ci),
            'EVALUADOR' => $consulta->whereExists(fn (Builder $asignacion) => $asignacion
                ->selectRaw('1')->from('asignacion_evaluador')
                ->whereColumn('asignacion_evaluador.postulacion_id', 'postulacion.id')
                ->where('asignacion_evaluador.evaluador_ci', $usuario->ci)),
            default => $consulta->whereRaw('FALSE'),
        };
    }
}
