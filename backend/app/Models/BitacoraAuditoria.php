<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BitacoraAuditoria extends Model
{
    protected $table = 'bitacora_auditoria';
    public $timestamps = false;
    protected $casts = ['fecha' => 'datetime', 'detalle' => 'array'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_ci', 'ci');
    }
}
