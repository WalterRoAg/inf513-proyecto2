<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $roles = [
                ['ADMIN', 'Administrador', 'Gestión técnica total del sistema'],
                ['DECANO', 'Decano', 'Máxima autoridad facultativa'],
                ['VICEDECANO', 'Vicedecano', 'Autoridad académica de convocatorias'],
                ['EVALUADOR', 'Evaluador', 'Comisión evaluadora de requisitos, méritos y exámenes'],
                ['POSTULANTE', 'Postulante', 'Estudiante aspirante a auxiliatura'],
            ];
            foreach ($roles as [$codigo, $nombre, $descripcion]) {
                DB::table('rol')->updateOrInsert(['cod_rol' => $codigo], compact('nombre', 'descripcion'));
            }

            $menus = [
                ['DASHBOARD', 'Dashboard y Estadísticas', '/dashboard', 'BarChart3'],
                ['CONVOCATORIAS', 'Convocatorias y Ofertas', '/convocatorias', 'Megaphone'],
                ['DOCUMENTOS', 'Resoluciones y PDFs', '/documentos', 'FileText'],
                ['POSTULACIONES', 'Postulaciones y Expedientes', '/postulaciones', 'ClipboardList'],
                ['EVALUACION', 'Evaluación y Calificaciones', '/evaluacion', 'CheckSquare'],
                ['RANKING', 'Ranking y Plazas', '/ranking', 'Award'],
                ['PAGOS', 'Pagos y Planes (Stripe)', '/pagos', 'CreditCard'],
                ['USUARIOS', 'Usuarios y Roles', '/usuarios', 'Users'],
                ['AUDITORIA', 'Bitácora de Auditoría', '/auditoria', 'ShieldAlert'],
            ];
            foreach ($menus as $indice => [$menu, $titulo, $ruta, $icono]) {
                $codMenu = 'MENU_'.$menu;
                DB::table('menu_item')->updateOrInsert(['cod_menu' => $codMenu], [
                    'titulo' => $titulo, 'ruta_frontend' => $ruta, 'icono' => $icono, 'orden' => $indice + 1,
                ]);
                foreach (array_column($roles, 0) as $rol) {
                    $lectura = match ($rol) {
                        'EVALUADOR' => ['DASHBOARD', 'CONVOCATORIAS', 'DOCUMENTOS', 'EVALUACION', 'RANKING'],
                        'POSTULANTE' => ['DASHBOARD', 'CONVOCATORIAS', 'DOCUMENTOS', 'POSTULACIONES', 'PAGOS', 'RANKING'],
                        default => array_column($menus, 0),
                    };
                    $escritura = match ($rol) {
                        'EVALUADOR' => ['EVALUACION'],
                        'POSTULANTE' => ['POSTULACIONES', 'PAGOS'],
                        default => $lectura,
                    };
                    if (in_array($menu, $lectura, true)) {
                        DB::table('rol_menu')->updateOrInsert(
                            ['cod_rol' => $rol, 'cod_menu' => $codMenu],
                            ['puede_leer' => true, 'puede_escribir' => in_array($menu, $escritura, true)],
                        );
                    }
                }
            }

            foreach ([
                ['1000001', 'ADMIN', 'Administrador', 'Sistema FICCT', null],
                ['2000001', 'DECANO', 'Carlos', 'Mendoza Decano', null],
                ['2000002', 'VICEDECANO', 'Elena', 'Vargas Vicedecana', null],
                ['3000001', 'EVALUADOR', 'Marcos', 'Rojas Evaluador', null],
                ['4000001', 'POSTULANTE', 'Ana', 'Flores Postulante', '223045888'],
            ] as [$ci, $rol, $nombres, $apellidos, $registro]) {
                if (!DB::table('usuario')->where('ci', $ci)->exists()) {
                    DB::table('usuario')->insert([
                        'ci' => $ci, 'cod_rol' => $rol, 'nombres' => $nombres, 'apellidos' => $apellidos,
                        'registro' => $registro, 'correo' => strtolower($rol).'@ficct.uagrm.edu.bo',
                        'password' => Hash::make('Password123!'),
                    ]);
                }
            }

            foreach ([
                ['PLAN-CONTADO', 'Pago Único de Inscripción', 1, 'Pago completo del formulario de postulación vía Stripe'],
                ['PLAN-2-CUOTAS', 'Plan en 2 Cuotas', 2, 'Fraccionamiento en dos cuotas mensuales'],
            ] as [$codigo, $nombre, $numero_cuotas, $descripcion]) {
                DB::table('plan_pago')->updateOrInsert(
                    ['cod_plan' => $codigo], compact('nombre', 'numero_cuotas', 'descripcion'),
                );
            }
        });

        $this->sembrarNormativa();
        $this->call(ConvocatoriaDemoSeeder::class);
    }

    private function sembrarNormativa(): void
    {
        $disco = Storage::disk('public');
        foreach ([
            'RES-021-2023' => 'Resolución Vicerrectoral N° 021/2023 - Reglamento de Auxiliares de Docencia y Laboratorio',
            'CONV-01-2026' => 'Primera Convocatoria Auxiliares FICCT N° 01/2026',
            'CONV-02-2026' => 'Segunda Convocatoria Auxiliares FICCT N° 02/2026',
        ] as $codigo => $titulo) {
            $original = base_path('../docs/normativa/'.$codigo.'.pdf');
            $fixture = database_path('seeders/fixtures/'.$codigo.'.pdf');
            $usaMuestra = !is_file($original);
            $pdf = file_get_contents($usaMuestra ? $fixture : $original);
            if ($pdf === false || !str_starts_with($pdf, '%PDF-')) {
                throw new RuntimeException('PDF inválido para '.$codigo);
            }
            $sha = hash('sha256', $pdf);
            $ruta = 'normativa/'.$codigo.'-'.$sha.'.pdf';
            if (!$disco->exists($ruta) || hash('sha256', $disco->get($ruta)) !== $sha) {
                $temporal = 'normativa/.'.bin2hex(random_bytes(12)).'.tmp';
                try {
                    $disco->put($temporal, $pdf);
                    $disco->move($temporal, $ruta);
                } finally {
                    if ($disco->exists($temporal)) {
                        $disco->delete($temporal);
                    }
                }
            }

            DB::table('documento_normativo')->insertOrIgnore([
                'cod_documento' => $codigo, 'titulo' => $titulo, 'nombre_archivo' => $codigo.'.pdf',
                'descripcion' => $usaMuestra ? 'Documento de demostración.' : null,
                'ruta_archivo' => $ruta, 'sha256' => $sha, 'actualizado_por_ci' => '2000001',
            ]);
        }
    }
}
