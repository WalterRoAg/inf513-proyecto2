<?php

namespace Tests\Feature;

use App\Models\Oferta;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EsquemaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_esquema_migrado_es_equivalente_al_sql_canonico(): void
    {
        $esquema = DB::selectOne('SELECT current_schema() AS nombre')->nombre;
        DB::statement('CREATE SCHEMA fase1_referencia');
        DB::statement('SET LOCAL search_path TO fase1_referencia');
        DB::unprepared(str_replace("\r\n", "\n", file_get_contents(base_path('../database/schema_completo.sql'))));
        DB::statement("SET LOCAL search_path TO \"$esquema\"");

        $catalogo = static function (string $namespace): array {
            $tablas = DB::select(
                "SELECT c.relname AS tabla, a.attname AS columna, format_type(a.atttypid,a.atttypmod) AS tipo,
                        a.attnotnull, regexp_replace(pg_get_expr(d.adbin,d.adrelid),'fase1_referencia\\.','','g') AS inicial
                   FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace
                   JOIN pg_attribute a ON a.attrelid=c.oid AND a.attnum>0 AND NOT a.attisdropped
              LEFT JOIN pg_attrdef d ON d.adrelid=c.oid AND d.adnum=a.attnum
                  WHERE n.nspname=? AND c.relkind='r' AND c.relname NOT IN ('personal_access_tokens','migrations','intento_cobro')
               ORDER BY c.relname,a.attnum", [$namespace],
            );
            $restricciones = DB::select(
                "SELECT c.relname AS tabla, k.conname, replace(pg_get_constraintdef(k.oid),'fase1_referencia.','') AS ddl
                   FROM pg_constraint k JOIN pg_class c ON c.oid=k.conrelid
                   JOIN pg_namespace n ON n.oid=c.relnamespace
                  WHERE n.nspname=? AND c.relname NOT IN ('personal_access_tokens','migrations','intento_cobro')
               ORDER BY c.relname,k.conname", [$namespace],
            );
            $indices = DB::select(
                "SELECT indexname, replace(replace(indexdef,'fase1_referencia.',''),?||'.','') AS ddl
                   FROM pg_indexes WHERE schemaname=? AND indexname LIKE 'idx!_%' ESCAPE '!' ORDER BY indexname",
                [$namespace, $namespace],
            );
            $triggers = DB::select(
                "SELECT t.tgname, replace(pg_get_triggerdef(t.oid),?||'.','') AS ddl,
                        replace(replace(pg_get_functiondef(t.tgfoid),?||'.',''),chr(13),'') AS cuerpo
                   FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid
                   JOIN pg_namespace n ON n.oid=c.relnamespace
                  WHERE n.nspname=? AND NOT t.tgisinternal ORDER BY t.tgname",
                [$namespace, $namespace, $namespace],
            );

            return [$tablas, $restricciones, $indices, $triggers];
        };
        $actual = $catalogo($esquema);
        self::assertEquals($catalogo('fase1_referencia'), $actual);
        self::assertCount(22, array_unique(array_column($actual[0], 'tabla')));
        self::assertCount(7, $actual[2]);
        self::assertCount(5, $actual[3]);
        $token = DB::table('information_schema.columns')->where([
            'table_schema' => $esquema, 'table_name' => 'personal_access_tokens', 'column_name' => 'tokenable_id',
        ])->first();
        self::assertSame('character varying', $token->data_type);
        self::assertEquals(40, $token->character_maximum_length);
    }

    public function test_semillas_repetibles_y_relaciones_compuestas(): void
    {
        $this->seed();
        $this->assertDatabaseCount('rol', 5);
        $this->assertDatabaseCount('usuario', 5);
        $this->assertDatabaseCount('menu_item', 9);
        $this->assertDatabaseCount('rol_menu', 38);
        $this->assertDatabaseCount('plan_pago', 2);
        $this->assertDatabaseCount('convocatoria', 6);
        $this->assertDatabaseHas('oferta', ['cod_convocatoria' => 'CONV-02-2026-DOC', 'sigla_cargo' => 'INF513']);
        $this->assertDatabaseCount('documento_normativo', 3);
        self::assertGreaterThanOrEqual(20, DB::table('cargo')->count());
        $oferta = Oferta::query()->where('cod_convocatoria', 'CONV-01-2026-DOC')->where('sigla_cargo', 'INF513')->firstOrFail();
        self::assertEquals(5, $oferta->plazas);
        self::assertEquals(100, $oferta->areasExamen()->sum('peso'));
        self::assertSame('DECANO', Usuario::findOrFail('2000001')->rol->cod_rol);
        foreach (DB::table('documento_normativo')->get() as $documento) {
            $pdf = Storage::disk('public')->get($documento->ruta_archivo);
            self::assertStringStartsWith('%PDF-', $pdf);
            self::assertSame($documento->sha256, hash('sha256', $pdf));
        }
        // La Fase 2 conserva los PDF de Fase 1 en disco y los publica por la API según su vigencia.
        self::assertArrayNotHasKey(public_path('storage'), config('filesystems.links'));
        self::assertSame(storage_path('app/private'), config('filesystems.disks.local.root'));
    }
}
