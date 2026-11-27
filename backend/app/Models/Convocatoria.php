<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Convocatoria extends Model
{
    protected $table = 'convocatoria';
    public $timestamps = false;
    protected $primaryKey = 'cod_convocatoria';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['fecha_inicio' => 'date', 'fecha_fin' => 'date', 'fecha_examen' => 'date', 'fecha_resultados' => 'date', 'creado_en' => 'datetime'];

    public function ofertas()
    {
        return $this->hasMany(Oferta::class, 'cod_convocatoria', 'cod_convocatoria');
    }

    public function postulaciones()
    {
        return $this->hasMany(Postulacion::class, 'cod_convocatoria', 'cod_convocatoria');
    }
}
