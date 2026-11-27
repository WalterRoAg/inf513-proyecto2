<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
DB::statement("SET application_name = 'fase2_peticion_concurrente'");
$entrada = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$server = ['HTTP_ACCEPT' => 'application/json'];
if (isset($entrada['token'])) {
    $server['HTTP_AUTHORIZATION'] = 'Bearer '.$entrada['token'];
}
if (isset($entrada['disco'])) {
    $app['config']->set('filesystems.disks.public.root', $entrada['disco']);
}
$datos = $entrada['datos'] ?? [];
if ($entrada['pdf'] ?? false) {
    $archivo = new UploadedFile(database_path('seeders/fixtures/RES-021-2023.pdf'), 'concurrente.pdf', 'application/pdf', UPLOAD_ERR_OK, true);
    $request = Request::create($entrada['ruta'], $entrada['metodo'], $datos, files: ['archivo' => $archivo], server: $server);
} else {
    $server['CONTENT_TYPE'] = 'application/json';
    $request = Request::create($entrada['ruta'], $entrada['metodo'], server: $server, content: json_encode($datos, JSON_THROW_ON_ERROR));
}
$response = $kernel->handle($request);
$salida = json_decode($response->getContent(), true);
fwrite(STDOUT, json_encode(['status' => $response->getStatusCode(), 'respuesta' => $salida], JSON_THROW_ON_ERROR));
