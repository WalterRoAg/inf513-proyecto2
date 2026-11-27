<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AsignacionEvaluador extends Model
{
    protected $table = 'asignacion_evaluador';
    public $timestamps = false;

    public function postulacion()
    {
        return $this->belongsTo(Postulacion::class, 'postulacion_id', 'id');
    }

    public function evaluador()
    {
        return $this->belongsTo(Usuario::class, 'evaluador_ci', 'ci');
    }
}
