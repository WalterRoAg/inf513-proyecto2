<?php

namespace App\Http\Controllers;

use App\Http\Requests\PagoRequest;
use App\Policies\AccesoAcademico;
use App\Services\Cobros;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PagoController extends ApiController
{
    private const METODO = ['id', 'tipo', 'marca', 'ultimos_digitos', 'predeterminado', 'creado_en'];

    public function metodos(Request $request)
    {
        return $this->ok(DB::table('metodo_pago')->where('usuario_ci', $request->user()->ci)
            ->orderByDesc('predeterminado')->orderBy('id')->get(self::METODO));
    }

    public function crearMetodo(PagoRequest $request)
    {
        $datos = $request->safe()->except(['clave_intento', 'numero_tarjeta', 'pan', 'cvv', 'cvc']);
        $ci = $request->user()->ci;
        if ($datos['tipo'] === 'TARJETA_STRIPE' && empty($datos['stripe_payment_method_id'])
            && (!in_array(config('stripe.mode'), ['test', 'stripe'], true) || !config('stripe.secret'))) {
            $datos['stripe_payment_method_id'] = 'pm_sim_'.Str::random(16);
        }

        return $this->mutar($request, 'METODO_PAGO_CREADO', function () use ($datos, $ci) {
            $this->bloquearUsuario($ci);
            if (!empty($datos['predeterminado'])) {
                DB::table('metodo_pago')->where('usuario_ci', $ci)->where('predeterminado', true)->update(['predeterminado' => false]);
            }
            $id = DB::table('metodo_pago')->insertGetId($datos + ['usuario_ci' => $ci]);

            return $this->ok(DB::table('metodo_pago')->where('id', $id)->first(self::METODO), status: 201);
        });
    }

    public function predeterminado(PagoRequest $request, int $id)
    {
        $ci = $request->user()->ci;

        return $this->mutar($request, 'METODO_PAGO_PREDETERMINADO', function () use ($request, $ci, $id) {
            $this->bloquearUsuario($ci);
            $metodo = DB::table('metodo_pago')->where('id', $id);
            AccesoAcademico::permiso($request, $metodo->firstOrFail()->usuario_ci === $ci);
            DB::table('metodo_pago')->where('usuario_ci', $ci)->where('predeterminado', true)->update(['predeterminado' => false]);
            $metodo->update(['predeterminado' => true]);

            return $this->ok($metodo->first(self::METODO));
        });
    }

    public function eliminarMetodo(Request $request, int $id)
    {
        $ci = $request->user()->ci;

        return $this->mutar($request, 'METODO_PAGO_ELIMINADO', function () use ($request, $id, $ci) {
            $this->bloquearUsuario($ci);
            $metodo = DB::table('metodo_pago')->where('id', $id);
            AccesoAcademico::permiso($request, $metodo->firstOrFail()->usuario_ci === $ci);
            $metodo->delete();

            return $this->ok();
        });
    }

    public function planes(Request $request)
    {
        $incluirInactivos = $request->boolean('incluir_inactivos');
        if ($incluirInactivos) {
            AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()));
        }

        return $this->ok(DB::table('plan_pago')
            ->when(!$incluirInactivos, fn ($query) => $query->where('activo', true))
            ->orderBy('cod_plan')->get());
    }

    public function guardarPlan(PagoRequest $request, ?string $codigo = null)
    {
        AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()));
        $datos = $request->safe()->except(['clave_intento']);

        return $this->mutar($request, 'PLAN_PAGO_GUARDADO', function () use ($codigo, $datos) {
            $plan = DB::table('plan_pago')->where('cod_plan', $codigo ?? $datos['cod_plan']);
            if ($codigo === null) {
                DB::table('plan_pago')->insert($datos);
            } else {
                (clone $plan)->lockForUpdate()->firstOrFail();
                if ($datos !== []) {
                    $plan->update($datos);
                }
            }

            return $this->ok($plan->firstOrFail(), status: $codigo === null ? 201 : 200);
        });
    }

    public function procesar(PagoRequest $request, Cobros $cobros)
    {
        $datos = $cobros->procesar($request, $request->validated());

        return $this->ok($datos, isset($datos['checkout_url']) ? 'Continúe el pago en Stripe Checkout.' : 'Pago confirmado.');
    }

    public function pagarCuota(PagoRequest $request, Cobros $cobros, int $id)
    {
        $datos = $cobros->procesar($request, $request->validated(), $id);

        return $this->ok($datos, isset($datos['checkout_url']) ? 'Continúe el pago de la cuota en Stripe Checkout.' : 'Cuota pagada.');
    }

    public function configuracion(StripeService $stripe)
    {
        return $this->ok(['checkout' => $stripe->usaCheckout()]);
    }

    public function verificarCheckout(PagoRequest $request, Cobros $cobros, string $intento)
    {
        $datos = $request->validated();

        return $this->ok($cobros->verificarCheckout($request, $intento, $datos['session_id'] ?? null, $datos['cancelar'] ?? false), 'Pago verificado.');
    }

    public function webhookStripe(\App\Http\Requests\StripeWebhookRequest $request, Cobros $cobros)
    {
        $evento = $request->evento();
        if (!in_array($evento['type'] ?? null, ['checkout.session.completed', 'checkout.session.expired'], true)
            || ($evento['livemode'] ?? null) !== false) {
            return $this->ok(mensaje: 'Evento de Stripe recibido.');
        }
        $objeto = $evento['data']['object'] ?? [];
        $id = $objeto['metadata']['intento'] ?? null;
        $sesion = $objeto['id'] ?? null;
        if (!is_string($id) || !Str::isUuid($id) || !is_string($sesion)
            || !preg_match('/\Acs_test_[A-Za-z0-9_]{1,150}\z/', $sesion)) {
            return $this->ok(mensaje: 'Evento de Stripe recibido.');
        }
        try {
            $cobros->verificarCheckout($request, $id, $sesion, webhook: true);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            if (!in_array($error->getStatusCode(), [402, 404], true)) {
                throw $error;
            }
        } catch (\Illuminate\Database\RecordNotFoundException) {
            // La cuenta Test puede recibir eventos de otras aplicaciones.
        }

        return $this->ok(mensaje: 'Evento de Stripe recibido.');
    }

    public function transacciones(Request $request)
    {
        $filtros = $request->validate([
            'estado' => 'sometimes|in:PENDIENTE,PAGADO,FALLIDO,REEMBOLSADO', 'usuario_ci' => 'sometimes|string|max:20',
            'cod_convocatoria' => 'sometimes|string|max:30',
        ]);
        $consulta = DB::table('pago_transaccion');
        if (AccesoAcademico::autoridad($request->user())) {
            $codigo = $filtros['cod_convocatoria'] ?? null;
            unset($filtros['cod_convocatoria']);
            $consulta->where($filtros);
            if ($codigo !== null) {
                $consulta->whereIn('postulacion_id', DB::table('postulacion')->where('cod_convocatoria', $codigo)->select('id'));
            }
        } else {
            $consulta->where('usuario_ci', $request->user()->ci);
        }

        return $this->ok(app(\App\Services\HistorialPagos::class)->listar($consulta));
    }

    public function comprobante(Request $request, int $id)
    {
        $consulta = DB::table('pago_transaccion')->where('id', $id);
        $transaccion = (clone $consulta)->firstOrFail();
        AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()) || $transaccion->usuario_ci === $request->user()->ci);

        return $this->ok(app(\App\Services\HistorialPagos::class)->listar($consulta)->first());
    }

    private function bloquearUsuario(string $ci): void
    {
        DB::table('usuario')->where('ci', $ci)->lockForUpdate()->firstOrFail();
    }
}
