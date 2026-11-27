<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE postulacion (
    id BIGSERIAL PRIMARY KEY,
    cod_convocatoria VARCHAR(30) NOT NULL,
    sigla_cargo VARCHAR(25) NOT NULL,
    postulante_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    modalidad VARCHAR(20) NOT NULL DEFAULT 'PRESENCIAL'
        CHECK (modalidad IN ('PRESENCIAL', 'VIRTUAL', 'AMBAS')),
    estado VARCHAR(30) NOT NULL DEFAULT 'PENDIENTE_PAGO'
        CHECK (estado IN ('PENDIENTE_PAGO','REGISTRADA','HABILITADO','INHABILITADO','GANADOR')),
    observacion TEXT,
    puntaje_meritos NUMERIC(7,2) NOT NULL DEFAULT 0 CHECK (puntaje_meritos BETWEEN 0 AND 100),
    puntaje_examen NUMERIC(7,2) NOT NULL DEFAULT 0 CHECK (puntaje_examen BETWEEN 0 AND 100),
    puntaje_final NUMERIC(7,2) NOT NULL DEFAULT 0 CHECK (puntaje_final BETWEEN 0 AND 100),
    plaza_asignada BOOLEAN NOT NULL DEFAULT FALSE,
    evaluacion_version BIGINT NOT NULL DEFAULT 0,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (cod_convocatoria, postulante_ci, sigla_cargo),
    FOREIGN KEY (cod_convocatoria, sigla_cargo) REFERENCES oferta(cod_convocatoria, sigla_cargo),
    CHECK (plaza_asignada = (estado = 'GANADOR'))
);

CREATE TABLE expediente (
    id BIGSERIAL PRIMARY KEY,
    postulacion_id BIGINT NOT NULL REFERENCES postulacion(id) ON DELETE CASCADE,
    descripcion VARCHAR(200) NOT NULL, -- ej: 'Carta solicitud', 'Formulario CPD', 'CI', 'Histórico', 'Cert. Autonomía'
    nombre_archivo VARCHAR(180) NOT NULL,
    ruta_archivo TEXT NOT NULL,
    tipo_mime VARCHAR(120) DEFAULT 'application/pdf',
    sha256 CHAR(64),
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE asignacion_evaluador (
    id BIGSERIAL PRIMARY KEY,
    postulacion_id BIGINT NOT NULL REFERENCES postulacion(id) ON DELETE CASCADE,
    evaluador_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    tipo VARCHAR(80) NOT NULL, -- 'REQUISITOS', 'MERITOS', 'EXAMEN' o nombre de área
    UNIQUE (postulacion_id, evaluador_ci, tipo)
);

CREATE TABLE evaluacion_requisito (
    id BIGSERIAL PRIMARY KEY,
    postulacion_id BIGINT NOT NULL REFERENCES postulacion(id) ON DELETE CASCADE,
    requisito VARCHAR(200) NOT NULL,
    cumple BOOLEAN NOT NULL,
    observacion TEXT,
    evaluador_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    fecha TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE merito (
    id BIGSERIAL PRIMARY KEY,
    postulacion_id BIGINT NOT NULL REFERENCES postulacion(id) ON DELETE CASCADE,
    criterio VARCHAR(200) NOT NULL,
    puntaje NUMERIC(7,2) NOT NULL CHECK (puntaje BETWEEN 0 AND 100),
    observacion TEXT,
    evaluador_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    fecha TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE examen (
    id BIGSERIAL PRIMARY KEY,
    postulacion_id BIGINT NOT NULL REFERENCES postulacion(id) ON DELETE CASCADE,
    area VARCHAR(80) NOT NULL DEFAULT 'general',
    puntaje NUMERIC(7,2) NOT NULL CHECK (puntaje BETWEEN 0 AND 100),
    observacion TEXT,
    evaluador_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    fecha TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE desempate (
    postulacion_id BIGINT PRIMARY KEY REFERENCES postulacion(id) ON DELETE CASCADE,
    evaluacion_version BIGINT NOT NULL,
    puntaje NUMERIC(7,2) NOT NULL,
    prioridad INTEGER NOT NULL CHECK (prioridad > 0),
    justificacion VARCHAR(500) NOT NULL CHECK (LENGTH(BTRIM(justificacion)) >= 10),
    resuelto_por_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    fecha TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE desempate;
DROP TABLE examen;
DROP TABLE merito;
DROP TABLE evaluacion_requisito;
DROP TABLE asignacion_evaluador;
DROP TABLE expediente;
DROP TABLE postulacion;
SQL);
    }
};
