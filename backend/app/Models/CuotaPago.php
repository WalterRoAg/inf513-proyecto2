<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CuotaPago extends Model
{
    protected $table = 'cuota_pago';
    public $timestamps = false;
    protected $casts = ['fecha_vencimiento' => 'date', 'pagado_en' => 'datetime'];

    public function transaccion()
    {
        return $this->belongsTo(PagoTransaccion::class, 'transaccion_id', 'id');
    }
}
