<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ArchivosPdf
{
    public function recibir(UploadedFile $archivo): array
    {
        $bytes = $archivo->get();
        if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) {
            throw ValidationException::withMessages(['archivo' => 'El archivo debe contener un PDF válido.']);
        }

        return [$bytes, hash('sha256', $bytes), $this->nombre($archivo->getClientOriginalName())];
    }

    public function publicar(string $disco, string $ruta, string $bytes): void
    {
        $storage = Storage::disk($disco);
        $temporal = dirname($ruta).'/.'.bin2hex(random_bytes(16)).'.tmp';
        try {
            $storage->put($temporal, $bytes);
            $storage->move($temporal, $ruta);
        } finally {
            if ($storage->exists($temporal)) {
                $storage->delete($temporal);
            }
        }
    }

    public function descargar(string $disco, string $carpeta, string $ruta, string $nombre, ?string $sha256 = null)
    {
        abort_unless(dirname($ruta) === $carpeta && preg_match('/\A[A-Za-z0-9_-]+\.pdf\z/i', basename($ruta)), 404);
        $storage = Storage::disk($disco);
        abort_unless($storage->exists($ruta), 404);
        $flujo = $storage->readStream($ruta);
        abort_unless(is_resource($flujo), 404);
        try {
            $maximo = $disco === 'local' ? 5 * 1024 * 1024 : 15 * 1024 * 1024;
            $bytes = stream_get_contents($flujo, $maximo + 1);
        } finally {
            fclose($flujo);
        }
        abort_if($bytes === false || strlen($bytes) > $maximo, 409, 'El archivo no está disponible para la descarga.');
        if ($disco === 'local') {
            if (!is_string($sha256) || !hash_equals($sha256, hash('sha256', $bytes))) {
                Log::warning('Se bloqueó una descarga de expediente por integridad.');
                abort(409, 'El expediente no superó la verificación de integridad.');
            }
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->nombre($nombre).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function nombre(string $original): string
    {
        $nombre = preg_replace('/[^A-Za-z0-9._-]/', '_', basename(str_replace('\\', '/', $original)));
        return substr(pathinfo($nombre, PATHINFO_FILENAME) ?: 'documento', 0, 170).'.pdf';
    }
}
