<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasApiTokens;

    protected $hidden = ['password'];
    protected $table = 'usuario';
    public $timestamps = false;
    protected $primaryKey = 'ci';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['activo' => 'boolean', 'modo_oscuro' => 'boolean', 'creado_en' => 'datetime'];

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'cod_rol', 'cod_rol');
    }

    public function postulaciones()
    {
        return $this->hasMany(Postulacion::class, 'postulante_ci', 'ci');
    }

    public function metodosPago()
    {
        return $this->hasMany(MetodoPago::class, 'usuario_ci', 'ci');
    }

    public function pagos()
    {
        return $this->hasMany(PagoTransaccion::class, 'usuario_ci', 'ci');
    }
}
