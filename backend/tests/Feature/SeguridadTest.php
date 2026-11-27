<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SeguridadTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_decano_y_postulante_reciben_el_menu_de_su_rol(): void
    {
        $decano = $this->login('decano')->assertOk()->assertJsonCount(9, 'data.menu')
            ->assertJsonPath('data.usuario.ci', '2000001')
            ->assertJsonMissingPath('data.usuario.password');
        self::assertNotEmpty($decano->json('data.token'));
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => '2000001']);
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'LOGIN_OK', 'usuario_ci' => '2000001']);

        $token = $this->login('postulante')->assertOk()->json('data.token');
        $this->withToken($token)->getJson('/api/menu')->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonPath('data.*.cod_menu', [
                'MENU_DASHBOARD', 'MENU_CONVOCATORIAS', 'MENU_DOCUMENTOS',
                'MENU_POSTULACIONES', 'MENU_RANKING', 'MENU_PAGOS',
            ]);

        DB::table('menu_item')->where('cod_menu', 'MENU_RANKING')->update(['activo' => false]);
        $this->getJson('/api/menu')->assertJsonCount(5, 'data');
        DB::table('rol_menu')->where('cod_rol', 'POSTULANTE')->update(['puede_leer' => false]);
        $this->getJson('/api/menu')->assertJsonPath('data', []);
    }

    public function test_login_rechaza_credenciales_y_registra_ip(): void
    {
        $this->login('decano', 'errónea')->assertUnauthorized()
            ->assertExactJson(['ok' => false, 'mensaje' => 'Credenciales incorrectas.']);
        $this->assertDatabaseHas('bitacora_auditoria', [
            'accion' => 'LOGIN_FAIL', 'usuario_ci' => '2000001',
            'ip_origen' => '127.0.0.1', 'recurso' => '/api/auth/login',
        ]);
        $this->login('desconocido')->assertUnauthorized();
        DB::table('usuario')->where('ci', '2000001')->update(['activo' => false]);
        $this->login('decano')->assertForbidden()->assertJsonPath('mensaje', 'La cuenta está inactiva.');
        $this->postJson('/api/auth/login', ['correo' => 'no válido'])->assertUnprocessable()
            ->assertJsonValidationErrors(['correo', 'password']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_registro_conserva_ci_y_rechaza_duplicados_por_campo(): void
    {
        $datos = [
            'ci' => '0004521', 'correo' => 'prueba@example.org', 'registro' => '000720',
            'nombres' => 'Prueba', 'apellidos' => 'FICCT', 'password' => 'clave-demostracion',
            'cod_rol' => 'ADMIN',
        ];
        $token = $this->postJson('/api/auth/register', $datos)->assertCreated()
            ->assertJsonPath('data.usuario.ci', '0004521')
            ->assertJsonPath('data.usuario.cod_rol', 'POSTULANTE')->json('data.token');
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => '0004521']);
        $this->postJson('/api/auth/register', $datos)->assertUnprocessable()
            ->assertJsonValidationErrors(['ci', 'correo', 'registro']);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.ci', '0004521');
    }

    public function test_preferencias_y_revocacion_del_token_actual(): void
    {
        $primero = $this->login('postulante')->json('data.token');
        $segundo = $this->login('postulante')->json('data.token');
        $this->withToken($primero)->patchJson('/api/auth/preferencias', [
            'tema_preferido' => 'jovenes', 'modo_oscuro' => true,
        ])->assertOk()->assertJsonPath('data.modo_oscuro', true);
        $this->patchJson('/api/auth/preferencias', ['tema_preferido' => 'otro', 'modo_oscuro' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors(['tema_preferido', 'modo_oscuro']);
        $this->postJson('/api/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($segundo)->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('data.tema_preferido', 'jovenes')->assertJsonPath('data.modo_oscuro', true);
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'LOGOUT', 'usuario_ci' => '4000001']);
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'MUTACION', 'recurso' => '/api/auth/preferencias']);
    }

    public function test_rbac_antes_de_la_mutacion_y_auditoria_sin_secretos(): void
    {
        Route::middleware(['auth:sanctum', 'role.menu:MENU_CONVOCATORIAS,read'])
            ->get('/api/prueba-convocatoria', fn () => response()->json(['ok' => true]));
        Route::middleware(['auth:sanctum', 'role.menu:MENU_CONVOCATORIAS,write', 'auditoria'])
            ->post('/api/prueba-convocatoria', fn () => response()->json(['ok' => true]));
        Route::middleware(['auth:sanctum', 'role.menu:MENU_EVALUACION,write', 'auditoria'])
            ->post('/api/prueba-evaluacion', function () {
                DB::table('cargo')->where('sigla', 'INF513')->update(['activo' => false]);

                return response()->json(['ok' => true]);
            });
        $this->postJson('/api/prueba-evaluacion')->assertUnauthorized();
        $postulante = $this->login('postulante')->json('data.token');
        $this->withToken($postulante)->getJson('/api/prueba-convocatoria')->assertOk();
        $this->postJson('/api/prueba-convocatoria')->assertForbidden();
        $this->withToken($postulante)->postJson('/api/prueba-evaluacion')->assertForbidden();
        $this->assertDatabaseHas('cargo', ['sigla' => 'INF513', 'activo' => true]);
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'ACCESO_DENEGADO', 'usuario_ci' => '4000001']);

        $this->app['auth']->forgetGuards();
        $evaluador = $this->login('evaluador')->json('data.token');
        $this->withToken($evaluador)->postJson('/api/prueba-evaluacion', [
            'password' => 'valor-secreto', 'tarjeta' => 'valor-tarjeta', 'token' => 'valor-token',
        ])->assertOk();
        $this->assertDatabaseHas('cargo', ['sigla' => 'INF513', 'activo' => false]);
        $evento = DB::table('bitacora_auditoria')->where('recurso', '/api/prueba-evaluacion')
            ->where('accion', 'MUTACION')->first();
        self::assertSame('3000001', $evento->usuario_ci);
        self::assertSame('127.0.0.1', $evento->ip_origen);
        self::assertSame(['metodo' => 'POST'], json_decode($evento->detalle, true));
    }

    public function test_cors_limita_los_origenes(): void
    {
        foreach (config('cors.allowed_origins') as $origen) {
            $this->options('/api/auth/preferencias', [], [
                'Origin' => $origen, 'Access-Control-Request-Method' => 'PATCH',
                'Access-Control-Request-Headers' => 'Authorization, Content-Type',
            ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', $origen)
                ->assertHeader('Access-Control-Allow-Credentials', 'true');
        }
        $this->options('/api/menu', [], [
            'Origin' => 'https://ajeno.example', 'Access-Control-Request-Method' => 'GET',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    private function login(string $rol, string $password = 'Password123!'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/auth/login', ['correo' => $rol.'@ficct.uagrm.edu.bo', 'password' => $password]);
    }
}
