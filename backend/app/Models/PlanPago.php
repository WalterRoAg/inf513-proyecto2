<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanPago extends Model
{
    protected $table = 'plan_pago';
    public $timestamps = false;
    protected $primaryKey = 'cod_plan';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['activo' => 'boolean'];

    public function transacciones()
    {
        return $this->hasMany(PagoTransaccion::class, 'cod_plan', 'cod_plan');
    }
}
