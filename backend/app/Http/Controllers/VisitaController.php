<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionAcademicaRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VisitaController extends ApiController
{
    public function index(Request $request)
    {
        $ruta = $request->query('ruta');
        if ($ruta === null) {
            return $this->ok(DB::table('visita_pagina')->orderBy('ruta')->get());
        }
        $ruta = is_string($ruta) ? OperacionAcademicaRequest::rutaLocal($ruta) : '';
        if ($ruta === '' || mb_strlen($ruta) > 150) {
            throw ValidationException::withMessages(['ruta' => 'Ingrese una ruta local válida de hasta 150 caracteres.']);
        }

        return $this->ok(DB::table('visita_pagina')->where('ruta', $ruta)->first() ?? ['ruta' => $ruta, 'contador' => 0]);
    }

    public function registrar(OperacionAcademicaRequest $request)
    {
        $datos = $request->validated();
        return DB::transaction(function () use ($datos) {
            $visita = DB::selectOne("
                INSERT INTO visita_pagina (ruta, titulo, contador, ultima_visita) VALUES (?, ?, 1, NOW())
                ON CONFLICT (ruta) DO UPDATE SET contador = visita_pagina.contador + 1,
                    titulo = COALESCE(EXCLUDED.titulo, visita_pagina.titulo), ultima_visita = NOW()
                RETURNING ruta, titulo, contador, ultima_visita
            ", [$datos['ruta'], $datos['titulo'] ?? null]);
            $visita->total_sitio = DB::table('visita_pagina')->sum('contador');

            return $this->ok($visita, 'Visita registrada.');
        });
    }
}
