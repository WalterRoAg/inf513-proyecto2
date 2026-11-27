<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Desempate extends Model
{
    protected $table = 'desempate';
    public $timestamps = false;
    protected $primaryKey = 'postulacion_id';
    public $incrementing = false;
    protected $keyType = 'int';
    protected $casts = ['fecha' => 'datetime'];

    public function postulacion()
    {
        return $this->belongsTo(Postulacion::class, 'postulacion_id', 'id');
    }

    public function resueltoPor()
    {
        return $this->belongsTo(Usuario::class, 'resuelto_por_ci', 'ci');
    }
}
