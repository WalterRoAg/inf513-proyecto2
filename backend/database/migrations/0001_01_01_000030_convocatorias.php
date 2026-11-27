<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE convocatoria (
    cod_convocatoria VARCHAR(30) PRIMARY KEY, -- ej: 'CONV-01-2026-DOC'
    titulo VARCHAR(200) NOT NULL,
    gestion VARCHAR(15) NOT NULL DEFAULT '2026',
    tipo_auxiliatura VARCHAR(30) NOT NULL
        CHECK (tipo_auxiliatura IN ('DOCENCIA_ASIGNATURA', 'DOCENCIA_SALA_COMPUTO', 'LABORATORIO_SERVICIO')),
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    fecha_examen DATE,
    fecha_resultados DATE,
    estado VARCHAR(20) NOT NULL DEFAULT 'BORRADOR'
        CHECK (estado IN ('BORRADOR','ABIERTA','CERRADA','CANCELADA','FINALIZADA')),
    plazas_totales INTEGER NOT NULL CHECK (plazas_totales >= 0),
    max_postulaciones INTEGER NOT NULL DEFAULT 4 CHECK (max_postulaciones >= 1),
    costo_inscripcion NUMERIC(10,2) NOT NULL DEFAULT 50.00 CHECK (costo_inscripcion >= 0),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CHECK (fecha_fin >= fecha_inicio)
);

CREATE TABLE cargo (
    sigla VARCHAR(25) PRIMARY KEY, -- ej: 'INF513', 'MAT302', 'LAB-SALA-COMP'
    nombre VARCHAR(160) NOT NULL,
    carrera_area VARCHAR(100) NOT NULL, -- ej: 'AREA COMUN', 'ING. SISTEMAS', 'LABORATORIOS'
    tipo_cargo VARCHAR(30) NOT NULL DEFAULT 'ASIGNATURA'
        CHECK (tipo_cargo IN ('ASIGNATURA', 'SALA_COMPUTO', 'LABORATORIO')),
    activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE oferta (
    cod_convocatoria VARCHAR(30) NOT NULL REFERENCES convocatoria(cod_convocatoria) ON DELETE CASCADE,
    sigla_cargo VARCHAR(25) NOT NULL REFERENCES cargo(sigla),
    plazas INTEGER NOT NULL CHECK (plazas >= 0),
    PRIMARY KEY (cod_convocatoria, sigla_cargo)
);

CREATE TABLE area_examen (
    cod_convocatoria VARCHAR(30) NOT NULL,
    sigla_cargo VARCHAR(25) NOT NULL,
    area VARCHAR(80) NOT NULL CHECK (area = LOWER(BTRIM(area)) AND LENGTH(area) > 0),
    peso NUMERIC(5,2) NOT NULL CHECK (peso > 0 AND peso <= 100),
    PRIMARY KEY (cod_convocatoria, sigla_cargo, area),
    FOREIGN KEY (cod_convocatoria, sigla_cargo) REFERENCES oferta(cod_convocatoria, sigla_cargo) ON DELETE CASCADE
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE area_examen;
DROP TABLE oferta;
DROP TABLE cargo;
DROP TABLE convocatoria;
SQL);
    }
};
