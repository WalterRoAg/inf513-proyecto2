<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionAcademicaRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CargoController extends ApiController
{
    public function index(Request $request)
    {
        $datos = $request->validate(['tipo_cargo' => 'sometimes|string', 'carrera_area' => 'sometimes|string|max:100', 'activo' => 'sometimes|in:0,1,true,false']);
        if (isset($datos['activo'])) {
            $datos['activo'] = filter_var($datos['activo'], FILTER_VALIDATE_BOOLEAN);
        }

        return $this->ok(DB::table('cargo')->where($datos)->orderBy('sigla')->get());
    }

    public function guardar(OperacionAcademicaRequest $request, ?string $sigla = null)
    {
        $datos = $request->validated();

        return $this->mutar($request, 'CARGO_GUARDADO', function () use ($datos, $sigla) {
            if ($sigla === null) {
                DB::table('cargo')->insert($datos);
            } else {
                $actual = DB::table('cargo')->where('sigla', $sigla)->lockForUpdate()->firstOrFail();
                abort_if(isset($datos['tipo_cargo']) && $datos['tipo_cargo'] !== $actual->tipo_cargo &&
                    DB::table('oferta')->where('sigla_cargo', $sigla)->exists(),
                    409, 'Retire las ofertas antes de cambiar el tipo de cargo.');
                DB::table('cargo')->where('sigla', $sigla)->update($datos);
            }

            return $this->ok(DB::table('cargo')->where('sigla', $sigla ?? $datos['sigla'])->first(), status: $sigla === null ? 201 : 200);
        });
    }
}
