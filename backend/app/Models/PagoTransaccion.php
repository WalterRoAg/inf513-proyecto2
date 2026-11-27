<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PagoTransaccion extends Model
{
    protected $table = 'pago_transaccion';
    public $timestamps = false;
    protected $casts = ['fecha_pago' => 'datetime'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_ci', 'ci');
    }

    public function postulacion()
    {
        return $this->belongsTo(Postulacion::class, 'postulacion_id', 'id');
    }

    public function plan()
    {
        return $this->belongsTo(PlanPago::class, 'cod_plan', 'cod_plan');
    }

    public function metodoPago()
    {
        return $this->belongsTo(MetodoPago::class, 'metodo_pago_id', 'id');
    }

    public function cuotas()
    {
        return $this->hasMany(CuotaPago::class, 'transaccion_id', 'id');
    }
}
