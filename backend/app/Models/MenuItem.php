<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuItem extends Model
{
    protected $table = 'menu_item';
    public $timestamps = false;
    protected $primaryKey = 'cod_menu';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['activo' => 'boolean'];

    public function roles()
    {
        return $this->belongsToMany(Rol::class, 'rol_menu', 'cod_menu', 'cod_rol')
            ->withPivot('puede_leer', 'puede_escribir');
    }
}
