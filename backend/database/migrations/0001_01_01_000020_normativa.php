<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE documento_normativo (
    cod_documento VARCHAR(30) PRIMARY KEY, -- ej: 'RES-021-2023', 'CONV-01-2026', 'CONV-02-2026'
    titulo VARCHAR(200) NOT NULL,
    descripcion TEXT,
    nombre_archivo VARCHAR(180) NOT NULL,
    ruta_archivo TEXT NOT NULL,
    version INTEGER NOT NULL DEFAULT 1,
    sha256 CHAR(64),
    actualizado_por_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    activo BOOLEAN NOT NULL DEFAULT TRUE
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE documento_normativo;
SQL);
    }
};
