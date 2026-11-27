<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request as StripeRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Fase3PagosTest extends TestCase
{
    use DatabaseMigrations;

    protected function afterRefreshingDatabase(): void
    {
        config(['stripe.mode' => 'simulated']);
        Http::preventStrayRequests();
        $this->seed();
    }

    protected function tearDown(): void
    {
        if (isset($this->app) && $this->app && getenv('FASE1_DB_DESECHABLE') === '1') {
            DB::table('intento_cobro')->delete();
        }
        parent::tearDown();
    }

    public function test_metodos_y_planes_con_permisos(): void
    {
        $this->como('4000001');
        $a = $this->tarjeta();
        $b = $this->tarjeta('1111');
        $this->patchJson("/api/pagos/metodos/$a/predeterminado")->assertOk();
        $this->getJson('/api/pagos/metodos')->assertJsonPath('data.0.ultimos_digitos', '4242')
            ->assertJsonPath('data.0.predeterminado', true);
        $this->patchJson("/api/pagos/metodos/$b/predeterminado")->assertOk();
        $this->getJson('/api/pagos/metodos')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.ultimos_digitos', '1111')->assertJsonPath('data.1.predeterminado', false);
        $plan = ['cod_plan' => 'plan-tres', 'nombre' => 'Tres cuotas', 'numero_cuotas' => 3];
        $this->postJson('/api/pagos/planes', $plan)->assertForbidden();
        $this->como('2000001')->deleteJson("/api/pagos/metodos/$a")->assertForbidden();
        $this->postJson('/api/pagos/planes', $plan)->assertCreated()->assertJsonPath('data.cod_plan', 'PLAN-TRES');
        $this->putJson('/api/pagos/planes/PLAN-TRES', ['activo' => false])->assertOk();
        $this->getJson('/api/pagos/planes')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/pagos/planes?incluir_inactivos=1')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonFragment(['cod_plan' => 'PLAN-TRES', 'activo' => false]);
        $this->putJson('/api/pagos/planes/PLAN-TRES', ['activo' => true])->assertOk();
        $this->como('4000001')->getJson('/api/pagos/planes?incluir_inactivos=1')->assertForbidden();
        $this->getJson('/api/pagos/planes')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_contado_repetido_y_fallo_definitivo_en_espanol(): void
    {
        $this->como('4000001');
        $metodo = $this->tarjeta();
        $postulacion = $this->postulacion();
        $r = $this->inscribir($postulacion, $metodo, 'PLAN-CONTADO', 'cuenta-uno')->assertOk()
            ->assertJsonPath('data.transaccion.estado', 'PAGADO')->assertJsonPath('data.transaccion.moneda', 'BOB')
            ->assertJsonPath('data.cuotas.0.estado', 'PAGADA')->assertJsonPath('data.postulacion.estado', 'REGISTRADA');
        self::assertMatchesRegularExpression('/^pi_sim_[a-z0-9]{20}$/', $r->json('data.transaccion.stripe_payment_intent_id'));
        $this->inscribir($postulacion, $metodo, 'PLAN-CONTADO', 'cuenta-uno')->assertOk()
            ->assertJsonPath('data.transaccion.id', $r->json('data.transaccion.id'));
        $this->inscribir($postulacion, $metodo, 'PLAN-CONTADO', 'diferente')->assertConflict();
        $this->inscribir($postulacion, $metodo, 'PLAN-2-CUOTAS', 'cuenta-uno')->assertConflict();
        $this->assertDatabaseCount('cuota_pago', 1);
        self::assertSame(1, DB::table('bitacora_auditoria')->where('accion', 'PAGO_EXITOSO')->count());

        DB::table('oferta')->insert(['cod_convocatoria' => 'FASE3-PAGO', 'sigla_cargo' => 'INF312', 'plazas' => 1]);
        $otra = DB::table('postulacion')->insertGetId(['cod_convocatoria' => 'FASE3-PAGO', 'sigla_cargo' => 'INF312', 'postulante_ci' => '4000001']);
        $rechazado = $this->tarjeta('0002');
        for ($i = 0; $i < 2; $i++) {
            $this->inscribir($otra, $rechazado, 'PLAN-CONTADO', 'rechazo')->assertPaymentRequired()
                ->assertJsonPath('mensaje', 'Tarjeta rechazada por fondos insuficientes (simulación Stripe).');
        }
        $this->assertDatabaseHas('pago_transaccion', ['postulacion_id' => $otra, 'estado' => 'FALLIDO']);
        $this->assertDatabaseHas('postulacion', ['id' => $otra, 'estado' => 'PENDIENTE_PAGO']);
        self::assertSame(1, DB::table('bitacora_auditoria')->where('accion', 'PAGO_FALLIDO')->count());
        $this->assertDatabaseCount('cuota_pago', 1);
    }

    public function test_cuotas_calendario_titular_y_comprobante(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-31 10:00:00', 'America/La_Paz'));
        $postulacion = $this->postulacion();
        $this->como('2000001');
        $autoridad = $this->tarjeta();
        $r = $this->inscribir($postulacion, $autoridad, 'PLAN-2-CUOTAS')->assertOk()
            ->assertJsonPath('data.transaccion.usuario_ci', '4000001')
            ->assertJsonPath('data.postulacion.estado', 'REGISTRADA')
            ->assertJsonPath('data.transaccion.estado', 'PENDIENTE')
            ->assertJsonPath('data.cuotas.0.fecha_vencimiento', '2026-12-31')
            ->assertJsonPath('data.cuotas.1.fecha_vencimiento', '2027-01-30');
        $cuota = $r->json('data.cuotas.1.id');
        $id = $r->json('data.transaccion.id');
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'PAGO_EXITOSO', 'usuario_ci' => '2000001']);
        $this->getJson('/api/pagos/transacciones?usuario_ci=4000001&cod_convocatoria=FASE3-PAGO')->assertOk()
            ->assertJsonPath('data.0.postulante.ci', '4000001')
            ->assertJsonPath('data.0.postulacion.convocatoria', 'Pago de prueba');
        $this->getJson("/api/pagos/transacciones/$id/comprobante")->assertOk()
            ->assertJsonPath('data.postulante.ci', '4000001')
            ->assertJsonPath('data.registrado_por.ci', '2000001')
            ->assertJsonPath('data.postulacion.cod_convocatoria', 'FASE3-PAGO');
        $this->postJson("/api/pagos/cuotas/$cuota/pagar")->assertForbidden();

        $this->como('4000001');
        $this->postJson("/api/pagos/cuotas/$cuota/pagar")->assertUnprocessable()->assertJsonValidationErrors('metodo_pago_id');
        $this->postJson("/api/pagos/cuotas/$cuota/pagar", ['metodo_pago_id' => $autoridad])->assertForbidden();
        $this->travelTo(\Carbon\Carbon::parse('2027-01-30 12:00:00', 'America/La_Paz'));
        $this->getJson("/api/pagos/transacciones/$id/comprobante")->assertJsonPath('data.cuotas.1.estado', 'PENDIENTE');
        $this->travelTo(\Carbon\Carbon::parse('2027-01-31 12:00:00', 'America/La_Paz'));
        $this->getJson("/api/pagos/transacciones/$id/comprobante")->assertJsonPath('data.cuotas.1.estado', 'VENCIDA');
        $m = $this->tarjeta();
        $this->patchJson("/api/pagos/metodos/$m/predeterminado")->assertOk();
        $liquidacion = $this->postJson("/api/pagos/cuotas/$cuota/pagar")->assertOk()
            ->assertJsonPath('data.cuota.estado', 'PAGADA')->assertJsonPath('data.transaccion.estado', 'PAGADO');
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'PAGO_CUOTA', 'usuario_ci' => '4000001']);
        $this->deleteJson("/api/pagos/metodos/$m")->assertOk();
        $this->getJson("/api/pagos/transacciones/$id/comprobante")->assertOk()->assertJsonPath('data.cuotas.1.estado', 'PAGADA')
            ->assertJsonPath('data.cuotas.1.stripe_payment_intent_id', $liquidacion->json('data.cuota.stripe_payment_intent_id'));
        $this->viajeFin();
    }

    public function test_stripe_timeout_reanuda_misma_referencia_y_cotizacion(): void
    {
        config(['stripe.mode' => 'test', 'stripe.secret' => 'sk_test_prueba', 'stripe.currency' => 'usd', 'stripe.rates.usd' => '0.14']);
        $this->como('4000001');
        $metodo = $this->tarjeta('4242', 'pm_card_visa');
        $postulacion = $this->postulacion();
        $llamadas = [];
        $opaco = null;
        Http::fake(function (StripeRequest $r) use (&$llamadas, &$opaco) {
            $llamadas[] = [$r->method(), $r->url(), $r->header('Idempotency-Key')];
            if (str_ends_with($r->url(), '/payment_intents')) {
                self::assertSame(700, $r['amount']);
                self::assertSame('usd', $r['currency']);
                $opaco = $r['metadata']['intento'];

                return Http::response($this->intent($opaco, 'requires_payment_method'), 200);
            }
            if (str_ends_with($r->url(), '/confirm')) {
                throw new \Illuminate\Http\Client\ConnectionException('Timeout de prueba');
            }

            return Http::response($this->intent($opaco, 'succeeded', 700), 200);
        });
        $this->inscribir($postulacion, $metodo, 'PLAN-CONTADO', 'cotizado')->assertConflict();
        $this->assertDatabaseHas('pago_transaccion', ['estado' => 'PENDIENTE', 'stripe_payment_intent_id' => 'pi_test_una']);
        $this->assertDatabaseHas('postulacion', ['id' => $postulacion, 'estado' => 'PENDIENTE_PAGO']);
        $this->inscribir($postulacion, $metodo, 'PLAN-CONTADO', 'nuevo')->assertConflict();
        config(['stripe.rates.usd' => '0.33']);
        $this->inscribir($postulacion, $metodo, 'PLAN-CONTADO', 'cotizado')->assertOk()
            ->assertJsonPath('data.transaccion.moneda', 'BOB')->assertJsonPath('data.transaccion.estado', 'PAGADO');
        $this->assertDatabaseHas('intento_cobro', ['moneda_proveedor' => 'usd', 'unidades_proveedor' => 700, 'estado' => 'CONFIRMADO']);
        self::assertCount(3, $llamadas);
        self::assertNotSame($llamadas[0][2], $llamadas[1][2]);
        self::assertSame('GET', $llamadas[2][0]);
    }

    public function test_auditoria_y_dashboard_financiero_sin_doble_conteo(): void
    {
        $this->postulacion();
        $p = ['usuario_ci' => '4000001', 'cod_plan' => 'PLAN-2-CUOTAS', 'moneda' => 'BOB'];
        $a = DB::table('pago_transaccion')->insertGetId($p + ['estado' => 'PAGADO', 'monto_total' => 100]);
        $b = DB::table('pago_transaccion')->insertGetId($p + ['estado' => 'PENDIENTE', 'monto_total' => 50]);
        foreach ([[$a, 1, 100, 'PAGADA'], [$b, 1, 25, 'PAGADA'], [$b, 2, 25, 'VENCIDA']] as [$id,$n,$m,$e]) {
            DB::table('cuota_pago')->insert(['transaccion_id' => $id,'numero_cuota' => $n,'monto' => $m,'estado' => $e,
                'fecha_vencimiento' => '2020-01-01']);
        }
        $this->postJson('/api/auth/login', ['correo' => 'decano@ficct.uagrm.edu.bo', 'password' => 'incorrecta'])->assertUnauthorized();
        for ($i = 1; $i <= 2; $i++) {
            $this->postJson('/api/visitas/registrar', ['ruta' => '/convocatorias'])->assertOk()->assertJsonPath('data.contador', $i);
        }
        $this->como('2000001')->getJson('/api/auditoria?accion=LOGIN_FAIL')->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.accion', 'LOGIN_FAIL');
        $this->getJson('/api/auditoria/resumen')->assertJsonPath('data.logins_fallidos', 1);
        $d = $this->getJson('/api/dashboard/estadisticas')->assertOk()->assertJsonCount(7, 'data.actividad_accesos_7_dias')
            ->assertJsonPath('data.paginas_mas_visitadas.0.contador', 2);
        self::assertEquals(125, $d->json('data.kpis.recaudacion_total_bob'));
        self::assertEquals(25, $d->json('data.kpis.pendiente_por_cobrar_bob'));
        $this->como('4000001')->getJson('/api/auditoria')->assertForbidden();
        $this->getJson('/api/dashboard/estadisticas')->assertOk()->assertJsonPath('data.kpis.mis_pagos_pendientes', 1)
            ->assertJsonMissingPath('data.paginas_mas_visitadas');
        $this->como('3000001')->getJson('/api/dashboard/estadisticas')->assertOk()->assertJsonPath('data.kpis.total_visitas_sitio', 2)
            ->assertJsonMissingPath('data.pagos_por_estado');
    }

    public function test_creacion_perdida_y_rollback_despues_del_cobro(): void
    {
        config(['stripe.mode' => 'test', 'stripe.secret' => 'sk_test_prueba', 'stripe.currency' => 'usd', 'stripe.rates.usd' => '0.14']);
        $this->como('4000001');
        $m = $this->tarjeta('4242', 'pm_card_visa');
        $id = $this->postulacion();
        $creaciones = [];
        $confirmaciones = 0;
        $opaco = null;
        Http::fake(function (StripeRequest $r) use (&$creaciones, &$opaco, &$confirmaciones) {
            if (str_ends_with($r->url(), '/payment_intents')) {
                $creaciones[] = $r->header('Idempotency-Key');
                $opaco = $r['metadata']['intento'];
                if (count($creaciones) === 1) {
                    throw new \Illuminate\Http\Client\ConnectionException('Creación sin respuesta');
                }

                return Http::response($this->intent($opaco, 'requires_payment_method'));
            }
            if (str_ends_with($r->url(), '/confirm')) {
                ++$confirmaciones;
            }

            return Http::response($this->intent($opaco, 'succeeded', 700));
        });
        $this->inscribir($id, $m, 'PLAN-CONTADO', 'recuperar')->assertConflict();
        $this->assertDatabaseHas('intento_cobro', ['estado' => 'PENDIENTE', 'payment_intent_id' => null]);
        DB::unprepared("
            CREATE FUNCTION prueba_fallar_auditoria() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                IF NEW.accion = 'PAGO_EXITOSO' THEN RAISE EXCEPTION 'Fallo de finalización simulado'; END IF;
                RETURN NEW;
            END;
            \$\$;
            CREATE TRIGGER prueba_fallar_auditoria BEFORE INSERT ON bitacora_auditoria
            FOR EACH ROW EXECUTE FUNCTION prueba_fallar_auditoria();
        ");
        try {
            $this->inscribir($id, $m, 'PLAN-CONTADO', 'recuperar')->assertConflict();
        } finally {
            DB::unprepared('DROP TRIGGER prueba_fallar_auditoria ON bitacora_auditoria; DROP FUNCTION prueba_fallar_auditoria();');
        }
        $this->assertDatabaseHas('pago_transaccion', ['estado' => 'PENDIENTE', 'stripe_payment_intent_id' => 'pi_test_una']);
        $this->assertDatabaseCount('cuota_pago', 0);
        DB::table('intento_cobro')->update(['ocupado_hasta' => now()->subMinute()->toIso8601String()]);
        $this->inscribir($id, $m, 'PLAN-CONTADO', 'recuperar')->assertOk();
        self::assertSame(1, $confirmaciones);
        self::assertCount(2, $creaciones);
        self::assertSame($creaciones[0], $creaciones[1]);
        $this->assertDatabaseCount('cuota_pago', 1);
        self::assertSame(1, DB::table('bitacora_auditoria')->where('accion', 'PAGO_EXITOSO')->count());
    }

    public function test_clave_expirada_busca_sin_enviar_otra_confirmacion(): void
    {
        config(['stripe.mode' => 'test', 'stripe.secret' => 'sk_test_prueba', 'stripe.currency' => 'usd', 'stripe.rates.usd' => '0.14']);
        $this->como('4000001');
        $m = $this->tarjeta('4242', 'pm_card_visa');
        $id = $this->postulacion();
        $encontrar = false;
        $opaco = null;
        Http::fake(function (StripeRequest $r) use (&$encontrar, &$opaco) {
            if ($r->method() === 'POST') {
                self::assertNull($opaco, 'Solo se permite la creación inicial.');
                $opaco = $r['metadata']['intento'];
                throw new \Illuminate\Http\Client\ConnectionException('Creación sin respuesta');
            }
            if (str_contains($r->url(), '/search')) {
                return Http::response(['data' => $encontrar ? [$this->intent($opaco, 'succeeded', 700)] : [], 'has_more' => false]);
            }

            return Http::response($this->intent($opaco, 'succeeded', 700));
        });
        $this->inscribir($id, $m, 'PLAN-CONTADO', 'expirado')->assertConflict();
        DB::table('intento_cobro')->update(['creado_en' => now()->subDays(2)->toIso8601String()]);
        $this->inscribir($id, $m, 'PLAN-CONTADO', 'expirado')->assertConflict();
        $this->assertDatabaseCount('cuota_pago', 0);
        $encontrar = true;
        $this->inscribir($id, $m, 'PLAN-CONTADO', 'expirado')->assertOk();
        $this->assertDatabaseHas('pago_transaccion', ['estado' => 'PAGADO', 'stripe_payment_intent_id' => 'pi_test_una']);
    }

    public function test_fallback_explicito_y_generacion_impiden_finalizacion_tardia(): void
    {
        config(['stripe.mode' => 'test', 'stripe.secret' => 'sk_test_prueba', 'stripe.currency' => 'bob', 'stripe.rates.usd' => '0.14']);
        $this->como('4000001');
        $m = $this->tarjeta('4242', 'pm_card_visa');
        $id = $this->postulacion();
        $opaco = null;
        $monedas = [];
        Http::fake(function (StripeRequest $r) use (&$opaco, &$monedas) {
            if (str_ends_with($r->url(), '/payment_intents')) {
                $monedas[] = $r['currency'];
                if ($r['currency'] === 'bob') {
                    return Http::response(['error' => ['code' => 'currency_not_supported']], 400);
                }
                self::assertSame(700, $r['amount']);
                $opaco = $r['metadata']['intento'];

                return Http::response($this->intent($opaco, 'requires_payment_method'));
            }
            if (str_ends_with($r->url(), '/confirm')) {
                DB::table('intento_cobro')->where('id', $opaco)->increment('generacion');
            }

            return Http::response($this->intent($opaco, 'succeeded', 700));
        });
        $this->inscribir($id, $m, 'PLAN-CONTADO', 'fallback')->assertConflict();
        self::assertSame(['bob', 'usd'], $monedas);
        $this->assertDatabaseCount('cuota_pago', 0);
        DB::table('intento_cobro')->update(['ocupado_hasta' => now()->subMinute()->toIso8601String()]);
        $this->inscribir($id, $m, 'PLAN-CONTADO', 'fallback')->assertOk()->assertJsonPath('data.transaccion.moneda', 'BOB');
        $this->assertDatabaseCount('cuota_pago', 1);
    }

    public function test_checkout_reanuda_y_concilia_contado_y_cuotas(): void
    {
        $this->como('4000001');
        $id = $this->postulacion();
        config(['stripe.mode' => 'stripe', 'stripe.secret' => 'sk_test_local', 'stripe.currency' => 'bob']);
        $this->getJson('/api/pagos/configuracion')->assertOk()->assertJsonPath('data.checkout', true);
        $sesiones = [];
        $claves = [];
        $completadas = [];
        $perderPrimera = true;
        Http::fake(function (StripeRequest $r) use (&$sesiones, &$claves, &$completadas, &$perderPrimera) {
            if ($r->method() === 'POST') {
                $payload = $r->data();
                $metadatos = $payload['metadata'];
                $intento = $metadatos['intento'];
                $sesion = $claves[$intento][0] ?? 'cs_test_sesion'.(count($sesiones) + 1);
                $claves[$intento][] = $sesion;
                self::assertSame($intento.':checkout:bob', $r->header('Idempotency-Key')[0]);
                self::assertSame(['card'], $payload['allowed_payment_method_types']);
                self::assertSame(['2026-11-18.endive'], $r->header('Stripe-Version'));
                self::assertStringContainsString('session_id={CHECKOUT_SESSION_ID}', $payload['success_url']);
                self::assertStringContainsString('stripe=cancelado', $payload['cancel_url']);
                self::assertSame($metadatos, $payload['payment_intent_data']['metadata']);
                $sesiones[$sesion] = [
                    'id' => $sesion, 'livemode' => false, 'mode' => 'payment', 'status' => 'open',
                    'payment_status' => 'unpaid', 'metadata' => $metadatos, 'currency' => 'bob',
                    'amount_total' => (int) $payload['line_items'][0]['price_data']['unit_amount'],
                    'url' => 'https://checkout.stripe.com/c/pay/'.$sesion,
                ];
                if ($perderPrimera) {
                    $perderPrimera = false;
                    throw new \Illuminate\Http\Client\ConnectionException('Simulación de respuesta perdida');
                }

                return Http::response($sesiones[$sesion]);
            }
            $sesion = basename(parse_url($r->url(), PHP_URL_PATH));
            $datos = $sesiones[$sesion];
            if (in_array($sesion, $completadas, true)) {
                $datos['status'] = 'complete';
                $datos['payment_status'] = 'paid';
                $datos['payment_intent'] = [
                    'id' => 'pi_'.substr($sesion, 8), 'livemode' => false, 'status' => 'succeeded', 'currency' => 'bob',
                    'amount_received' => $datos['amount_total'], 'metadata' => $datos['metadata'],
                ];
            }

            return Http::response($datos);
        });
        $payload = ['postulacion_id' => $id, 'cod_plan' => 'PLAN-2-CUOTAS'];
        $header = ['Idempotency-Key' => 'checkout-inicio'];
        $this->postJson('/api/pagos/procesar', $payload, $header)->assertConflict();
        $r = $this->postJson('/api/pagos/procesar', $payload, $header)->assertOk()
            ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/c/pay/cs_test_sesion1');
        $intento = $r->json('data.intento');
        $verificar = '/api/pagos/checkout/'.$intento.'/verificar';
        $this->postJson('/api/pagos/procesar', $payload, ['Idempotency-Key' => 'otra'])->assertConflict();
        $this->postJson($verificar, ['session_id' => 'cs_test_ajena'])->assertConflict();
        $this->como('2000001')->postJson($verificar)->assertForbidden();
        $this->como('4000001')->postJson($verificar)->assertConflict();
        $this->assertDatabaseCount('pago_transaccion', 1);
        $this->assertDatabaseCount('cuota_pago', 0);
        $completadas[] = 'cs_test_sesion1';
        $pago = $this->postJson($verificar, ['session_id' => 'cs_test_sesion1'])->assertOk()
            ->assertJsonPath('data.postulacion.estado', 'REGISTRADA')->assertJsonPath('data.transaccion.estado', 'PENDIENTE');
        $this->postJson($verificar)->assertOk();
        self::assertSame(['cs_test_sesion1', 'cs_test_sesion1'], $claves[$intento]);
        $cuota = $pago->json('data.cuotas.1.id');
        $r = $this->postJson("/api/pagos/cuotas/$cuota/pagar", [], ['Idempotency-Key' => 'checkout-cuota'])->assertOk()
            ->assertJsonPath('data.estado', 'CHECKOUT_PENDIENTE');
        $intentoCuota = $r->json('data.intento');
        $completadas[] = 'cs_test_sesion2';
        config(['stripe.webhook_secret' => 'secreto-de-prueba']);
        $evento = json_encode([
            'type' => 'checkout.session.completed', 'livemode' => false,
            'data' => ['object' => $sesiones['cs_test_sesion2']],
        ], JSON_THROW_ON_ERROR);
        $t = now()->timestamp;
        $firma = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$evento, 'secreto-de-prueba');
        $this->call('POST', '/api/pagos/stripe/webhook', [], [], [], ['HTTP_ACCEPT' => 'application/json'], $evento)->assertBadRequest();
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/api/pagos/stripe/webhook', [], [], [], [
                'HTTP_ACCEPT' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $firma,
            ], $evento)->assertOk();
        }
        $this->postJson('/api/pagos/checkout/'.$intentoCuota.'/verificar')->assertOk()
            ->assertJsonPath('data.cuota.estado', 'PAGADA')->assertJsonPath('data.transaccion.estado', 'PAGADO');
        $this->assertDatabaseCount('cuota_pago', 2);
        self::assertSame(1, DB::table('bitacora_auditoria')->where('accion', 'PAGO_EXITOSO')->count());
        self::assertSame(1, DB::table('bitacora_auditoria')->where('accion', 'PAGO_CUOTA')->count());
    }

    public function test_checkout_cancelado_libera_el_contado_solo_si_stripe_confirma_expiracion(): void
    {
        $this->como('4000001');
        $id = $this->postulacion();
        config(['stripe.mode' => 'stripe', 'stripe.secret' => 'sk_test_local', 'stripe.currency' => 'bob']);
        $datos = [];
        $expiraciones = 0;
        $creaciones = 0;
        Http::fake(function (StripeRequest $r) use (&$datos, &$expiraciones, &$creaciones) {
            if (str_ends_with($r->url(), '/expire')) {
                if (++$expiraciones === 1) {
                    throw new \Illuminate\Http\Client\ConnectionException('Expiración sin respuesta');
                }
                $datos['status'] = 'expired';
            } elseif ($r->method() === 'POST') {
                $payload = $r->data();
                $sesion = 'cs_test_contado'.++$creaciones;
                $datos = [
                    'id' => $sesion, 'livemode' => false, 'mode' => 'payment', 'status' => 'open',
                    'payment_status' => 'unpaid', 'metadata' => $payload['metadata'], 'currency' => 'bob',
                    'amount_total' => (int) $payload['line_items'][0]['price_data']['unit_amount'],
                    'url' => 'https://checkout.stripe.com/c/pay/'.$sesion,
                ];
            }

            return Http::response($datos);
        });
        $payload = ['postulacion_id' => $id, 'cod_plan' => 'PLAN-CONTADO'];
        $r = $this->postJson('/api/pagos/procesar', $payload, ['Idempotency-Key' => 'cancelar'])->assertOk();
        $verificar = '/api/pagos/checkout/'.$r->json('data.intento').'/verificar';
        $this->postJson($verificar, ['cancelar' => true])->assertConflict();
        $this->postJson('/api/pagos/procesar', $payload, ['Idempotency-Key' => 'nuevo'])->assertConflict();
        $this->postJson($verificar, ['cancelar' => true])->assertPaymentRequired();
        $this->postJson($verificar, ['cancelar' => true])->assertPaymentRequired();
        $this->assertDatabaseHas('postulacion', ['id' => $id, 'estado' => 'PENDIENTE_PAGO']);
        $this->assertDatabaseCount('cuota_pago', 0);
        self::assertSame(1, DB::table('bitacora_auditoria')->where('accion', 'PAGO_FALLIDO')->count());
        $this->postJson('/api/pagos/procesar', $payload, ['Idempotency-Key' => 'nuevo'])->assertOk()
            ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/c/pay/cs_test_contado2');
    }

    private function como(string $ci): self
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->withToken(Usuario::findOrFail($ci)->createToken('prueba')->plainTextToken);
    }

    private function tarjeta(string $ultimos = '4242', ?string $stripe = null): int
    {
        return $this->postJson('/api/pagos/metodos', ['tipo' => 'TARJETA_STRIPE', 'marca' => 'Visa',
            'ultimos_digitos' => $ultimos, 'stripe_payment_method_id' => $stripe])->assertCreated()->json('data.id');
    }

    private function postulacion(): int
    {
        DB::table('convocatoria')->insert(['cod_convocatoria' => 'FASE3-PAGO', 'titulo' => 'Pago de prueba',
            'tipo_auxiliatura' => 'DOCENCIA_ASIGNATURA', 'estado' => 'ABIERTA', 'plazas_totales' => 2,
            'fecha_inicio' => '2020-01-01', 'fecha_fin' => '2090-12-31', 'costo_inscripcion' => 50]);
        DB::table('oferta')->insert(['cod_convocatoria' => 'FASE3-PAGO', 'sigla_cargo' => 'INF513', 'plazas' => 1]);

        return DB::table('postulacion')->insertGetId(['cod_convocatoria' => 'FASE3-PAGO', 'sigla_cargo' => 'INF513', 'postulante_ci' => '4000001']);
    }

    private function inscribir(int $id, int $metodo, string $plan, ?string $clave = null)
    {
        return $this->postJson('/api/pagos/procesar', ['postulacion_id' => $id, 'cod_plan' => $plan, 'metodo_pago_id' => $metodo],
            $clave === null ? [] : ['Idempotency-Key' => $clave]);
    }

    private function intent(string $opaco, string $estado, int $recibido = 0): array
    {
        return ['id' => 'pi_test_una', 'status' => $estado, 'livemode' => false, 'currency' => 'usd',
            'amount' => 700, 'amount_received' => $recibido, 'metadata' => ['intento' => $opaco]];
    }

    private function viajeFin(): void
    {
        $this->travelBack();
    }
}
