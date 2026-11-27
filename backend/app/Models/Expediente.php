<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expediente extends Model
{
    protected $table = 'expediente';
    public $timestamps = false;
    protected $casts = ['creado_en' => 'datetime'];

    public function postulacion()
    {
        return $this->belongsTo(Postulacion::class, 'postulacion_id', 'id');
    }
}
