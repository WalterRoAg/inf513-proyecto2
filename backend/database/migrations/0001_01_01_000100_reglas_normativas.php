<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE convocatoria ADD COLUMN hora_cierre TIME NOT NULL DEFAULT '23:59:59.999999';
ALTER TABLE convocatoria ADD COLUMN baremo_meritos JSONB NOT NULL DEFAULT '{}'::jsonb;
ALTER TABLE convocatoria ADD COLUMN ppa_minimo NUMERIC(5,2) CHECK (ppa_minimo BETWEEN 0 AND 100);
ALTER TABLE convocatoria ADD COLUMN semestre_minimo SMALLINT CHECK (semestre_minimo > 0);
ALTER TABLE evaluacion_requisito ADD COLUMN valor_verificado NUMERIC(5,2) CHECK (valor_verificado BETWEEN 0 AND 100);
ALTER TABLE postulacion ADD COLUMN decision_evaluacion VARCHAR(10) CHECK (decision_evaluacion IN ('APROBADO', 'RECHAZADO'));
ALTER TABLE postulacion ADD COLUMN decision_evaluador_ci VARCHAR(20) REFERENCES usuario(ci);
ALTER TABLE desempate ADD COLUMN nota_examen NUMERIC(5,2) CHECK (nota_examen BETWEEN 0 AND 100);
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
CREATE OR REPLACE FUNCTION fn_recalcular_puntajes() RETURNS TRIGGER AS $$
DECLARE
    v_post_id BIGINT;
    v_meritos NUMERIC(7,2);
    v_examen NUMERIC(7,2);
    v_tiene_areas BOOLEAN;
    v_conv VARCHAR(30);
    v_cargo VARCHAR(25);
    v_baremo JSONB;
BEGIN
    v_post_id := COALESCE(NEW.postulacion_id, OLD.postulacion_id);

    SELECT cod_convocatoria, sigla_cargo INTO v_conv, v_cargo
    FROM postulacion WHERE id = v_post_id;

    SELECT baremo_meritos INTO v_baremo FROM convocatoria WHERE cod_convocatoria = v_conv;
    IF v_baremo <> '{}'::jsonb THEN
        SELECT COALESCE(ROUND(SUM(m.puntaje * b.value::numeric / 100), 2), 0) INTO v_meritos
        FROM jsonb_each_text(v_baremo) b
        JOIN LATERAL (
            SELECT puntaje FROM merito WHERE postulacion_id = v_post_id AND criterio = b.key ORDER BY id DESC LIMIT 1
        ) m ON TRUE;
    ELSE
        SELECT COALESCE(ROUND(AVG(puntaje), 2), 0) INTO v_meritos
        FROM merito WHERE postulacion_id = v_post_id;
    END IF;

    -- Verificar si el cargo tiene áreas ponderadas configuradas
    SELECT EXISTS(
        SELECT 1 FROM area_examen WHERE cod_convocatoria = v_conv AND sigla_cargo = v_cargo
    ) INTO v_tiene_areas;

    IF v_tiene_areas THEN
        SELECT COALESCE(ROUND(SUM(e.puntaje * (a.peso / 100.0)), 2), 0) INTO v_examen
        FROM (SELECT lower(area) AS area, AVG(puntaje) AS puntaje FROM examen
              WHERE postulacion_id = v_post_id GROUP BY lower(area)) e
        JOIN area_examen a
          ON a.cod_convocatoria = v_conv
         AND a.sigla_cargo = v_cargo
         AND a.area = e.area;
    ELSE
        SELECT COALESCE(ROUND(AVG(puntaje), 2), 0) INTO v_examen
        FROM examen WHERE postulacion_id = v_post_id;
    END IF;

    UPDATE postulacion
    SET puntaje_meritos = v_meritos,
        puntaje_examen = v_examen,
        puntaje_final = ROUND((v_meritos * 0.40) + (v_examen * 0.60), 2),
        evaluacion_version = evaluacion_version + 1
    WHERE id = v_post_id;

    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);
    }

    public function down(): void
    {
        if (DB::table('postulacion')->whereNotNull('decision_evaluacion')->exists()
            || DB::table('desempate')->whereNotNull('nota_examen')->exists()) {
            throw new RuntimeException('Conserve las decisiones y notas normativas al revertir.');
        }
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION fn_validar_max_postulaciones() RETURNS TRIGGER AS $$
DECLARE
    v_max INTEGER;
    v_actual INTEGER;
BEGIN
    SELECT max_postulaciones INTO v_max
    FROM convocatoria WHERE cod_convocatoria = NEW.cod_convocatoria;

    SELECT COUNT(*) INTO v_actual
    FROM postulacion
    WHERE cod_convocatoria = NEW.cod_convocatoria
      AND postulante_ci = NEW.postulante_ci;

    IF v_actual >= v_max THEN
        RAISE EXCEPTION 'El postulante ya alcanzó el límite de % postulaciones en esta convocatoria', v_max;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
ALTER TABLE desempate DROP COLUMN nota_examen;
ALTER TABLE postulacion DROP COLUMN decision_evaluador_ci, DROP COLUMN decision_evaluacion;
ALTER TABLE evaluacion_requisito DROP COLUMN valor_verificado;
ALTER TABLE convocatoria DROP COLUMN hora_cierre, DROP COLUMN baremo_meritos, DROP COLUMN ppa_minimo, DROP COLUMN semestre_minimo;
CREATE OR REPLACE FUNCTION fn_recalcular_puntajes() RETURNS TRIGGER AS $$
DECLARE
    v_post_id BIGINT;
    v_meritos NUMERIC(7,2);
    v_examen NUMERIC(7,2);
    v_tiene_areas BOOLEAN;
    v_conv VARCHAR(30);
    v_cargo VARCHAR(25);
BEGIN
    v_post_id := COALESCE(NEW.postulacion_id, OLD.postulacion_id);

    SELECT cod_convocatoria, sigla_cargo INTO v_conv, v_cargo
    FROM postulacion WHERE id = v_post_id;

    -- Promedio de méritos (base 0-100)
    SELECT COALESCE(ROUND(AVG(puntaje), 2), 0) INTO v_meritos
    FROM merito WHERE postulacion_id = v_post_id;

    -- Verificar si el cargo tiene áreas ponderadas configuradas
    SELECT EXISTS(
        SELECT 1 FROM area_examen WHERE cod_convocatoria = v_conv AND sigla_cargo = v_cargo
    ) INTO v_tiene_areas;

    IF v_tiene_areas THEN
        SELECT COALESCE(ROUND(SUM(e.puntaje * (a.peso / 100.0)), 2), 0) INTO v_examen
        FROM examen e
        JOIN area_examen a
          ON a.cod_convocatoria = v_conv
         AND a.sigla_cargo = v_cargo
         AND a.area = LOWER(e.area)
        WHERE e.postulacion_id = v_post_id;
    ELSE
        SELECT COALESCE(ROUND(AVG(puntaje), 2), 0) INTO v_examen
        FROM examen WHERE postulacion_id = v_post_id;
    END IF;

    UPDATE postulacion
    SET puntaje_meritos = v_meritos,
        puntaje_examen = v_examen,
        puntaje_final = ROUND((v_meritos * 0.40) + (v_examen * 0.60), 2),
        evaluacion_version = evaluacion_version + 1
    WHERE id = v_post_id;

    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);
    }
};
