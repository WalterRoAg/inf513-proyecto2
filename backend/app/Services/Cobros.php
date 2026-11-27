<?php

namespace App\Services;

use App\Policies\AccesoAcademico;
use App\Support\Auditoria;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Cobros
{
    public function __construct(private StripeService $stripe, private HistorialPagos $historial)
    {
    }

    public function procesar(Request $request, array $entrada, ?int $cuotaId = null): array
    {
        $intento = $this->reservar($request, $entrada, $cuotaId);

        return $this->ejecutar($request, $intento);
    }

    public function verificarCheckout(Request $request, string $id, ?string $sesion, bool $cancelar = false, bool $webhook = false): array
    {
        $intento = DB::table('intento_cobro')->where('id', $id)->firstOrFail();
        if (!$webhook) {
            AccesoAcademico::permiso($request, $intento->actor_ci === $request->user()->ci);
        }
        $datos = json_decode($intento->datos, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(isset($datos['retorno_checkout']), 409, 'Este intento no corresponde a Stripe Checkout.');
        abort_if($sesion && isset($datos['sesion_checkout']) && $sesion !== $datos['sesion_checkout'], 409,
            'La sesión de Stripe no corresponde al intento.');

        return $this->ejecutar($request, $intento, true, $sesion, $cancelar);
    }

    private function ejecutar(Request $request, object $intento, bool $verificar = false, ?string $sesion = null, bool $cancelar = false): array
    {
        if (in_array($intento->estado, ['CONFIRMADO', 'FALLIDO'], true)) {
            return $this->respuesta($intento);
        }
        $intento = $this->reclamar($intento->id);
        if (in_array($intento->estado, ['CONFIRMADO', 'FALLIDO'], true)) {
            return $this->respuesta($intento);
        }
        $datos = json_decode($intento->datos, true, flags: JSON_THROW_ON_ERROR);
        $resultado = match (true) {
            isset($datos['retorno_checkout']) => $this->checkout($intento, $datos, $verificar, $sesion, $cancelar),
            $intento->modo === 'simulated' => $this->stripe->simular($intento, $datos),
            default => $this->consultarProveedor($intento, $datos),
        };
        $generacion = $intento->generacion;
        try {
            $intento = $this->finalizar($request, $intento, $datos, $resultado);
        } catch (\Illuminate\Database\QueryException $error) {
            \Illuminate\Support\Facades\Log::warning('La finalización del cobro requiere conciliación.', [
                'intento' => $intento->id, 'estado_sql' => (string) $error->getCode(),
            ]);
            abort(409, 'El pago está pendiente de conciliación.');
        }

        if ($intento->estado === 'PENDIENTE' && $intento->generacion === $generacion && isset($resultado['checkout_url'])) {
            return ['estado' => 'CHECKOUT_PENDIENTE', 'intento' => $intento->id, 'checkout_url' => $resultado['checkout_url']];
        }

        return $this->respuesta($intento);
    }

    private function reservar(Request $request, array $entrada, ?int $cuotaId): object
    {
        $actor = $request->user();
        $tipo = $cuotaId === null ? 'INSCRIPCION' : 'CUOTA';
        $clave = $entrada['clave_intento'] ?? null;
        $obligacion = $cuotaId === null ? ['postulacion_id' => (int) $entrada['postulacion_id']] : ['cuota_id' => $cuotaId];
        $huella = hash('sha256', json_encode([
            $obligacion, $entrada['cod_plan'] ?? null, isset($entrada['metodo_pago_id']) ? (int) $entrada['metodo_pago_id'] : null,
        ], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($request, $actor, $tipo, $clave, $huella, $obligacion, $entrada, $cuotaId) {
                DB::statement("SET LOCAL lock_timeout = '3s'");
                DB::table('usuario')->where('ci', $actor->ci)->lockForUpdate()->firstOrFail();
                $pago = $cuota = $postulacion = $plan = null;
                if ($cuotaId === null) {
                    $inicial = DB::table('postulacion')->where('id', $obligacion['postulacion_id'])->firstOrFail();
                    AccesoAcademico::permiso($request, $inicial->postulante_ci === $actor->ci || AccesoAcademico::autoridad($actor));
                    $convocatoria = DB::table('convocatoria')->where('cod_convocatoria', $inicial->cod_convocatoria)->lockForUpdate()->firstOrFail();
                    $postulacion = DB::table('postulacion')->where('id', $inicial->id)->lockForUpdate()->firstOrFail();
                    $titular = $postulacion->postulante_ci;
                } else {
                    $inicial = DB::table('cuota_pago')->where('id', $cuotaId)->firstOrFail();
                    $pago = DB::table('pago_transaccion')->where('id', $inicial->transaccion_id)->lockForUpdate()->firstOrFail();
                    AccesoAcademico::permiso($request, $pago->usuario_ci === $actor->ci);
                    $cuota = DB::table('cuota_pago')->where('id', $cuotaId)->lockForUpdate()->firstOrFail();
                    $titular = $pago->usuario_ci;
                }

                $existente = $this->buscarIntento($actor->ci, $tipo, $obligacion, $clave, $huella);
                if ($existente) {
                    return $existente;
                }
                if ($cuota) {
                    abort_unless($pago->estado === 'PENDIENTE' && in_array($cuota->estado, ['PENDIENTE', 'VENCIDA'], true), 409, 'La cuota no está disponible para pagar.');
                    $this->historial->vencer(DB::table('pago_transaccion')->where('id', $pago->id));
                    $centavos = $this->centavos($cuota->monto);
                } else {
                    abort_unless($postulacion->estado === 'PENDIENTE_PAGO', 409, 'Esta postulación ya cuenta con un pago registrado.');
                    abort_if(DB::table('pago_transaccion')->where('postulacion_id', $postulacion->id)
                        ->whereIn('estado', ['PAGADO', 'PENDIENTE'])->exists(), 409, 'Existe un pago de inscripción previo que debe conciliarse.');
                    $plan = DB::table('plan_pago')->where('cod_plan', $entrada['cod_plan'])->lockForUpdate()->firstOrFail();
                    abort_unless($plan->activo, 409, 'El plan de pagos no está activo.');
                    $total = $this->centavos($convocatoria->costo_inscripcion);
                    $numero = (int) $plan->numero_cuotas;
                    $centavos = intdiv($total * 2 + $numero, $numero * 2);
                    $ultima = $total - $centavos * ($numero - 1);
                    abort_if($centavos < 1 || $ultima < 1, 409, 'El importe no permite generar cuotas positivas.');
                }
                $modo = $this->stripe->modo();
                $checkout = $this->stripe->usaCheckout();
                if (!$checkout && $cuotaId === null && !isset($entrada['metodo_pago_id'])) {
                    throw ValidationException::withMessages(['metodo_pago_id' => 'Seleccione un método de pago.']);
                }
                $metodo = $checkout && !isset($entrada['metodo_pago_id']) ? null : $this->metodo($request, $entrada['metodo_pago_id'] ?? null);
                if (!$checkout && $modo === 'stripe_test' && ($metodo->tipo !== 'TARJETA_STRIPE' || str_starts_with($metodo->stripe_payment_method_id ?? '', 'pm_sim_'))) {
                    throw ValidationException::withMessages(['metodo_pago_id' => 'Seleccione una tarjeta compatible con Stripe Test.']);
                }
                $cotizacion = $this->stripe->cotizar($centavos, $modo);
                if (!$pago) {
                    $transaccion = DB::table('pago_transaccion')->insertGetId([
                        'usuario_ci' => $titular, 'postulacion_id' => $postulacion->id, 'cod_plan' => $plan->cod_plan,
                        'metodo_pago_id' => $metodo?->id, 'monto_total' => $this->decimal($total), 'moneda' => 'BOB',
                        'estado' => 'PENDIENTE', 'fecha_pago' => now()->toIso8601String(),
                    ]);
                } else {
                    $transaccion = $pago->id;
                }
                $id = (string) Str::uuid();
                DB::table('intento_cobro')->insert($obligacion + $cotizacion + [
                    'id' => $id, 'tipo' => $tipo, 'estado' => 'RESERVADO', 'transaccion_id' => $transaccion,
                    'actor_ci' => $actor->ci, 'titular_ci' => $titular, 'metodo_id' => $metodo?->id,
                    'clave_cliente' => $clave, 'huella' => $huella, 'modo' => $modo, 'cuenta' => $this->stripe->cuenta($modo),
                    'monto_bob_centavos' => $centavos, 'datos' => json_encode([
                        'numero_cuotas' => $numero ?? null, 'ultima' => $ultima ?? null, 'plan_nombre' => $plan?->nombre,
                        'metodo_proveedor' => $metodo?->stripe_payment_method_id ?: 'pm_card_visa',
                        'ultimos_digitos' => $metodo?->ultimos_digitos, 'tipo_metodo' => $metodo?->tipo ?? 'TARJETA_STRIPE', 'marca' => $metodo?->marca,
                        'origen_tasa' => $cotizacion['moneda_proveedor'] === 'bob' ? 'moneda_contable' : 'configuracion_test',
                    ] + ($checkout ? ['retorno_checkout' => $this->stripe->urlRetorno(), 'postulacion_checkout' => $postulacion->id ?? $pago->postulacion_id] : []),
                        JSON_THROW_ON_ERROR),
                ]);

                return DB::table('intento_cobro')->where('id', $id)->firstOrFail();
            }, 3);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
            if (preg_match('/intento_(?:inscripcion_activo|cuota_activo|cobro_actor_ci_tipo_clave_cliente_key)/', $error->errorInfo[2] ?? '')) {
                abort(409, 'Existe un intento concurrente para este pago.');
            }
            throw $error;
        }
    }

    private function buscarIntento(string $actor, string $tipo, array $obligacion, ?string $clave, string $huella): ?object
    {
        $consulta = DB::table('intento_cobro')->where('tipo', $tipo);
        $propio = $clave !== null
            ? (clone $consulta)->where(['actor_ci' => $actor, 'clave_cliente' => $clave])->first()
            : (clone $consulta)->where($obligacion)->where(['actor_ci' => $actor, 'huella' => $huella])->orderByDesc('creado_en')->first();
        if ($propio) {
            abort_unless(hash_equals($propio->huella, $huella), 409, 'La clave de idempotencia ya corresponde a otros datos.');

            return $propio;
        }
        abort_if($consulta->where($obligacion)->where('estado', '<>', 'FALLIDO')->exists(), 409,
            'La obligación ya tiene un pago confirmado o pendiente de conciliación.');

        return null;
    }

    private function metodo(Request $request, ?int $id): object
    {
        $ci = $request->user()->ci;
        $consulta = DB::table('metodo_pago');
        $metodo = $id !== null ? $consulta->where('id', $id)->firstOrFail() : $consulta->where(['usuario_ci' => $ci, 'predeterminado' => true])->first();
        if (!$metodo) {
            throw ValidationException::withMessages(['metodo_pago_id' => 'Seleccione un método de pago o configure uno predeterminado.']);
        }
        AccesoAcademico::permiso($request, $metodo->usuario_ci === $ci);

        return $metodo;
    }

    private function reclamar(string $id): object
    {
        return DB::transaction(function () use ($id) {
            $fila = DB::table('intento_cobro')->where('id', $id)->lockForUpdate()->firstOrFail();
            if (in_array($fila->estado, ['CONFIRMADO', 'FALLIDO'], true)) {
                return $fila;
            }
            abort_if($fila->ocupado_hasta && now()->lt(CarbonImmutable::parse($fila->ocupado_hasta)), 409, 'El pago está en curso o pendiente de conciliación.');
            $fila->generacion++;
            DB::table('intento_cobro')->where('id', $id)->update([
                'generacion' => $fila->generacion, 'ocupado_hasta' => now()->addSeconds(90)->toIso8601String(), 'estado' => 'PENDIENTE',
            ]);

            return $fila;
        }, 3);
    }

    private function consultarProveedor(object $intento, array $datos): array
    {
        $pendiente = ['estado' => 'PENDIENTE'];
        if (!hash_equals($intento->cuenta, $this->stripe->cuenta('stripe_test'))) {
            return $pendiente;
        }
        $vigente = now()->lt(CarbonImmutable::parse($intento->creado_en)->addHours(23));
        if (!$intento->payment_intent_id && !$vigente) {
            $busqueda = $this->stripe->localizar($intento);
            $coincidencias = $busqueda['datos']['data'] ?? [];
            if ($busqueda['http'] !== 200 || !is_array($coincidencias) || count($coincidencias) !== 1
                || ($busqueda['datos']['has_more'] ?? false) || !is_array($coincidencias[0] ?? null)
                || !$this->identifica($intento, $coincidencias[0])) {
                return $pendiente;
            }
            $intento->payment_intent_id = $coincidencias[0]['id'];
            $this->guardarReferencia($intento, ['payment_intent_id' => $intento->payment_intent_id]);
        }
        if (!$intento->payment_intent_id) {
            $creado = $this->stripe->crear($intento);
            if (($creado['datos']['error']['code'] ?? null) === 'currency_not_supported' && $intento->moneda_proveedor === 'bob') {
                $alternativa = config('stripe.fallback_currency');
                if ($alternativa && strtolower($alternativa) !== 'bob') {
                    try {
                        $cotizacion = $this->stripe->cotizar((int) $intento->monto_bob_centavos, 'stripe_test', $alternativa);
                    } catch (ValidationException) {
                        return ['estado' => 'FALLIDO', 'mensaje' => 'Configure una cotización de prueba válida para la moneda alternativa.'];
                    }
                    $datos['cotizacion_anterior'] = ['moneda' => $intento->moneda_proveedor, 'unidades' => $intento->unidades_proveedor];
                    $datos['origen_tasa'] = 'configuracion_test';
                    $this->guardarReferencia($intento, $cotizacion + ['datos' => json_encode($datos, JSON_THROW_ON_ERROR)]);
                    foreach ($cotizacion as $campo => $valor) {
                        $intento->{$campo} = $valor;
                    }
                    $creado = $this->stripe->crear($intento);
                }
            }
            $estado = $creado['datos'];
            $referencia = $estado['id'] ?? null;
            if (!$this->identifica($intento, $estado)) {
                return $creado['http'] === 400 && isset($estado['error']['code'])
                    ? ['estado' => 'FALLIDO', 'mensaje' => 'Stripe Test no aceptó la configuración de este cobro.']
                    : $pendiente;
            }
            $this->guardarReferencia($intento, ['payment_intent_id' => $referencia]);
            $intento->payment_intent_id = $referencia;
        } else {
            $estado = $this->stripe->consultar($intento)['datos'];
        }
        if (!$this->coincide($intento, $estado)) {
            return $pendiente;
        }
        if ($vigente && (($estado['status'] ?? null) === 'requires_confirmation'
            || (($estado['status'] ?? null) === 'requires_payment_method' && empty($estado['last_payment_error'])))) {
            $respuesta = $this->stripe->confirmar($intento, $datos['metodo_proveedor']);
            $estado = $respuesta['datos']['error']['payment_intent'] ?? $respuesta['datos'];
            if (!$this->coincide($intento, $estado)) {
                return $pendiente;
            }
        }
        if ($estado['status'] === 'succeeded' && ($estado['amount_received'] ?? null) === (int) $intento->unidades_proveedor) {
            return ['estado' => 'CONFIRMADO'];
        }
        if ($estado['status'] === 'requires_payment_method' && !empty($estado['last_payment_error'])) {
            $estado = $this->stripe->cancelar($intento)['datos'];
        }
        if ($this->coincide($intento, $estado) && $estado['status'] === 'canceled') {
            return ['estado' => 'FALLIDO', 'mensaje' => 'Stripe Test rechazó el cobro o canceló el intento.'];
        }

        return $pendiente;
    }

    private function checkout(object $intento, array $datos, bool $verificar, ?string $sesion, bool $cancelar): array
    {
        $pendiente = ['estado' => 'PENDIENTE'];
        if (!hash_equals($intento->cuenta, $this->stripe->cuenta('stripe_test'))) {
            return $pendiente;
        }
        $guardada = $datos['sesion_checkout'] ?? null;
        if ($sesion && $guardada && $sesion !== $guardada) {
            return $pendiente;
        }
        $sesion = $guardada ?? $sesion;
        if ($sesion) {
            $respuesta = $this->stripe->consultarCheckout($sesion);
        } elseif (!$verificar && now()->lt(CarbonImmutable::parse($intento->creado_en)->addHours(23))) {
            $respuesta = $this->stripe->crearCheckout($intento, $datos);
            if (($respuesta['datos']['error']['code'] ?? null) === 'currency_not_supported' && $intento->moneda_proveedor === 'bob') {
                $alternativa = (string) config('stripe.fallback_currency');
                if ($alternativa === '' || strtolower($alternativa) === 'bob') {
                    return ['estado' => 'FALLIDO', 'mensaje' => 'Stripe no admite la moneda configurada para Checkout.'];
                }
                try {
                    $cotizacion = $this->stripe->cotizar((int) $intento->monto_bob_centavos, 'stripe_test', $alternativa);
                } catch (ValidationException) {
                    return ['estado' => 'FALLIDO', 'mensaje' => 'Configure la cotización de prueba de la moneda alternativa.'];
                }
                $this->guardarReferencia($intento, $cotizacion);
                foreach ($cotizacion as $campo => $valor) {
                    $intento->{$campo} = $valor;
                }
                $respuesta = $this->stripe->crearCheckout($intento, $datos);
            }
        } else {
            return $pendiente;
        }
        $estado = $respuesta['datos'];
        if ($respuesta['http'] !== 200 || !$this->coincideCheckout($intento, $estado, $sesion)) {
            return $pendiente;
        }
        $sesion = $estado['id'];
        if (!$guardada) {
            $datos['sesion_checkout'] = $sesion;
            $this->guardarReferencia($intento, ['datos' => json_encode($datos, JSON_THROW_ON_ERROR)]);
        }
        if ($cancelar && $estado['status'] === 'open') {
            $this->stripe->expirarCheckout($intento, $sesion);
            $respuesta = $this->stripe->consultarCheckout($sesion);
            $estado = $respuesta['datos'];
            if ($respuesta['http'] !== 200 || !$this->coincideCheckout($intento, $estado, $sesion)) {
                return $pendiente;
            }
        }
        if ($estado['status'] === 'complete' && $estado['payment_status'] === 'paid') {
            $pago = $estado['payment_intent'] ?? null;
            if (is_array($pago) && $this->identifica($intento, $pago) && ($pago['status'] ?? null) === 'succeeded'
                && ($pago['currency'] ?? null) === $intento->moneda_proveedor
                && ($pago['amount_received'] ?? null) === (int) $intento->unidades_proveedor) {
                return ['estado' => 'CONFIRMADO', 'payment_intent_id' => $pago['id']];
            }
        }
        if ($estado['status'] === 'expired' && $estado['payment_status'] === 'unpaid') {
            return ['estado' => 'FALLIDO', 'mensaje' => 'La sesión de Stripe Checkout fue cancelada o expiró sin cobrar.'];
        }
        $url = $estado['url'] ?? null;
        if (!$verificar && $estado['status'] === 'open' && is_string($url) && str_starts_with($url, 'https://checkout.stripe.com/')) {
            return $pendiente + ['checkout_url' => $url];
        }

        return $pendiente;
    }

    private function coincideCheckout(object $intento, array $estado, ?string $sesion): bool
    {
        $id = $estado['id'] ?? null;

        return is_string($id) && preg_match('/\Acs_test_[A-Za-z0-9_]{1,150}\z/', $id) && (!$sesion || $sesion === $id)
            && ($estado['livemode'] ?? null) === false && ($estado['mode'] ?? null) === 'payment'
            && ($estado['metadata']['intento'] ?? null) === $intento->id
            && ($estado['currency'] ?? null) === $intento->moneda_proveedor
            && ($estado['amount_total'] ?? null) === (int) $intento->unidades_proveedor
            && isset($estado['status'], $estado['payment_status']);
    }

    private function coincide(object $intento, array $estado): bool
    {
        return $this->identifica($intento, $estado) && $estado['id'] === $intento->payment_intent_id
            && ($estado['currency'] ?? null) === $intento->moneda_proveedor
            && ($estado['amount'] ?? null) === (int) $intento->unidades_proveedor
            && isset($estado['status']);
    }

    private function identifica(object $intento, array $datos): bool
    {
        $id = $datos['id'] ?? null;

        return is_string($id) && preg_match('/\Api_[A-Za-z0-9_]{1,117}\z/', $id)
            && ($datos['livemode'] ?? null) === false && ($datos['metadata']['intento'] ?? null) === $intento->id;
    }

    private function guardarReferencia(object $intento, array $cambios): void
    {
        DB::transaction(function () use ($intento, $cambios): void {
            // Mismo orden que la finalización: transacción, intento.
            DB::table('pago_transaccion')->where('id', $intento->transaccion_id)->lockForUpdate()->firstOrFail();
            $actualizados = DB::table('intento_cobro')->where(['id' => $intento->id, 'generacion' => $intento->generacion,
                'estado' => 'PENDIENTE'])->update($cambios);
            abort_unless($actualizados === 1, 409, 'El pago está siendo conciliado por otra solicitud.');
            if ($intento->tipo === 'INSCRIPCION' && isset($cambios['payment_intent_id'])) {
                DB::table('pago_transaccion')->where('id', $intento->transaccion_id)
                    ->update(['stripe_payment_intent_id' => $cambios['payment_intent_id']]);
            }
        }, 3);
    }

    private function finalizar(Request $request, object $intento, array $datos, array $resultado): object
    {
        return DB::transaction(function () use ($request, $intento, $datos, $resultado) {
            DB::statement("SET LOCAL lock_timeout = '3s'");
            if ($intento->postulacion_id) {
                DB::table('postulacion')->where('id', $intento->postulacion_id)->lockForUpdate()->firstOrFail();
            }
            $pago = DB::table('pago_transaccion')->where('id', $intento->transaccion_id)->lockForUpdate()->firstOrFail();
            if ($intento->cuota_id) {
                DB::table('cuota_pago')->where('id', $intento->cuota_id)->lockForUpdate()->firstOrFail();
            }
            $fila = DB::table('intento_cobro')->where('id', $intento->id)->lockForUpdate()->firstOrFail();
            if ($fila->estado !== 'PENDIENTE' || $fila->generacion !== $intento->generacion) {
                return $fila;
            }
            $estado = $resultado['estado'];
            $referencia = $resultado['payment_intent_id'] ?? $fila->payment_intent_id;
            $accion = null;
            if ($estado === 'CONFIRMADO' && $fila->tipo === 'INSCRIPCION') {
                $numero = (int) $datos['numero_cuotas'];
                $fecha = CarbonImmutable::parse($pago->fecha_pago)->setTimezone('America/La_Paz')->toDateString();
                DB::insert("
                    INSERT INTO cuota_pago (transaccion_id, numero_cuota, monto, fecha_vencimiento, estado, pagado_en)
                    SELECT ?, i, CASE WHEN i = ? THEN ?::numeric ELSE ?::numeric END,
                        ?::date + ((i - 1) * 30)::integer,
                        CASE WHEN i = 1 THEN 'PAGADA' ELSE 'PENDIENTE' END,
                        CASE WHEN i = 1 THEN NOW() ELSE NULL END
                    FROM generate_series(1, ?::integer) AS s(i)
                ", [$pago->id, $numero, $this->decimal($datos['ultima']), $this->decimal($fila->monto_bob_centavos), $fecha, $numero]);
                DB::table('pago_transaccion')->where('id', $pago->id)->update([
                    'estado' => $numero === 1 ? 'PAGADO' : 'PENDIENTE', 'stripe_payment_intent_id' => $referencia,
                ]);
                $cambio = DB::table('postulacion')->where(['id' => $fila->postulacion_id, 'estado' => 'PENDIENTE_PAGO'])->update(['estado' => 'REGISTRADA']);
                abort_unless($cambio === 1, 409, 'La inscripción requiere conciliación con el estado de la postulación.');
                $accion = 'PAGO_EXITOSO';
            } elseif ($estado === 'CONFIRMADO') {
                $cambio = DB::table('cuota_pago')->where('id', $fila->cuota_id)->whereIn('estado', ['PENDIENTE', 'VENCIDA'])
                    ->update(['estado' => 'PAGADA', 'pagado_en' => now()->toIso8601String()]);
                abort_unless($cambio === 1, 409, 'La cuota requiere conciliación.');
                if (!DB::table('cuota_pago')->where('transaccion_id', $pago->id)->where('estado', '<>', 'PAGADA')->exists()) {
                    DB::table('pago_transaccion')->where('id', $pago->id)->update(['estado' => 'PAGADO']);
                }
                $accion = 'PAGO_CUOTA';
            } elseif ($estado === 'FALLIDO') {
                if ($fila->tipo === 'INSCRIPCION') {
                    DB::table('pago_transaccion')->where('id', $pago->id)->update(['estado' => 'FALLIDO', 'stripe_payment_intent_id' => $referencia]);
                }
                $accion = 'PAGO_FALLIDO';
            }
            if ($accion !== null) {
                Auditoria::registrar($request, $accion, $fila->actor_ci, entidad: $fila->cuota_id ? 'cuota_pago' : 'pago_transaccion',
                    entidadId: (string) ($fila->cuota_id ?? $pago->id));
            }
            DB::table('intento_cobro')->where('id', $fila->id)->update([
                'estado' => $estado, 'payment_intent_id' => $referencia, 'ocupado_hasta' => null, 'mensaje' => $resultado['mensaje'] ?? null,
            ]);
            $fila->estado = $estado;
            $fila->mensaje = $resultado['mensaje'] ?? null;

            return $fila;
        }, 3);
    }

    private function respuesta(object $intento): array
    {
        abort_if($intento->estado === 'FALLIDO', 402, $intento->mensaje ?: 'El proveedor rechazó el pago.');
        abort_unless($intento->estado === 'CONFIRMADO', 409, 'El pago está pendiente de conciliación.');
        $pago = $this->historial->listar(DB::table('pago_transaccion')->where('id', $intento->transaccion_id))->first();
        $datos = ['transaccion' => $pago, 'cuotas' => $pago->cuotas, 'postulacion' => $pago->postulacion, 'modo' => $intento->modo];
        if ($intento->cuota_id) {
            $datos['cuota'] = $pago->cuotas->firstWhere('id', $intento->cuota_id);
        }

        return $datos;
    }

    private function centavos(string $monto): int
    {
        return \Brick\Math\BigDecimal::of($monto)->multipliedBy(100)->toInt();
    }

    private function decimal(int $centavos): string
    {
        return intdiv($centavos, 100).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }
}
