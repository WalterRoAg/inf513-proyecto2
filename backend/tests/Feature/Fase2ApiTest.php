<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Fase2ApiTest extends TestCase
{
    use DatabaseMigrations;

    protected function afterRefreshingDatabase(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed();
    }

    protected function tearDown(): void
    {
        if ($this->app && getenv('FASE1_DB_DESECHABLE') === '1') {
            DB::table('desempate')->delete();
            DB::table('postulacion')->update(['decision_evaluacion' => null]);
        }
        parent::tearDown();
    }

    public function test_usuario_mantiene_ci_y_mensajes_y_permiso(): void
    {
        $datos = [
            'ci' => '0008201', 'nombres' => 'María', 'apellidos' => 'Pérez',
            'correo' => 'fase2@example.org', 'password' => 'prueba-ci-seguro',
            'cod_rol' => 'POSTULANTE',
        ];
        $this->getJson('/api/usuarios')->assertUnauthorized();
        $this->como('postulante')->postJson('/api/usuarios', $datos)->assertForbidden();
        $this->como('decano')->postJson('/api/usuarios', $datos)->assertCreated()
            ->assertJsonPath('data.ci', '0008201')->assertJsonMissingPath('data.password');
        $this->postJson('/api/usuarios', $datos)->assertUnprocessable()
            ->assertJsonValidationErrors(['ci', 'correo']);
        $this->postJson('/api/usuarios', ['ci' => 'ABC'] + $datos)->assertUnprocessable()->assertJsonValidationErrors('ci');
        $this->getJson('/api/usuarios?rol=POSTULANTE&q=0008201')->assertOk()->assertJsonCount(1, 'data');
        $edicion = array_diff_key($datos, array_flip(['ci', 'password']));
        $passwordOriginal = DB::table('usuario')->where('ci', '0008201')->value('password');
        $this->putJson('/api/usuarios/0008201', $edicion + ['registro' => '172091', 'telefono' => '70000000'])
            ->assertOk()->assertJsonPath('data.telefono', '70000000');
        $this->putJson('/api/usuarios/0008201', $edicion + ['registro' => null, 'telefono' => null])->assertOk()
            ->assertJsonPath('data.registro', null)->assertJsonPath('data.telefono', null);
        $this->putJson('/api/usuarios/0008201', array_replace($edicion, ['correo' => 'admin@ficct.uagrm.edu.bo']))
            ->assertUnprocessable()->assertJsonValidationErrors('correo');
        $this->assertDatabaseHas('usuario', ['ci' => '0008201', 'password' => $passwordOriginal, 'correo' => 'fase2@example.org']);
        $this->patchJson('/api/usuarios/2000001/estado', ['activo' => false])->assertConflict();
        $this->putJson('/api/usuarios/2000001', [
            'nombres' => 'Carlos', 'apellidos' => 'Mendoza', 'correo' => 'decano@ficct.uagrm.edu.bo',
            'cod_rol' => 'DECANO', 'activo' => false,
        ])->assertConflict();
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'USUARIO_GUARDADO', 'usuario_ci' => '2000001']);
        $this->como('evaluador');
        DB::table('usuario')->where('ci', '3000001')->update(['activo' => false]);
        $this->getJson('/api/menu')->assertForbidden();
    }

    public function test_catalogo_publico_vigencia_ofertas_y_areas(): void
    {
        $this->convocatoria('FASE2-VIGENTE', 2);
        $this->convocatoria('FASE2-VENCIDA', 2, vencida: true);
        $this->getJson('/api/convocatorias?gestion=2090')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cod_convocatoria', 'FASE2-VIGENTE')->assertJsonMissingPath('data.0.postulaciones_count');
        $this->getJson('/api/convocatorias/FASE2-VENCIDA')->assertNotFound();
        $this->getJson('/api/cargos')->assertUnauthorized();
        $this->como('decano')->getJson('/api/convocatorias?gestion=2090')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson('/api/cargos', ['sigla' => ' lab-xx ', 'nombre' => 'Laboratorio', 'carrera_area' => 'FICCT', 'tipo_cargo' => 'LABORATORIO'])
            ->assertCreated()->assertJsonPath('data.sigla', 'LAB-XX');
        $this->putJson('/api/cargos/LAB-XX', ['activo' => false])->assertOk()->assertJsonPath('data.activo', false);
        $this->postJson('/api/convocatorias/FASE2-VIGENTE/ofertas', ['sigla_cargo' => 'LAB-XX', 'plazas' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('sigla_cargo');
        $this->postJson('/api/convocatorias/FASE2-VIGENTE/ofertas', ['sigla_cargo' => 'INF513', 'plazas' => 2])->assertOk();
        $this->putJson('/api/cargos/INF513', ['tipo_cargo' => 'LABORATORIO'])->assertConflict();
        $this->putJson('/api/convocatorias/FASE2-VIGENTE', [
            'titulo' => 'Cambio de tipo', 'tipo_auxiliatura' => 'LABORATORIO_SERVICIO',
            'fecha_inicio' => '2020-01-01', 'fecha_fin' => '2090-12-31', 'plazas_totales' => 2, 'costo_inscripcion' => 0,
        ])->assertConflict();
        $this->postJson('/api/convocatorias/FASE2-VIGENTE/ofertas', ['sigla_cargo' => 'INF312', 'plazas' => 1])->assertConflict();
        $areas = '/api/convocatorias/FASE2-VIGENTE/ofertas/INF513/areas';
        $this->postJson($areas, ['area' => ' ESCRITO ', 'peso' => 60])->assertOk()->assertJsonPath('data.area', 'escrito');
        $this->postJson($areas, ['area' => 'practico', 'peso' => 41])->assertConflict();
        $this->deleteJson($areas.'/escrito')->assertOk();
        $this->deleteJson('/api/convocatorias/FASE2-VIGENTE/ofertas/INF513')->assertOk();
    }

    public function test_normativa_publica_activa_y_versionada(): void
    {
        $ruta = '/api/documentos/RES-021-2023';
        $this->get('/api/documentos/RES-021-2023/descargar')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->como('postulante')->get($ruta.'/descargar')->assertOk();
        $this->post($ruta.'/actualizar', ['titulo' => 'Cambio indebido'], ['Accept' => 'application/json'])->assertForbidden();
        $archivo = $this->pdf();
        $hash = hash_file('sha256', $archivo->getPathname());
        $this->como('decano')->post($ruta.'/actualizar', ['titulo' => 'Resolución actualizada', 'archivo' => $archivo], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.sha256', $hash);
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'DOCUMENTO_VERSIONADO', 'usuario_ci' => '2000001']);
        Storage::disk('public')->assertExists('normativa/RES-021-2023_v2.pdf');
        DB::table('documento_normativo')->where('cod_documento', 'RES-021-2023')->update(['activo' => false]);
        $this->get($ruta.'/descargar')->assertNotFound();
        $this->getJson('/api/documentos')->assertJsonCount(2, 'data');
        $this->get('/storage/normativa/RES-021-2023_v2.pdf')->assertNotFound();
    }

    public function test_postulacion_pdf_privado_sha256_limites_y_permisos(): void
    {
        $this->convocatoria('FASE2-PAGO', 7, costo: 50, maximo: 4);
        $this->convocatoria('FASE2-GRATIS', 1);
        $this->convocatoria('FASE2-VENCIDA', 1, vencida: true);
        foreach (['INF513', 'INF312', 'INF220', 'INF110', 'INF120'] as $cargo) {
            $this->oferta('FASE2-PAGO', $cargo, 1);
        }
        $this->oferta('FASE2-GRATIS', 'INF513', 1);
        $this->oferta('FASE2-VENCIDA', 'INF513', 1);

        $this->como('postulante');
        $this->postular('FASE2-VENCIDA')->assertConflict();
        $alta = $this->postular('FASE2-PAGO')->assertCreated()->assertJsonPath('data.postulacion.estado', 'PENDIENTE_PAGO');
        $this->postular('FASE2-GRATIS')->assertCreated()->assertJsonPath('data.postulacion.estado', 'REGISTRADA');
        foreach (['INF312', 'INF220', 'INF110'] as $cargo) {
            $this->postular('FASE2-PAGO', $cargo)->assertCreated();
        }
        $this->postular('FASE2-PAGO', 'INF120', 'VIRTUAL')->assertConflict();
        $this->postular('FASE2-PAGO')->assertUnprocessable()->assertJsonValidationErrors('sigla_cargo');
        $id = $alta->json('data.postulacion.id');
        $pdfId = $alta->json('data.expediente.id');
        $url = '/api/expedientes/'.$pdfId.'/descargar';
        $binario = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertSame($alta->json('data.expediente.sha256'), hash('sha256', $binario->getContent() ?: ''));

        $this->como('evaluador')->getJson('/api/postulaciones/'.$id)->assertForbidden();
        $this->get($url)->assertForbidden();
        DB::table('asignacion_evaluador')->insert([
            ['postulacion_id' => $id, 'evaluador_ci' => '3000001', 'tipo' => 'MERITOS'],
            ['postulacion_id' => $id, 'evaluador_ci' => '3000001', 'tipo' => 'REQUISITOS'],
        ]);
        $this->getJson('/api/postulaciones')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/postulaciones/'.$id)->assertOk()->assertJsonMissingPath('data.expedientes.0.ruta_archivo');
        $this->get($url)->assertOk();
        $this->como('decano')->get($url)->assertOk();
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'ACCESO_DENEGADO', 'usuario_ci' => '3000001']);
        $ruta = DB::table('expediente')->where('id', $pdfId)->value('ruta_archivo');
        Storage::disk('local')->put($ruta, 'alterado');
        $this->get($url)->assertConflict();
        Storage::disk('local')->delete($ruta);
        $this->get($url)->assertNotFound();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertUnauthorized();
    }

    public function test_cierre_boliviano_y_pdf_normativo_de_mas_de_18_mib(): void
    {
        $this->convocatoria('FASE2-HORA', 1);
        $this->oferta('FASE2-HORA', 'INF513', 1);
        DB::table('convocatoria')->where('cod_convocatoria', 'FASE2-HORA')
            ->update(['fecha_fin' => '2026-11-27', 'hora_cierre' => '15:30']);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-27 15:29:59', 'America/La_Paz'));
        $this->getJson('/api/convocatorias/FASE2-HORA')->assertOk();
        $this->travel(1)->seconds();
        $this->getJson('/api/convocatorias/FASE2-HORA')->assertNotFound();
        $this->como('postulante')->postular('FASE2-HORA')->assertConflict();

        $this->como('decano');
        $contenido = "%PDF-1.4\n".str_repeat(' ', 19 * 1024 * 1024)."\n%%EOF\n";
        $ruta = '/api/documentos/RES-021-2023';
        $this->post($ruta.'/actualizar', ['archivo' => UploadedFile::fake()->createWithContent('resolucion.pdf', $contenido)],
            ['Accept' => 'application/json'])->assertOk();
        $this->assertDatabaseHas('documento_normativo', ['cod_documento' => 'RES-021-2023', 'sha256' => hash('sha256', $contenido)]);
        $this->get($ruta.'/descargar')->assertOk();
        $version = $this->postJson($ruta.'/actualizar', ['titulo' => 'Resolución con título corregido'])
            ->assertOk()->assertJsonPath('data.sha256', hash('sha256', $contenido))->json('data.version');
        $archivo = DB::table('documento_normativo')->where('cod_documento', 'RES-021-2023')->value('ruta_archivo');
        Storage::disk('public')->put($archivo, '%PDF-1.4 alterado');
        $this->postJson($ruta.'/actualizar', ['titulo' => 'Intento con archivo alterado'])->assertConflict();
        $this->assertDatabaseHas('documento_normativo', ['cod_documento' => 'RES-021-2023', 'version' => $version,
            'titulo' => 'Resolución con título corregido']);
    }

    public function test_evaluacion_ranking_desempate_y_adjudicacion_integrados(): void
    {
        $this->convocatoria('FASE2-RANKING', 1);
        DB::table('convocatoria')->where('cod_convocatoria', 'FASE2-RANKING')->update([
            'baremo_meritos' => '{"PPA":60,"MATERIA":40}', 'ppa_minimo' => 60, 'semestre_minimo' => 3,
        ]);
        $this->oferta('FASE2-RANKING', 'INF513', 1);
        $segundoCi = $this->usuarioExtra();
        $primero = $this->postulacion('FASE2-RANKING', '4000001', 'PENDIENTE_PAGO');
        $segundo = $this->postulacion('FASE2-RANKING', $segundoCi);
        $this->como('decano')->postJson('/api/evaluacion/asignar', [
            'postulacion_id' => $primero, 'evaluador_ci' => '3000001', 'tipo' => 'REQUISITOS',
        ])->assertCreated();
        $requisito = ['requisito' => 'DOCUMENTACION', 'cumple' => true, 'observacion' => 'Expediente verificado.'];
        $this->postJson('/api/evaluacion/requisitos', ['postulacion_id' => $primero] + $requisito)->assertConflict();
        $this->patchJson('/api/evaluacion/postulaciones/'.$primero.'/habilitar', ['estado' => 'APROBADO'])->assertForbidden();
        DB::table('postulacion')->where('id', $primero)->update(['estado' => 'REGISTRADA']);
        foreach ([$primero, $segundo] as $id) {
            $ruta = '/api/evaluacion/postulaciones/'.$id.'/habilitar';
            $this->como('evaluador')->patchJson($ruta, ['estado' => 'APROBADO'])->assertStatus($id === $primero ? 409 : 403);
            if ($id === $segundo) {
                $this->como('decano')->postJson('/api/evaluacion/asignar', [
                    'postulacion_id' => $id, 'evaluador_ci' => '3000001', 'tipo' => 'REQUISITOS',
                ])->assertCreated();
            }
            $this->como('evaluador')->postJson('/api/evaluacion/requisitos', ['postulacion_id' => $id] + $requisito)->assertCreated();
            $this->patchJson($ruta, ['estado' => 'APROBADO'])->assertConflict();
            $this->patchJson($ruta, ['estado' => 'RECHAZADO'])->assertUnprocessable()->assertJsonValidationErrors('observacion');
            $this->patchJson($ruta, ['estado' => 'RECHAZADO', 'observacion' => 'Documentación pendiente.'])->assertOk()
                ->assertJsonPath('data.estado', 'INHABILITADO');
            if ($id === $primero) {
                $this->como('postulante')->getJson('/api/postulaciones/'.$id)->assertOk()
                    ->assertJsonPath('data.observacion', 'Documentación pendiente.');
                $this->como('evaluador');
            }
            foreach (array_keys(\App\Services\NormativaAcademica::REQUISITOS) as $codigo) {
                $this->postJson('/api/evaluacion/requisitos', ['postulacion_id' => $id, 'requisito' => $codigo,
                    'valor_verificado' => ['PPA' => 75.50, 'ANTIGUEDAD' => 4][$codigo] ?? null] + $requisito)->assertCreated();
            }
            $this->patchJson($ruta, ['estado' => 'APROBADO'])->assertOk()->assertJsonPath('data.decision_evaluacion', 'APROBADO');
            $this->como('decano')->postJson('/api/evaluacion/meritos', [
                'postulacion_id' => $id, 'criterio' => 'PPA', 'puntaje' => $id === $primero ? 90 : 85,
            ])->assertCreated();
            $this->postJson('/api/evaluacion/meritos', ['postulacion_id' => $id, 'criterio' => 'MATERIA', 'puntaje' => 65])->assertCreated();
            $resultado = $this->postJson('/api/evaluacion/examenes', [
                'postulacion_id' => $id, 'area' => 'general', 'puntaje' => $id === $primero ? 90 : 92,
            ])->assertCreated();
            self::assertEquals(86, $resultado->json('data.puntaje_final'));
            self::assertEquals(5, $resultado->json('data.evaluacion_version'));
        }
        $ranking = '/api/ranking/FASE2-RANKING';
        $this->como('admin');
        $this->getJson($ranking)->assertOk()->assertJsonPath('data.0.empate_estado', 'EMPATE_PENDIENTE');
        $this->postJson('/api/ranking/adjudicar', ['postulacion_id' => $primero, 'asignar' => true])->assertConflict();
        $this->postJson('/api/ranking/desempate', [
            'cod_convocatoria' => 'FASE2-RANKING', 'sigla_cargo' => 'INF513',
            'postulaciones_ordenadas' => [$primero, $segundo], 'notas_examen' => [85.5, 85.5], 'justificacion' => 'Acta con nuevo empate.',
        ])->assertOk();
        $this->getJson($ranking)->assertOk()->assertJsonPath('data.0.empate_estado', 'EMPATE_PENDIENTE')
            ->assertJsonPath('data.0.siguiente_postulacion_id', null);
        $this->postJson('/api/ranking/adjudicar', ['postulacion_id' => $primero, 'asignar' => true])->assertConflict();
        $this->postJson('/api/ranking/desempate', [
            'cod_convocatoria' => 'FASE2-RANKING', 'sigla_cargo' => 'INF513',
            'postulaciones_ordenadas' => [$primero, $segundo], 'notas_examen' => [70, 90], 'justificacion' => 'Acta de evaluación de desempate.',
        ])->assertOk()->assertJsonPath('data.0.postulacion_id', $segundo);
        $this->getJson($ranking)->assertJsonPath('data.0.candidatos.0.id', $segundo);
        $this->postJson('/api/ranking/adjudicar', ['postulacion_id' => $primero, 'asignar' => true])->assertConflict();
        $this->postJson('/api/ranking/adjudicar', ['postulacion_id' => $segundo, 'asignar' => true])
            ->assertOk()->assertJsonPath('data.estado', 'GANADOR')->assertJsonPath('data.plaza_asignada', true);
        $this->getJson('/api/postulaciones/'.$primero)->assertOk()->assertJsonPath('data.evaluacion_bloqueada', true);
        $this->postJson('/api/ranking/adjudicar', ['postulacion_id' => $segundo, 'asignar' => false])
            ->assertOk()->assertJsonPath('data.estado', 'HABILITADO')->assertJsonPath('data.plaza_asignada', false);
        $this->como('postulante')->getJson($ranking)->assertJsonMissingPath('data.0.candidatos.0.id')
            ->assertJsonPath('data.0.candidatos.1.id', $primero);
        $this->como('decano')->postJson('/api/evaluacion/examenes', ['postulacion_id' => $primero, 'area' => 'general', 'puntaje' => 90])->assertCreated();
        $this->getJson($ranking)->assertJsonPath('data.0.empate_estado', 'EMPATE_PENDIENTE');
        $this->postJson('/api/ranking/adjudicar', ['postulacion_id' => $segundo, 'asignar' => true])->assertConflict();
        $this->postJson('/api/evaluacion/examenes', ['postulacion_id' => $primero, 'area' => 'general', 'puntaje' => 100])->assertCreated();
        $this->getJson($ranking)->assertJsonPath('data.0.bloquea_adjudicacion', false)->assertJsonPath('data.0.candidatos.0.id', $primero);
        $this->postJson('/api/ranking/adjudicar', ['postulacion_id' => $segundo, 'asignar' => true])->assertConflict();
    }

    public function test_adjuntos_y_publicacion_fallida_no_dejan_referencias_invalidas(): void
    {
        $this->convocatoria('FASE2-ADJUNTO', 1);
        $this->oferta('FASE2-ADJUNTO', 'INF513', 1);
        $this->como('postulante');
        $archivos = $this->partialMock(\App\Services\ArchivosPdf::class);
        $archivos->shouldReceive('publicar')->once()->andThrow(new \RuntimeException('Fallo de disco simulado.'));
        $this->postular('FASE2-ADJUNTO')->assertInternalServerError();
        $this->assertDatabaseCount('postulacion', 0);
        $this->assertDatabaseCount('expediente', 0);
        $this->app->forgetInstance(\App\Services\ArchivosPdf::class);

        $id = $this->postular('FASE2-ADJUNTO')->assertCreated()->json('data.postulacion.id');
        $ruta = '/api/postulaciones/'.$id.'/expedientes';
        $this->post($ruta, ['descripcion_expediente' => 'Anexo', 'archivo' => $this->pdf()],
            ['Accept' => 'application/json'])->assertCreated();
        $this->post($ruta, ['descripcion_expediente' => 'Anexo', 'archivo' => UploadedFile::fake()->createWithContent('falso.pdf', 'texto')],
            ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('archivo');
        DB::table('postulacion')->where('id', $id)->update(['estado' => 'HABILITADO']);
        $this->post($ruta, ['descripcion_expediente' => 'Anexo tardío', 'archivo' => $this->pdf()],
            ['Accept' => 'application/json'])->assertConflict();
        $this->assertDatabaseCount('expediente', 2);

        $this->como('decano');
        $archivos = $this->partialMock(\App\Services\ArchivosPdf::class);
        $archivos->shouldReceive('publicar')->once()->andThrow(new \RuntimeException('Fallo de disco simulado.'));
        $url = '/api/documentos/RES-021-2023';
        $this->post($url.'/actualizar', ['archivo' => $this->pdf()], ['Accept' => 'application/json'])->assertInternalServerError();
        $this->assertDatabaseHas('documento_normativo', ['cod_documento' => 'RES-021-2023', 'version' => 1]);
        $this->get($url.'/descargar')->assertOk();
    }

    public function test_evaluador_solo_califica_tipo_y_area_y_respeta_ponderaciones(): void
    {
        $this->convocatoria('FASE2-PESOS', 1);
        $this->oferta('FASE2-PESOS', 'INF513', 1);
        $id = $this->postulacion('FASE2-PESOS', '4000001', 'HABILITADO');
        $ruta = '/api/convocatorias/FASE2-PESOS/ofertas/INF513/areas';
        $this->como('decano')->postJson($ruta, ['area' => 'escrito', 'peso' => 60])->assertOk();
        $this->postJson('/api/evaluacion/meritos', ['postulacion_id' => $id, 'criterio' => 'Experiencia', 'puntaje' => 70])->assertConflict();
        $this->postJson($ruta, ['area' => 'practico', 'peso' => 40])->assertOk();
        foreach (['MERITOS','escrito','practico'] as $tipo) {
            $this->postJson('/api/evaluacion/asignar', ['postulacion_id' => $id, 'evaluador_ci' => '3000001', 'tipo' => $tipo])->assertCreated();
        }
        $this->como('evaluador')->postJson('/api/evaluacion/requisitos', ['postulacion_id' => $id, 'requisito' => 'DOCUMENTACION',
            'cumple' => true, 'observacion' => 'Expediente verificado.'])->assertForbidden();
        $this->postJson('/api/evaluacion/meritos', ['postulacion_id' => $id, 'criterio' => 'Experiencia', 'puntaje' => 70])->assertCreated();
        $this->postJson('/api/evaluacion/examenes', ['postulacion_id' => $id, 'area' => 'escrito', 'puntaje' => 90])->assertCreated();
        $r = $this->postJson('/api/evaluacion/examenes', ['postulacion_id' => $id, 'area' => 'practico', 'puntaje' => 50])->assertCreated();
        self::assertEquals(74, $r->json('data.puntaje_examen'));
        self::assertEquals(72.4, $r->json('data.puntaje_final'));
        $this->como('decano')->deleteJson($ruta.'/escrito')->assertConflict();
        $this->deleteJson('/api/convocatorias/FASE2-PESOS/ofertas/INF513')->assertConflict();
    }

    public function test_busqueda_dashboard_y_visitas(): void
    {
        $this->convocatoria('FASE2-DATOS', 2);
        $this->oferta('FASE2-DATOS', 'INF513', 2);
        $id = $this->postulacion('FASE2-DATOS', '4000001', 'HABILITADO');
        $this->postulacion('FASE2-DATOS', $this->usuarioExtra(), 'INHABILITADO');
        foreach (['MERITOS', 'EXAMEN'] as $tipo) {
            DB::table('asignacion_evaluador')->insert(['postulacion_id' => $id, 'evaluador_ci' => '3000001', 'tipo' => $tipo]);
        }
        $this->getJson('/api/visitas?ruta=/fase2')->assertOk()->assertJsonPath('data.contador', 0);
        $this->postJson('/api/visitas/registrar', ['ruta' => 'fase2?x=1'])->assertOk()->assertJsonPath('data.contador', 1);
        $this->getJson('/api/visitas?ruta=/fase2')->assertOk()->assertJsonPath('data.contador', 1);
        $this->postJson('/api/visitas/registrar', ['ruta' => 'https://example.org'])->assertUnprocessable();
        $this->getJson('/api/busqueda?q=INF513')->assertUnauthorized();
        $this->como('postulante')->getJson('/api/busqueda?q=INF513')->assertOk()->assertJsonCount(1, 'data.postulaciones')
            ->assertJsonPath('data.cargos.0.sigla', 'INF513');
        $this->getJson('/api/busqueda?q=x')->assertUnprocessable();
        $this->getJson('/api/dashboard/estadisticas')->assertOk()->assertJsonPath('data.kpis.mis_postulaciones', 1)
            ->assertJsonMissingPath('data.plazas_por_convocatoria');
        $this->como('evaluador')->getJson('/api/dashboard/estadisticas')->assertOk()
            ->assertJsonPath('data.kpis.asignadas_total', 1)->assertJsonPath('data.kpis.pendientes_evaluar', 1);
        $this->getJson('/api/busqueda?q=INF513')->assertOk()->assertJsonCount(1, 'data.postulaciones');
        $this->como('decano')->getJson('/api/dashboard/estadisticas')->assertOk()
            ->assertJsonPath('data.kpis.total_postulaciones', 2)->assertJsonPath('data.habilitacion.inhabilitados', 1);
        $this->getJson('/api/busqueda?q=INF513')->assertOk()->assertJsonCount(2, 'data.postulaciones');
    }

    private function como(string $rol): self
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/auth/login', ['correo' => $rol.'@ficct.uagrm.edu.bo', 'password' => 'Password123!'])
            ->assertOk()->json('data.token');
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function convocatoria(string $codigo, int $plazas, int $costo = 0, int $maximo = 4, bool $vencida = false): void
    {
        DB::table('convocatoria')->insert([
            'cod_convocatoria' => $codigo, 'titulo' => 'Convocatoria de prueba', 'gestion' => '2090',
            'tipo_auxiliatura' => 'DOCENCIA_ASIGNATURA', 'estado' => 'ABIERTA',
            'fecha_inicio' => '2020-01-01', 'fecha_fin' => $vencida ? '2020-12-31' : '2090-12-31',
            'plazas_totales' => $plazas, 'costo_inscripcion' => $costo, 'max_postulaciones' => $maximo,
        ]);
    }

    private function oferta(string $codigo, string $sigla, int $plazas): void
    {
        DB::table('oferta')->insert(['cod_convocatoria' => $codigo, 'sigla_cargo' => $sigla, 'plazas' => $plazas]);
    }

    private function postulacion(string $codigo, string $ci, string $estado = 'REGISTRADA'): int
    {
        return DB::table('postulacion')->insertGetId([
            'cod_convocatoria' => $codigo, 'sigla_cargo' => 'INF513', 'postulante_ci' => $ci, 'estado' => $estado,
        ]);
    }

    private function usuarioExtra(): string
    {
        $ci = '9000502';
        DB::table('usuario')->insert(['ci' => $ci, 'nombres' => 'Prueba', 'apellidos' => 'Fase 2',
            'correo' => 'extra@example.org', 'password' => 'irrelevante', 'cod_rol' => 'POSTULANTE']);

        return $ci;
    }

    private function postular(string $codigo, string $sigla = 'INF513', string $modalidad = 'PRESENCIAL')
    {
        return $this->post('/api/postulaciones', [
            'cod_convocatoria' => $codigo, 'sigla_cargo' => $sigla, 'modalidad' => $modalidad,
            'descripcion_expediente' => 'Expediente de prueba', 'archivo' => $this->pdf(),
        ], ['Accept' => 'application/json']);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('prueba.pdf', file_get_contents(database_path('seeders/fixtures/RES-021-2023.pdf')));
    }
}
