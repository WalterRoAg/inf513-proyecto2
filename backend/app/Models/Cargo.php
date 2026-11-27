<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cargo extends Model
{
    protected $table = 'cargo';
    public $timestamps = false;
    protected $primaryKey = 'sigla';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['activo' => 'boolean'];

    public function ofertas()
    {
        return $this->hasMany(Oferta::class, 'sigla_cargo', 'sigla');
    }
}
