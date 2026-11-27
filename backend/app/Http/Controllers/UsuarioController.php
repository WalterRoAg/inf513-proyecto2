<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionAcademicaRequest;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UsuarioController extends ApiController
{
    public function index(Request $request)
    {
        $datos = $request->validate(['rol' => 'sometimes|string', 'activo' => 'sometimes|in:0,1,true,false', 'q' => 'sometimes|string|max:160']);
        $consulta = Usuario::query()->with('rol')->orderBy('ci');
        if (isset($datos['rol'])) {
            $consulta->where('cod_rol', $datos['rol']);
        }
        if (isset($datos['activo'])) {
            $consulta->where('activo', filter_var($datos['activo'], FILTER_VALIDATE_BOOLEAN));
        }
        if (isset($datos['q'])) {
            $consulta->where(function ($busqueda) use ($datos) {
                foreach (['ci', 'registro', 'nombres', 'apellidos', 'correo'] as $columna) {
                    $busqueda->orWhere($columna, 'ilike', '%'.$datos['q'].'%');
                }
            });
        }

        return $this->ok($consulta->get());
    }

    public function show(string $ci)
    {
        return $this->ok(Usuario::with('rol')->findOrFail($ci));
    }

    public function roles()
    {
        return $this->ok(DB::table('rol')->orderBy('cod_rol')->get());
    }

    public function guardar(OperacionAcademicaRequest $request, ?string $ci = null)
    {
        $datos = $request->validated();
        if (isset($datos['password'])) {
            $datos['password'] = Hash::make($datos['password']);
        }

        return $this->mutar($request, 'USUARIO_GUARDADO', function () use ($request, $ci, $datos) {
            $usuario = $ci === null ? new Usuario : Usuario::query()->lockForUpdate()->findOrFail($ci);
            $this->verificarEstado($request, $ci, $datos);
            $usuario->forceFill($datos)->save();

            return $this->ok($usuario->refresh()->load('rol'), status: $ci === null ? 201 : 200);
        });
    }

    public function estado(OperacionAcademicaRequest $request, string $ci)
    {
        $datos = $request->validated();

        return $this->mutar($request, 'USUARIO_ESTADO', function () use ($request, $ci, $datos) {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($ci);
            $this->verificarEstado($request, $ci, $datos);
            $usuario->forceFill($datos)->save();

            return $this->ok($usuario->refresh());
        });
    }

    private function verificarEstado(Request $request, ?string $ci, array $datos): void
    {
        abort_if($ci === $request->user()->ci && array_key_exists('activo', $datos) && !$datos['activo'], 409, 'No puede desactivar su propia cuenta.');
    }
}
