<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class Fase2ConcurrenciaTest extends TestCase
{
    use DatabaseMigrations;

    protected function afterRefreshingDatabase(): void
    {
        Storage::fake('public');
        $this->seed();
    }

    public function test_alta_concurrente_traduce_unicidad_a_422(): void
    {
        $token = $this->token('2000001');
        $datos = ['ci' => '0009423', 'nombres' => 'Prueba', 'apellidos' => 'Concurrencia',
            'correo' => 'fase2-race@example.org', 'cod_rol' => 'POSTULANTE', 'password' => 'clave-prueba'];
        $r = $this->competir('/api/usuarios', 'POST', $token, $datos, function () use ($datos) {
            DB::table('usuario')->insert($datos);
        });
        self::assertSame(422, $r['status']);
        self::assertArrayHasKey('ci', $r['respuesta']['errors']);
        self::assertSame(1, DB::table('usuario')->where('ci', '0009423')->count());
    }

    public function test_cupo_pesos_y_maximo_serializados_en_api(): void
    {
        $this->convocatoria(2, 1);
        $decano = $this->token('2000001');
        $postulante = $this->token('4000001');
        $r = $this->competir('/api/convocatorias/FASE2-RACE/ofertas', 'POST', $decano, ['sigla_cargo' => 'INF312', 'plazas' => 1], function () {
            $this->bloquearConvocatoria();
            $this->oferta('INF513', 2);
        });
        self::assertSame(409, $r['status']);
        $this->assertDatabaseMissing('oferta', ['cod_convocatoria' => 'FASE2-RACE', 'sigla_cargo' => 'INF312']);
        DB::table('oferta')->where('cod_convocatoria', 'FASE2-RACE')->update(['plazas' => 1]);
        $this->oferta('INF312', 1);
        $r = $this->competir('/api/convocatorias/FASE2-RACE/ofertas/INF513/areas', 'POST', $decano, ['area' => 'practico', 'peso' => 60], function () {
            $this->bloquearOferta();
            DB::table('area_examen')->insert(['cod_convocatoria' => 'FASE2-RACE', 'sigla_cargo' => 'INF513', 'area' => 'escrito', 'peso' => 60]);
        });
        self::assertSame(409, $r['status']);
        $r = $this->competir('/api/postulaciones', 'POST', $postulante, [
            'cod_convocatoria' => 'FASE2-RACE', 'sigla_cargo' => 'INF312',
            'modalidad' => 'PRESENCIAL', 'descripcion_expediente' => 'PDF de prueba',
        ], function () {
            $this->bloquearConvocatoria();
            $this->postulacion('4000001', estado: 'REGISTRADA');
        }, pdf: true);
        self::assertSame(409, $r['status']);
        self::assertSame(1, DB::table('postulacion')->where('cod_convocatoria', 'FASE2-RACE')->count());
        $this->assertDatabaseCount('expediente', 0);
    }

    public function test_normativa_usa_version_confirmada_y_visitas_no_pierden_incrementos(): void
    {
        $decano = $this->token('2000001');
        $raiz = Storage::disk('public')->path('');
        $r = $this->competir('/api/documentos/RES-021-2023/actualizar', 'POST', $decano,
            ['titulo' => 'Actualización concurrente'], function () use ($decano) {
                $archivo = UploadedFile::fake()->createWithContent('primero.pdf',
                    file_get_contents(database_path('seeders/fixtures/RES-021-2023.pdf')));
                $this->withToken($decano)->post('/api/documentos/RES-021-2023/actualizar', [
                    'archivo' => $archivo,
                ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.version', 2);
            }, pdf: true, disco: $raiz);
        self::assertSame(200, $r['status']);
        self::assertSame(3, $r['respuesta']['data']['version']);
        Storage::disk('public')->assertExists('normativa/RES-021-2023_v2.pdf');
        Storage::disk('public')->assertExists('normativa/RES-021-2023_v3.pdf');
        $r = $this->competir('/api/visitas/registrar', 'POST', null, ['ruta' => '/concurrente'], function () {
            $this->flushHeaders();
            $this->postJson('/api/visitas/registrar', ['ruta' => '/concurrente'])->assertOk()->assertJsonPath('data.contador', 1);
        });
        self::assertSame(200, $r['status']);
        self::assertSame(2, $r['respuesta']['data']['contador']);
        $this->assertDatabaseHas('visita_pagina', ['ruta' => '/concurrente', 'contador' => 2]);
    }

    public function test_calificacion_y_adjudicacion_releen_estado_bajo_bloqueo(): void
    {
        $this->convocatoria(1);
        $this->oferta('INF513', 1);
        $a = $this->postulacion('4000001');
        $extra = $this->crearPostulante();
        $b = $this->postulacion($extra);
        $decano = $this->token('2000001');

        $r = $this->competir('/api/evaluacion/examenes', 'POST', $decano, ['postulacion_id' => $a, 'area' => 'general', 'puntaje' => 90], function () use ($a) {
            $this->bloquearOferta();
            DB::table('merito')->insert(['postulacion_id' => $a, 'evaluador_ci' => '2000001', 'criterio' => 'Experiencia', 'puntaje' => 80]);
        });
        self::assertSame(201, $r['status']);
        $this->assertDatabaseHas('postulacion', ['id' => $a, 'puntaje_final' => 86, 'evaluacion_version' => 2]);
        $this->notas($b, 80, 90);
        $r = $this->competir('/api/ranking/desempate', 'POST', $decano, [
            'cod_convocatoria' => 'FASE2-RACE', 'sigla_cargo' => 'INF513',
            'postulaciones_ordenadas' => [$a, $b], 'notas_examen' => [81, 80], 'justificacion' => 'Acta de desempate de prueba.',
        ], function () use ($a, $decano) {
            $this->withToken($decano)->postJson('/api/evaluacion/examenes', ['postulacion_id' => $a, 'area' => 'general', 'puntaje' => 100])
                ->assertCreated();
        });
        self::assertSame(409, $r['status']);
        $this->assertDatabaseCount('desempate', 0);

        $r = $this->competir('/api/ranking/adjudicar', 'POST', $decano, ['postulacion_id' => $b, 'asignar' => true], function () use ($a) {
            $this->bloquearOferta();
            DB::table('postulacion')->where('id', $a)->update(['estado' => 'GANADOR', 'plaza_asignada' => true]);
        });
        self::assertSame(409, $r['status']);
        self::assertSame(1, DB::table('postulacion')->where('plaza_asignada', true)->count());
    }

    public function test_habilitacion_ve_el_ultimo_requisito_confirmado(): void
    {
        $this->convocatoria(1);
        $this->oferta('INF513', 1);
        $id = $this->postulacion('4000001', 'REGISTRADA');
        $decano = $this->token('2000001');
        $evaluador = $this->token('3000001');
        DB::table('convocatoria')->where('cod_convocatoria', 'FASE2-RACE')->update(['ppa_minimo' => 60, 'semestre_minimo' => 3]);
        DB::table('asignacion_evaluador')->insert(['postulacion_id' => $id, 'evaluador_ci' => '3000001', 'tipo' => 'REQUISITOS']);
        $datos = ['postulacion_id' => $id, 'requisito' => 'DOCUMENTACION', 'cumple' => true, 'observacion' => 'Expediente verificado.'];
        foreach (array_keys(\App\Services\NormativaAcademica::REQUISITOS) as $codigo) {
            $this->withToken($decano)->postJson('/api/evaluacion/requisitos', ['requisito' => $codigo,
                'valor_verificado' => ['PPA' => 75.50, 'ANTIGUEDAD' => 4][$codigo] ?? null] + $datos)->assertCreated();
        }
        $r = $this->competir('/api/evaluacion/postulaciones/'.$id.'/habilitar', 'PATCH', $evaluador, ['estado' => 'APROBADO'],
            function () use ($datos) {
                $this->postJson('/api/evaluacion/requisitos', ['cumple' => false] + $datos)->assertCreated();
            });
        self::assertSame(409, $r['status']);
        $this->assertDatabaseHas('postulacion', ['id' => $id, 'estado' => 'REGISTRADA']);
    }

    public function test_dashboard_usa_instantanea_y_busqueda_aplica_asignacion_confirmada(): void
    {
        $this->convocatoria(1);
        $this->oferta('INF513', 1);
        $id = $this->postulacion('4000001');
        $decano = $this->token('2000001');
        $evaluador = $this->token('3000001');
        $r = $this->competir('/api/dashboard/estadisticas', 'GET', $decano, [], function () use ($id) {
            DB::statement('LOCK TABLE convocatoria IN ACCESS EXCLUSIVE MODE');
            DB::table('postulacion')->where('id', $id)->update(['estado' => 'INHABILITADO']);
        });
        self::assertSame(200, $r['status']);
        self::assertSame(1, $r['respuesta']['data']['habilitacion']['habilitados']);
        self::assertSame(0, $r['respuesta']['data']['habilitacion']['inhabilitados']);
        $r = $this->competir('/api/busqueda?q=INF513', 'GET', $evaluador, [], function () use ($id) {
            DB::statement('LOCK TABLE convocatoria IN ACCESS EXCLUSIVE MODE');
            DB::table('asignacion_evaluador')->insert(['postulacion_id' => $id, 'evaluador_ci' => '3000001', 'tipo' => 'MERITOS']);
        });
        self::assertSame(200, $r['status']);
        self::assertSame([$id], array_column($r['respuesta']['data']['postulaciones'], 'id'));
    }

    private function competir(string $ruta, string $metodo, ?string $token, array $datos, callable $primera,
        bool $pdf = false, ?string $disco = null, bool $confirmar = true): array
    {
        $proceso = new Process([PHP_BINARY, base_path('tests/Support/peticion-fase2.php')], base_path());
        $proceso->setTimeout(10);
        $proceso->setInput(json_encode(compact('ruta', 'metodo', 'token', 'datos', 'pdf', 'disco'), JSON_THROW_ON_ERROR));
        DB::beginTransaction();
        try {
            $primera();
            $proceso->start();
            $limite = microtime(true) + 2.5;
            do {
                DB::statement('SELECT pg_stat_clear_snapshot()');
                $espera = DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_stat_activity
                    WHERE application_name = 'fase2_peticion_concurrente'
                    AND wait_event_type = 'Lock' AND cardinality(pg_blocking_pids(pid)) > 0) AS espera")->espera;
                if (!$espera) {
                    usleep(25000);
                }
            } while (!$espera && $proceso->isRunning() && microtime(true) < $limite);
            self::assertTrue($espera, 'La segunda conexión no esperó al bloqueo esperado.');
            $confirmar ? DB::commit() : DB::rollBack();
            self::assertSame(0, $proceso->wait(), $proceso->getErrorOutput());

            return json_decode($proceso->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $proceso->stop();
        }
    }

    private function token(string $ci): string
    {
        return Usuario::findOrFail($ci)->createToken('prueba')->plainTextToken;
    }

    private function convocatoria(int $plazas, int $maximo = 4): void
    {
        DB::table('convocatoria')->insert(['cod_convocatoria' => 'FASE2-RACE', 'titulo' => 'Prueba concurrente',
            'tipo_auxiliatura' => 'DOCENCIA_ASIGNATURA', 'estado' => 'ABIERTA', 'plazas_totales' => $plazas,
            'max_postulaciones' => $maximo, 'costo_inscripcion' => 0, 'fecha_inicio' => '2020-01-01', 'fecha_fin' => '2090-12-31']);
    }

    private function oferta(string $sigla, int $plazas): void
    {
        DB::table('oferta')->insert(['cod_convocatoria' => 'FASE2-RACE', 'sigla_cargo' => $sigla, 'plazas' => $plazas]);
    }

    private function bloquearConvocatoria(): void
    {
        DB::table('convocatoria')->where('cod_convocatoria', 'FASE2-RACE')->lockForUpdate()->firstOrFail();
    }

    private function bloquearOferta(): void
    {
        DB::table('oferta')->where(['cod_convocatoria' => 'FASE2-RACE', 'sigla_cargo' => 'INF513'])->lockForUpdate()->firstOrFail();
    }

    private function postulacion(string $ci, string $estado = 'HABILITADO'): int
    {
        return DB::table('postulacion')->insertGetId([
            'cod_convocatoria' => 'FASE2-RACE', 'sigla_cargo' => 'INF513', 'postulante_ci' => $ci, 'estado' => $estado,
        ]);
    }

    private function notas(int $id, int $merito, int $examen): void
    {
        $base = ['postulacion_id' => $id, 'evaluador_ci' => '2000001'];
        DB::table('merito')->insert($base + ['criterio' => 'Experiencia', 'puntaje' => $merito]);
        DB::table('examen')->insert($base + ['area' => 'general', 'puntaje' => $examen]);
    }

    private function crearPostulante(): string
    {
        $ci = '9009502';
        DB::table('usuario')->insert(['ci' => $ci, 'nombres' => 'Prueba', 'apellidos' => 'Concurrencia',
            'correo' => 'segundo@example.org', 'password' => 'irrelevante', 'cod_rol' => 'POSTULANTE']);

        return $ci;
    }
}
