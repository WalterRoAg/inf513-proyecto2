<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class Fase3ConcurrenciaTest extends TestCase
{
    use DatabaseMigrations;

    protected function afterRefreshingDatabase(): void
    {
        config(['stripe.mode' => 'simulated']);
        $this->seed();
    }

    protected function tearDown(): void
    {
        if (isset($this->app) && $this->app && getenv('FASE1_DB_DESECHABLE') === '1') {
            DB::table('intento_cobro')->delete();
        }
        parent::tearDown();
    }

    public function test_predeterminado_y_contado_se_serializan_en_dos_conexiones(): void
    {
        [$token, $metodo, $id] = $this->preparar();
        $otro = DB::table('metodo_pago')->insertGetId(['usuario_ci' => '4000001', 'tipo' => 'QR']);
        $r = $this->competir("PATCH", "/api/pagos/metodos/$otro/predeterminado", $token, [],
            fn () => $this->withToken($token)->patchJson("/api/pagos/metodos/$metodo/predeterminado")->assertOk());
        self::assertSame(200, $r['status']);
        $this->assertDatabaseHas('metodo_pago', ['id' => $otro, 'predeterminado' => true]);
        self::assertSame(1, DB::table('metodo_pago')->where('usuario_ci', '4000001')->where('predeterminado', true)->count());

        $datos = ['postulacion_id' => $id, 'cod_plan' => 'PLAN-CONTADO', 'metodo_pago_id' => $metodo];
        $r = $this->competir('POST', '/api/pagos/procesar', $token, $datos,
            fn () => $this->withToken($token)->postJson('/api/pagos/procesar', $datos)->assertOk());
        self::assertSame(200, $r['status']);
        $this->assertDatabaseCount('intento_cobro', 1);
        $this->assertDatabaseCount('pago_transaccion', 1);
        $this->assertDatabaseCount('cuota_pago', 1);
        self::assertSame(1, DB::table('bitacora_auditoria')->where('accion', 'PAGO_EXITOSO')->count());
    }

    public function test_ultima_cuota_y_vencimiento_concurrente(): void
    {
        [$token, $metodo, $id] = $this->preparar();
        DB::table('plan_pago')->insert(['cod_plan' => 'PLAN-TRES', 'nombre' => 'Tres cuotas', 'numero_cuotas' => 3]);
        $this->withToken($token)->postJson('/api/pagos/procesar', ['postulacion_id' => $id, 'cod_plan' => 'PLAN-TRES',
            'metodo_pago_id' => $metodo])->assertOk()->assertJsonPath('data.cuotas.2.monto', '16.66');
        $cuotas = DB::table('cuota_pago')->orderBy('numero_cuota')->pluck('id');
        DB::table('cuota_pago')->where('id', $cuotas[1])->update(['fecha_vencimiento' => '2020-01-01']);
        $datos = ['metodo_pago_id' => $metodo];
        $pago = fn (int $i) => $this->postJson('/api/pagos/cuotas/'.$cuotas[$i].'/pagar', $datos)->assertOk();
        $r = $this->competir('POST', '/api/pagos/cuotas/'.$cuotas[2].'/pagar', $token, $datos, fn () => $pago(1));
        self::assertSame(200, $r['status']);
        self::assertSame('PAGADO', $r['respuesta']['data']['transaccion']['estado']);
        $this->assertDatabaseHas('cuota_pago', ['id' => $cuotas[1], 'estado' => 'PAGADA']);
        $this->assertDatabaseCount('intento_cobro', 3);
        self::assertSame(2, DB::table('bitacora_auditoria')->where('accion', 'PAGO_CUOTA')->count());
    }

    public function test_habilitacion_espera_la_transicion_de_inscripcion(): void
    {
        [$token, $metodo, $id] = $this->preparar();
        $evaluador = Usuario::findOrFail('3000001')->createToken('prueba')->plainTextToken;
        DB::table('asignacion_evaluador')->insert(['postulacion_id' => $id, 'evaluador_ci' => '3000001', 'tipo' => 'REQUISITOS']);
        $r = $this->competir('PATCH', "/api/evaluacion/postulaciones/$id/habilitar", $evaluador, ['estado' => 'APROBADO'],
            fn () => $this->withToken($token)->postJson('/api/pagos/procesar', [
                'postulacion_id' => $id, 'cod_plan' => 'PLAN-CONTADO', 'metodo_pago_id' => $metodo,
            ])->assertOk());
        self::assertSame(409, $r['status']);
        self::assertSame('La postulación tiene requisitos pendientes o incumplidos.', $r['respuesta']['mensaje']);
        $this->assertDatabaseHas('postulacion', ['id' => $id, 'estado' => 'REGISTRADA']);
    }

    public function test_misma_cuota_repite_resultado_y_dashboard_conserva_instantanea(): void
    {
        [$token, $metodo, $id] = $this->preparar();
        $alta = $this->withToken($token)->postJson('/api/pagos/procesar', [
            'postulacion_id' => $id, 'cod_plan' => 'PLAN-2-CUOTAS', 'metodo_pago_id' => $metodo,
        ])->assertOk();
        $cuota = $alta->json('data.cuotas.1.id');
        $ruta = "/api/pagos/cuotas/$cuota/pagar";
        $datos = ['metodo_pago_id' => $metodo];
        $r = $this->competir('POST', $ruta, $token, $datos, fn () => $this->postJson($ruta, $datos)->assertOk());
        self::assertSame(200, $r['status']);
        self::assertSame('PAGADO', $r['respuesta']['data']['transaccion']['estado']);
        self::assertSame(1, DB::table('intento_cobro')->where('cuota_id', $cuota)->count());
        self::assertSame(1, DB::table('bitacora_auditoria')->where('accion', 'PAGO_CUOTA')->count());

        $decano = Usuario::findOrFail('2000001')->createToken('prueba')->plainTextToken;
        $r = $this->competir('GET', '/api/dashboard/estadisticas', $decano, [], function () {
            DB::statement('LOCK TABLE convocatoria IN ACCESS EXCLUSIVE MODE');
            DB::table('pago_transaccion')->insert([
                'usuario_ci' => '4000001', 'cod_plan' => 'PLAN-CONTADO', 'estado' => 'PAGADO', 'monto_total' => 100,
            ]);
        });
        self::assertSame(200, $r['status']);
        self::assertEquals(50, $r['respuesta']['data']['kpis']['recaudacion_total_bob']);
        self::assertSame(2, DB::table('pago_transaccion')->where('estado', 'PAGADO')->count());
    }

    public function test_consulta_y_vencimiento_no_revierten_cuota_confirmada_concurrentemente(): void
    {
        [$token, $metodo, $id] = $this->preparar();
        $alta = $this->withToken($token)->postJson('/api/pagos/procesar', [
            'postulacion_id' => $id, 'cod_plan' => 'PLAN-2-CUOTAS', 'metodo_pago_id' => $metodo,
        ])->assertOk();
        $pago = $alta->json('data.transaccion.id');
        $cuota = $alta->json('data.cuotas.1.id');
        DB::table('cuota_pago')->where('id', $cuota)->update(['fecha_vencimiento' => '2020-01-01']);
        $r = $this->competir('GET', "/api/pagos/transacciones/$pago/comprobante", $token, [],
            fn () => $this->postJson("/api/pagos/cuotas/$cuota/pagar", ['metodo_pago_id' => $metodo])->assertOk());
        self::assertSame(200, $r['status']);
        self::assertSame('PAGADO', $r['respuesta']['data']['estado']);
        self::assertSame('PAGADA', $r['respuesta']['data']['cuotas'][1]['estado']);
        $this->assertDatabaseHas('cuota_pago', ['id' => $cuota, 'estado' => 'PAGADA']);
    }

    private function preparar(): array
    {
        $token = Usuario::findOrFail('4000001')->createToken('prueba')->plainTextToken;
        $metodo = DB::table('metodo_pago')->insertGetId(['usuario_ci' => '4000001', 'tipo' => 'TARJETA_STRIPE',
            'marca' => 'Visa', 'ultimos_digitos' => '4242']);
        $id = DB::table('postulacion')->insertGetId(['cod_convocatoria' => 'CONV-01-2026-DOC',
            'sigla_cargo' => 'INF513', 'postulante_ci' => '4000001']);

        return [$token, $metodo, $id];
    }

    private function competir(string $metodo, string $ruta, string $token, array $datos, callable $primera): array
    {
        $proceso = new Process([PHP_BINARY, base_path('tests/Support/peticion-fase2.php')], base_path(), ['STRIPE_MODE' => 'simulated']);
        $proceso->setTimeout(10);
        $proceso->setInput(json_encode(compact('ruta', 'metodo', 'token', 'datos'), JSON_THROW_ON_ERROR));
        DB::beginTransaction();
        try {
            $primera();
            $proceso->start();
            $limite = microtime(true) + 2.5;
            do {
                DB::statement('SELECT pg_stat_clear_snapshot()');
                $espera = DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_stat_activity WHERE application_name = 'fase2_peticion_concurrente'
                    AND wait_event_type = 'Lock' AND cardinality(pg_blocking_pids(pid)) > 0) AS espera")->espera;
                if (!$espera) {
                    usleep(25000);
                }
            } while (!$espera && $proceso->isRunning() && microtime(true) < $limite);
            self::assertTrue($espera, 'No se observó espera de la segunda conexión.');
            DB::commit();
            self::assertSame(0, $proceso->wait());

            return json_decode($proceso->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $proceso->stop();
        }
    }
}
