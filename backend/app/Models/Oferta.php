<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Oferta extends Model
{
    protected $table = 'oferta';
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

    public function areasExamen()
    {
        return AreaExamen::query()->where('cod_convocatoria', $this->cod_convocatoria)
            ->where('sigla_cargo', $this->sigla_cargo);
    }
}
