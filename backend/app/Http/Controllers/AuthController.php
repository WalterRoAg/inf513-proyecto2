<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\LogoutRequest;
use App\Http\Requests\PreferenciasRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\Usuario;
use App\Support\Auditoria;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController
{
    public function login(LoginRequest $request): JsonResponse
    {
        $campos = $request->validated();
        $usuario = Usuario::query()->where('correo', $campos['correo'])->first();
        if (!$usuario || !Hash::check($campos['password'], $usuario->password)) {
            Auditoria::registrar($request, 'LOGIN_FAIL', $usuario?->ci, $campos['correo']);

            return response()->json(['ok' => false, 'mensaje' => 'Credenciales incorrectas.'], 401);
        }

        return DB::transaction(function () use ($usuario, $request): JsonResponse {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($usuario->ci);
            if (!$usuario->activo) {
                Auditoria::registrar($request, 'LOGIN_FAIL', $usuario->ci, $usuario->correo);

                return response()->json(['ok' => false, 'mensaje' => 'La cuenta está inactiva.'], 403);
            }

            $sesion = $this->sesion($usuario);
            Auditoria::registrar($request, 'LOGIN_OK', $usuario->ci, $usuario->correo);

            return $this->ok('Sesión iniciada.', $sesion);
        });
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $campos = $request->validated();
        $campos['password'] = Hash::make($campos['password']);
        $campos['cod_rol'] = 'POSTULANTE';

        try {
            return DB::transaction(function () use ($campos): JsonResponse {
                $usuario = new Usuario;
                $usuario->forceFill($campos)->save();

                return $this->ok('Registro completado.', $this->sesion($usuario->refresh()), 201);
            });
        } catch (UniqueConstraintViolationException $error) {
            $restricciones = ['usuario_pkey' => 'ci', 'usuario_correo_key' => 'correo', 'usuario_registro_key' => 'registro'];
            foreach ($restricciones as $restriccion => $campo) {
                if (str_contains($error->errorInfo[2] ?? '', '"'.$restriccion.'"')) {
                    throw ValidationException::withMessages([$campo => [RegisterRequest::DUPLICADOS[$campo]]]);
                }
            }

            throw $error;
        }
    }

    public function logout(LogoutRequest $request): JsonResponse
    {
        DB::transaction(function () use ($request): void {
            $usuario = $request->user();
            $usuario->currentAccessToken()->delete();
            Auditoria::registrar($request, 'LOGOUT', $usuario->ci);
        });

        return $this->ok('Sesión cerrada.');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->ok('Perfil consultado.', $request->user());
    }

    public function preferencias(PreferenciasRequest $request): JsonResponse
    {
        $usuario = $request->user();
        $usuario->forceFill($request->validated())->save();

        return $this->ok('Preferencias guardadas.', $usuario->only(['tema_preferido', 'modo_oscuro']));
    }

    public function menu(Request $request): JsonResponse
    {
        return $this->ok('Menú consultado.', $this->itemsMenu($request->user()));
    }

    private function sesion(Usuario $usuario): array
    {
        return [
            'token' => $usuario->createToken('api')->plainTextToken,
            'usuario' => $usuario,
            'menu' => $this->itemsMenu($usuario),
        ];
    }

    private function itemsMenu(Usuario $usuario): array
    {
        return DB::table('menu_item')
            ->join('rol_menu', 'menu_item.cod_menu', '=', 'rol_menu.cod_menu')
            ->where('rol_menu.cod_rol', $usuario->cod_rol)
            ->where('rol_menu.puede_leer', true)
            ->where('menu_item.activo', true)
            ->orderBy('menu_item.orden')->orderBy('menu_item.cod_menu')
            ->get(['menu_item.*', 'rol_menu.puede_leer', 'rol_menu.puede_escribir'])->all();
    }

    private function ok(string $mensaje, mixed $data = null, int $status = 200): JsonResponse
    {
        return response()->json(['ok' => true, 'mensaje' => $mensaje, 'data' => $data], $status);
    }
}
