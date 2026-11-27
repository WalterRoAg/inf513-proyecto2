<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoNormativo extends Model
{
    protected $table = 'documento_normativo';
    public $timestamps = false;
    protected $primaryKey = 'cod_documento';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['actualizado_en' => 'datetime', 'activo' => 'boolean'];

    public function actualizadoPor()
    {
        return $this->belongsTo(Usuario::class, 'actualizado_por_ci', 'ci');
    }
}
