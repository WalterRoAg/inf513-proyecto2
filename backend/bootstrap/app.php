<?php

use App\Http\Middleware\CheckRoleMenu;
use App\Http\Middleware\CuentaActiva;
use App\Http\Middleware\RegistrarAuditoria;
use App\Support\Auditoria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias(['role.menu' => CheckRoleMenu::class, 'auditoria' => RegistrarAuditoria::class, 'cuenta.activa' => CuentaActiva::class]);
        $middleware->prependToPriorityList(CheckRoleMenu::class, CuentaActiva::class);
        $middleware->appendToPriorityList(CheckRoleMenu::class, RegistrarAuditoria::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (Throwable $error, Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            if ($error instanceof ValidationException) {
                return response()->json([
                    'ok' => false, 'mensaje' => 'Errores de validación', 'errors' => $error->errors(),
                ], 422);
            }

            if ($request->routeIs('fase2.*', 'fase3.*') && $error instanceof QueryException) {
                $estado = (string) $error->getCode();
                if ($estado === '23505') {
                    $campos = [
                        'usuario_pkey' => 'ci', 'usuario_correo_key' => 'correo', 'usuario_registro_key' => 'registro',
                        'convocatoria_pkey' => 'cod_convocatoria', 'cargo_pkey' => 'sigla',
                        'documento_normativo_pkey' => 'cod_documento',
                        'plan_pago_pkey' => 'cod_plan',
                        'postulacion_cod_convocatoria_postulante_ci_sigla_cargo_key' => 'sigla_cargo',
                        'asignacion_evaluador_postulacion_id_evaluador_ci_tipo_key' => 'tipo',
                    ];
                    foreach ($campos as $restriccion => $campo) {
                        if (str_contains($error->errorInfo[2] ?? '', '"'.$restriccion.'"')) {
                            return response()->json([
                                'ok' => false, 'mensaje' => 'Errores de validación',
                                'errors' => [$campo => ['Ya existe un registro con este valor.']],
                            ], 422);
                        }
                    }
                }
                if ($estado === 'P0001' && $request->routeIs('fase2.oferta.guardar', 'fase2.area.guardar', 'fase2.postulacion.crear')) {
                    return response()->json(['ok' => false, 'mensaje' => 'La operación supera el límite permitido.'], 409);
                }
                if ($estado === '23514' && $request->routeIs('fase2.evaluacion.merito', 'fase2.evaluacion.examen')
                    && str_contains($error->errorInfo[2] ?? '', '"postulacion_puntaje_examen_check"')) {
                    return response()->json(['ok' => false, 'mensaje' => 'Las notas registradas superarían el puntaje permitido.'], 409);
                }
                if (in_array($estado, ['55P03', '40001', '40P01'], true)) {
                    return response()->json(['ok' => false, 'mensaje' => 'Hubo un conflicto concurrente. Intente nuevamente.'], 409);
                }
            }

            $status = match (true) {
                $error instanceof AuthenticationException => 401,
                $error instanceof HttpExceptionInterface => $error->getStatusCode(),
                default => 500,
            };
            $message = match ($status) {
                400 => 'La solicitud es incorrecta.',
                401 => 'Debe iniciar sesión.',
                402 => $error->getMessage() ?: 'El proveedor rechazó el pago.',
                403 => 'No tiene permisos para acceder a este recurso.',
                404 => 'El recurso solicitado no existe.',
                405 => 'El método no está permitido.',
                409 => $error->getMessage() ?: 'La operación entra en conflicto con el estado actual.',
                413 => 'El tamaño de la solicitud supera el límite permitido.',
                429 => 'Demasiadas solicitudes. Intente de nuevo más tarde.',
                default => 'No se pudo completar la solicitud.',
            };
            if ($status === 403 && $error->getPrevious() instanceof AuthorizationException && $request->user()) {
                Auditoria::registrar($request, 'ACCESO_DENEGADO', $request->user()->ci);
            }

            return response()->json(['ok' => false, 'mensaje' => $message], $status);
        });
    })->create();
