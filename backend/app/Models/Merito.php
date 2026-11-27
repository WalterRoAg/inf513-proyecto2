<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Merito extends Model
{
    protected $table = 'merito';
    public $timestamps = false;
    protected $casts = ['fecha' => 'datetime'];

    public function postulacion()
    {
        return $this->belongsTo(Postulacion::class, 'postulacion_id', 'id');
    }

    public function evaluador()
    {
        return $this->belongsTo(Usuario::class, 'evaluador_ci', 'ci');
    }
}
