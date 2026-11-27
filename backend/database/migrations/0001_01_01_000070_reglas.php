<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE INDEX idx_postulacion_oferta ON postulacion(cod_convocatoria, sigla_cargo);
CREATE INDEX idx_postulacion_postulante ON postulacion(postulante_ci);
CREATE INDEX idx_bitacora_fecha ON bitacora_auditoria(fecha DESC);
CREATE INDEX idx_bitacora_accion ON bitacora_auditoria(accion);
CREATE INDEX idx_pago_usuario ON pago_transaccion(usuario_ci);
CREATE INDEX idx_merito_postulacion ON merito(postulacion_id);
CREATE INDEX idx_examen_postulacion ON examen(postulacion_id);

-- =====================================================================
-- 8. TRIGGERS DE REGLAS DE NEGOCIO
-- =====================================================================

-- 8.1 Control de plazas ofertadas <= plazas_totales de la convocatoria
CREATE OR REPLACE FUNCTION fn_validar_cupo_oferta() RETURNS TRIGGER AS $$
DECLARE
    v_total_convocatoria INTEGER;
    v_suma_actual INTEGER;
BEGIN
    SELECT plazas_totales INTO v_total_convocatoria
    FROM convocatoria WHERE cod_convocatoria = NEW.cod_convocatoria;

    SELECT COALESCE(SUM(plazas), 0) INTO v_suma_actual
    FROM oferta
    WHERE cod_convocatoria = NEW.cod_convocatoria
      AND NOT (cod_convocatoria = NEW.cod_convocatoria AND sigla_cargo = NEW.sigla_cargo);

    IF (v_suma_actual + NEW.plazas) > v_total_convocatoria THEN
        RAISE EXCEPTION 'La suma de plazas ofertadas (%) supera el cupo total de la convocatoria (%)',
            (v_suma_actual + NEW.plazas), v_total_convocatoria;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_validar_cupo_oferta
BEFORE INSERT OR UPDATE ON oferta
FOR EACH ROW EXECUTE FUNCTION fn_validar_cupo_oferta();

-- 8.2 Control de suma de pesos de áreas de examen <= 100
CREATE OR REPLACE FUNCTION fn_validar_peso_areas() RETURNS TRIGGER AS $$
DECLARE
    v_suma NUMERIC(5,2);
BEGIN
    SELECT COALESCE(SUM(peso), 0) INTO v_suma
    FROM area_examen
    WHERE cod_convocatoria = NEW.cod_convocatoria
      AND sigla_cargo = NEW.sigla_cargo
      AND area <> NEW.area;

    IF (v_suma + NEW.peso) > 100 THEN
        RAISE EXCEPTION 'La suma de ponderaciones de áreas (%) no puede superar 100', (v_suma + NEW.peso);
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_validar_peso_areas
BEFORE INSERT OR UPDATE ON area_examen
FOR EACH ROW EXECUTE FUNCTION fn_validar_peso_areas();

-- 8.3 Control de máximo de postulaciones por estudiante en una convocatoria (ej. 4 en docencia)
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

CREATE TRIGGER trg_validar_max_postulaciones
BEFORE INSERT ON postulacion
FOR EACH ROW EXECUTE FUNCTION fn_validar_max_postulaciones();

-- 8.4 Recálculo automático de puntajes (40% méritos + 60% examen)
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

CREATE TRIGGER trg_recalcular_merito
AFTER INSERT OR UPDATE OR DELETE ON merito
FOR EACH ROW EXECUTE FUNCTION fn_recalcular_puntajes();

CREATE TRIGGER trg_recalcular_examen
AFTER INSERT OR UPDATE OR DELETE ON examen
FOR EACH ROW EXECUTE FUNCTION fn_recalcular_puntajes();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER trg_recalcular_examen ON examen;
DROP TRIGGER trg_recalcular_merito ON merito;
DROP TRIGGER trg_validar_max_postulaciones ON postulacion;
DROP TRIGGER trg_validar_peso_areas ON area_examen;
DROP TRIGGER trg_validar_cupo_oferta ON oferta;
DROP FUNCTION fn_recalcular_puntajes();
DROP FUNCTION fn_validar_max_postulaciones();
DROP FUNCTION fn_validar_peso_areas();
DROP FUNCTION fn_validar_cupo_oferta();
DROP INDEX idx_examen_postulacion;
DROP INDEX idx_merito_postulacion;
DROP INDEX idx_pago_usuario;
DROP INDEX idx_bitacora_accion;
DROP INDEX idx_bitacora_fecha;
DROP INDEX idx_postulacion_postulante;
DROP INDEX idx_postulacion_oferta;
SQL);
    }
};
