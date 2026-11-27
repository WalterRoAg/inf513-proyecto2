<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VisitaPagina extends Model
{
    protected $table = 'visita_pagina';
    public $timestamps = false;
    protected $primaryKey = 'ruta';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['ultima_visita' => 'datetime'];
}
