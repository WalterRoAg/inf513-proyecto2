<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AreaExamen extends Model
{
    protected $table = 'area_examen';
    public $timestamps = false;
    protected $primaryKey = null;
    public $incrementing = false;
    protected $keyType = 'string';

    public function convocatoria()
    {
        return $this->belongsTo(Convocatoria::class, 'cod_convocatoria', 'cod_convocatoria');
    }

    public function cargo()
    {
        return $this->belongsTo(Cargo::class, 'sigla_cargo', 'sigla');
    }
}
