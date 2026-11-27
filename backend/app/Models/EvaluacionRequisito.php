<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluacionRequisito extends Model
{
    protected $table = 'evaluacion_requisito';
    public $timestamps = false;
    protected $casts = ['cumple' => 'boolean', 'fecha' => 'datetime'];

    public function postulacion()
    {
        return $this->belongsTo(Postulacion::class, 'postulacion_id', 'id');
    }

    public function evaluador()
    {
        return $this->belongsTo(Usuario::class, 'evaluador_ci', 'ci');
    }
}
