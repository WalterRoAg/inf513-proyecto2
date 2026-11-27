<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetodoPago extends Model
{
    protected $table = 'metodo_pago';
    public $timestamps = false;
    protected $casts = ['creado_en' => 'datetime', 'predeterminado' => 'boolean'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_ci', 'ci');
    }
}
