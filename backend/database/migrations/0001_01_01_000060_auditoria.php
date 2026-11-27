<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE bitacora_auditoria (
    id BIGSERIAL PRIMARY KEY,
    fecha TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    usuario_ci VARCHAR(20) REFERENCES usuario(ci) ON DELETE SET NULL,
    correo_intento VARCHAR(160),
    ip_origen VARCHAR(45),
    accion VARCHAR(80) NOT NULL, -- 'LOGIN_OK', 'LOGIN_FAIL', 'POSTULAR', 'PAGAR', 'CALIFICAR'
    recurso VARCHAR(150) NOT NULL,
    entidad VARCHAR(80),
    entidad_id VARCHAR(80),
    detalle JSONB
);

CREATE TABLE visita_pagina (
    ruta VARCHAR(150) PRIMARY KEY,
    titulo VARCHAR(100),
    contador BIGINT NOT NULL DEFAULT 0,
    ultima_visita TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE visita_pagina;
DROP TABLE bitacora_auditoria;
SQL);
    }
};
