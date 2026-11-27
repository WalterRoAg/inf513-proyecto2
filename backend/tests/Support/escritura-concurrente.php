<?php

use App\Services\EscriturasAcademicas;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
DB::statement("SET application_name = 'fase1_escritura_concurrente'");
$escrituras = new EscriturasAcademicas;

if ($argv[1] === 'registro') {
    $request = Request::create('/api/auth/register', 'POST', server: [
        'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
    ], content: json_encode([
        'ci' => '0007654', 'correo' => 'carrera@example.org', 'registro' => '0007654',
        'nombres' => 'Prueba', 'apellidos' => 'Concurrente', 'password' => 'clave-demostracion',
    ], JSON_THROW_ON_ERROR));
    $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
    $datos = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    // No escribir tokens ni datos de sesión en la salida de pruebas.
    fwrite(STDOUT, json_encode([$response->getStatusCode(), array_keys($datos['errors'] ?? [])], JSON_THROW_ON_ERROR));
    exit;
}

try {
    match ($argv[1]) {
        'oferta' => $escrituras->guardarOferta('PRUEBA-CONC', 'INF312', 1),
        'area' => $escrituras->guardarArea('PRUEBA-CONC', 'INF513', 'practico', '60.00'),
        'postulacion' => $escrituras->crearPostulacion('PRUEBA-CONC', 'INF312', '4000001', 'PRESENCIAL'),
        'nota' => $escrituras->recalcular((int) $argv[2], static function ($db, $datos): void {
            $db->table('examen')->insert([
                'postulacion_id' => $datos->id, 'evaluador_ci' => '3000001', 'puntaje' => 90,
            ]);
        }),
    };
    fwrite(STDOUT, 'CONFIRMADA');
} catch (QueryException $error) {
    if ((string) $error->getCode() !== 'P0001') {
        throw $error;
    }

    fwrite(STDOUT, 'RECHAZADA_POR_TRIGGER');
}
