<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rol extends Model
{
    protected $table = 'rol';
    public $timestamps = false;
    protected $primaryKey = 'cod_rol';
    public $incrementing = false;
    protected $keyType = 'string';

    public function usuarios()
    {
        return $this->hasMany(Usuario::class, 'cod_rol', 'cod_rol');
    }

    public function menus()
    {
        return $this->belongsToMany(MenuItem::class, 'rol_menu', 'cod_rol', 'cod_menu')
            ->withPivot('puede_leer', 'puede_escribir');
    }
}
