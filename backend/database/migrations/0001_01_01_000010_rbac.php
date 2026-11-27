<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE rol (
    cod_rol VARCHAR(20) PRIMARY KEY, -- 'ADMIN', 'DECANO', 'VICEDECANO', 'EVALUADOR', 'POSTULANTE'
    nombre VARCHAR(60) NOT NULL,
    descripcion VARCHAR(200)
);

CREATE TABLE usuario (
    ci VARCHAR(20) PRIMARY KEY CHECK (ci ~ '^[0-9]+$'),
    registro VARCHAR(20) UNIQUE,
    nombres VARCHAR(100) NOT NULL,
    apellidos VARCHAR(120) NOT NULL,
    correo VARCHAR(160) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    telefono VARCHAR(30),
    cod_rol VARCHAR(20) NOT NULL REFERENCES rol(cod_rol),
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    tema_preferido VARCHAR(20) NOT NULL DEFAULT 'adultos'
        CHECK (tema_preferido IN ('ninos', 'jovenes', 'adultos')),
    modo_oscuro BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE menu_item (
    cod_menu VARCHAR(40) PRIMARY KEY,
    titulo VARCHAR(80) NOT NULL,
    ruta_frontend VARCHAR(120) NOT NULL,
    icono VARCHAR(50),
    orden INTEGER NOT NULL DEFAULT 0,
    activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE rol_menu (
    cod_rol VARCHAR(20) NOT NULL REFERENCES rol(cod_rol) ON DELETE CASCADE,
    cod_menu VARCHAR(40) NOT NULL REFERENCES menu_item(cod_menu) ON DELETE CASCADE,
    puede_leer BOOLEAN NOT NULL DEFAULT TRUE,
    puede_escribir BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (cod_rol, cod_menu)
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE rol_menu;
DROP TABLE menu_item;
DROP TABLE usuario;
DROP TABLE rol;
SQL);
    }
};
