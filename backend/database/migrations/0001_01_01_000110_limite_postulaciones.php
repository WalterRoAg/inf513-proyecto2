<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION fn_validar_max_postulaciones() RETURNS TRIGGER AS $$
DECLARE
    v_max INTEGER;
BEGIN
    SELECT LEAST(max_postulaciones, 4) INTO v_max FROM convocatoria
      WHERE cod_convocatoria = NEW.cod_convocatoria FOR UPDATE;
    IF (SELECT COUNT(*) FROM postulacion
        WHERE cod_convocatoria = NEW.cod_convocatoria AND postulante_ci = NEW.postulante_ci) >= v_max THEN
        RAISE EXCEPTION 'Se ha alcanzado el máximo de postulaciones por convocatoria';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION fn_validar_max_postulaciones() RETURNS TRIGGER AS $$
DECLARE
    v_max INTEGER;
BEGIN
    SELECT LEAST(max_postulaciones, 4) INTO v_max FROM convocatoria
      WHERE cod_convocatoria = NEW.cod_convocatoria FOR UPDATE;
    IF EXISTS (
        SELECT 1 FROM unnest(ARRAY['PRESENCIAL','VIRTUAL']) AS m(modalidad)
        WHERE NEW.modalidad IN (m.modalidad, 'AMBAS')
          AND (SELECT COUNT(*) FROM postulacion p WHERE p.cod_convocatoria = NEW.cod_convocatoria
            AND p.postulante_ci = NEW.postulante_ci AND p.id IS DISTINCT FROM NEW.id
            AND p.modalidad IN (m.modalidad, 'AMBAS')) >= v_max
    ) THEN
        RAISE EXCEPTION 'Se ha alcanzado el máximo de postulaciones por convocatoria y modalidad';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
    }
};
