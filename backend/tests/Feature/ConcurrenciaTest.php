<?php

namespace Tests\Feature;

use App\Services\EscriturasAcademicas;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrenciaTest extends TestCase
{
    use DatabaseMigrations;

    protected function afterRefreshingDatabase(): void
    {
        $this->seed();
    }

    public function test_limites_con_dos_conexiones_y_rollback(): void
    {
        $this->convocatoria();
        $servicio = new EscriturasAcademicas;
        $this->competir('oferta', fn () => $servicio->guardarOferta('PRUEBA-CONC', 'INF513', 2), true);
        $this->assertDatabaseMissing('oferta', ['cod_convocatoria' => 'PRUEBA-CONC', 'sigla_cargo' => 'INF312']);

        $servicio->guardarOferta('PRUEBA-CONC', 'INF513', 1);
        $this->competir('oferta', fn () => $servicio->guardarOferta('PRUEBA-CONC', 'INF513', 2), false);
        $this->assertDatabaseHas('oferta', ['cod_convocatoria' => 'PRUEBA-CONC', 'sigla_cargo' => 'INF312', 'plazas' => 1]);

        $this->competir('area', fn () => $servicio->guardarArea('PRUEBA-CONC', 'INF513', 'escrito', '60.00'), true);
        $this->assertDatabaseMissing('area_examen', ['cod_convocatoria' => 'PRUEBA-CONC', 'area' => 'practico']);

        $this->competir('postulacion', fn () => $servicio->crearPostulacion('PRUEBA-CONC', 'INF513', '4000001', 'PRESENCIAL'), true);
        self::assertSame(1, DB::table('postulacion')->where('cod_convocatoria', 'PRUEBA-CONC')->count());
    }

    public function test_notas_concurrentes_conservan_ambas_escrituras_y_version(): void
    {
        $this->convocatoria();
        $servicio = new EscriturasAcademicas;
        $servicio->guardarOferta('PRUEBA-CONC', 'INF513', 1);
        $id = $servicio->crearPostulacion('PRUEBA-CONC', 'INF513', '4000001', 'PRESENCIAL');
        DB::table('postulacion')->where('id', $id)->update(['estado' => 'HABILITADO']);

        $this->competir('nota', fn () => $servicio->recalcular($id, function ($db) use ($id): void {
            $db->table('merito')->insert([
                'postulacion_id' => $id, 'evaluador_ci' => '3000001', 'criterio' => 'Experiencia', 'puntaje' => 70,
            ]);
        }), true, $id);

        $this->assertDatabaseHas('postulacion', [
            'id' => $id, 'puntaje_meritos' => 70, 'puntaje_examen' => 90, 'puntaje_final' => 82, 'evaluacion_version' => 2,
        ]);
        $servicio->recalcular($id, function ($db) use ($id): void {
            $db->table('examen')->where('postulacion_id', $id)->update(['puntaje' => 50]);
        });
        $this->assertDatabaseHas('postulacion', ['id' => $id, 'puntaje_final' => 58, 'evaluacion_version' => 3]);
        $servicio->recalcular($id, function ($db) use ($id): void {
            $db->table('examen')->where('postulacion_id', $id)->delete();
        });
        $this->assertDatabaseHas('postulacion', ['id' => $id, 'puntaje_examen' => 0, 'puntaje_final' => 28, 'evaluacion_version' => 4]);
    }

    public function test_examen_ponderado_y_promedio_de_meritos(): void
    {
        $this->convocatoria();
        $servicio = new EscriturasAcademicas;
        $servicio->guardarOferta('PRUEBA-CONC', 'INF513', 1);
        $servicio->guardarArea('PRUEBA-CONC', 'INF513', 'escrito', '60.00');
        $servicio->guardarArea('PRUEBA-CONC', 'INF513', 'practico', '40.00');
        $id = $servicio->crearPostulacion('PRUEBA-CONC', 'INF513', '4000001', 'PRESENCIAL');
        DB::table('postulacion')->where('id', $id)->update(['estado' => 'HABILITADO']);
        $servicio->recalcular($id, function ($db) use ($id): void {
            $base = ['postulacion_id' => $id, 'evaluador_ci' => '3000001'];
            $db->table('merito')->insert([
                $base + ['criterio' => 'Experiencia', 'puntaje' => 60],
                $base + ['criterio' => 'Formación', 'puntaje' => 80],
            ]);
            $db->table('examen')->insert([
                $base + ['area' => 'ESCRITO', 'puntaje' => 90],
                $base + ['area' => 'practico', 'puntaje' => 50],
            ]);
        });
        $this->assertDatabaseHas('postulacion', [
            'id' => $id, 'puntaje_meritos' => 70, 'puntaje_examen' => 74, 'puntaje_final' => 72.4, 'evaluacion_version' => 4,
        ]);
    }

    public function test_registro_devuelve_422_si_otro_alta_confirma_la_misma_identidad(): void
    {
        $salida = $this->competir('registro', function (): void {
            DB::table('usuario')->insert([
                'ci' => '0007654', 'correo' => 'carrera@example.org', 'registro' => '0007654',
                'nombres' => 'Prueba', 'apellidos' => 'Concurrente', 'cod_rol' => 'POSTULANTE',
                'password' => password_hash('clave-demostracion', PASSWORD_BCRYPT, ['cost' => 4]),
            ]);
        }, true);
        self::assertSame([422, ['ci']], json_decode($salida, true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(1, DB::table('usuario')->where('ci', '0007654')->count());
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => '0007654']);
    }

    private function competir(string $caso, callable $primera, bool $confirmar, ?int $id = null): string
    {
        $argumentos = [PHP_BINARY, base_path('tests/Support/escritura-concurrente.php'), $caso];
        if ($id !== null) {
            $argumentos[] = (string) $id;
        }
        $segunda = new Process($argumentos, base_path(), ['APP_ENV' => 'testing', 'BCRYPT_ROUNDS' => '4']);
        $segunda->setTimeout(10);

        DB::beginTransaction();
        try {
            $primera();
            $segunda->start();
            $limite = microtime(true) + 2.5;
            do {
                // PostgreSQL mantiene una instantánea de estadísticas por transacción.
                DB::statement('SELECT pg_stat_clear_snapshot()');
                $bloqueada = DB::selectOne(
                    "SELECT EXISTS (SELECT 1 FROM pg_stat_activity WHERE application_name = ?
                        AND wait_event_type = 'Lock' AND cardinality(pg_blocking_pids(pid)) > 0) AS espera",
                    ['fase1_escritura_concurrente'],
                )->espera;
                if (!$bloqueada) {
                    usleep(25000);
                }
            } while (!$bloqueada && $segunda->isRunning() && microtime(true) < $limite);

            self::assertTrue($bloqueada, $segunda->getErrorOutput());
            $confirmar ? DB::commit() : DB::rollBack();
            self::assertSame(0, $segunda->wait(), $segunda->getErrorOutput());
            $salida = $segunda->getOutput();
            if ($caso !== 'registro') {
                $resultado = $confirmar && $caso !== 'nota' ? 'RECHAZADA_POR_TRIGGER' : 'CONFIRMADA';
                self::assertSame($resultado, $salida);
            }

            return $salida;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $segunda->stop();
        }
    }

    private function convocatoria(): void
    {
        DB::table('convocatoria')->insert([
            'cod_convocatoria' => 'PRUEBA-CONC', 'titulo' => 'Convocatoria para pruebas',
            'tipo_auxiliatura' => 'DOCENCIA_ASIGNATURA', 'estado' => 'ABIERTA',
            'plazas_totales' => 2, 'max_postulaciones' => 1, 'costo_inscripcion' => 0,
            'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31',
        ]);
    }
}
