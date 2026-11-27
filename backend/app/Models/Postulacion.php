<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Postulacion extends Model
{
    protected $table = 'postulacion';
    public $timestamps = false;
    protected $casts = ['creado_en' => 'datetime', 'plaza_asignada' => 'boolean'];

    public function convocatoria()
    {
        return $this->belongsTo(Convocatoria::class, 'cod_convocatoria', 'cod_convocatoria');
    }

    public function cargo()
    {
        return $this->belongsTo(Cargo::class, 'sigla_cargo', 'sigla');
    }

    public function postulante()
    {
        return $this->belongsTo(Usuario::class, 'postulante_ci', 'ci');
    }

    public function expedientes()
    {
        return $this->hasMany(Expediente::class, 'postulacion_id', 'id');
    }

    public function requisitos()
    {
        return $this->hasMany(EvaluacionRequisito::class, 'postulacion_id', 'id');
    }

    public function meritos()
    {
        return $this->hasMany(Merito::class, 'postulacion_id', 'id');
    }

    public function examenes()
    {
        return $this->hasMany(Examen::class, 'postulacion_id', 'id');
    }

    public function evaluadores()
    {
        return $this->hasMany(AsignacionEvaluador::class, 'postulacion_id', 'id');
    }

    public function desempate()
    {
        return $this->hasOne(Desempate::class, 'postulacion_id', 'id');
    }

    public function pagos()
    {
        return $this->hasMany(PagoTransaccion::class, 'postulacion_id', 'id');
    }
}
