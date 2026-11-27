-- =====================================================================
-- SISTEMA WEB DE SELECCIÓN DE AUXILIARES - FICCT / UAGRM (INF513 - P2)
-- Motor: PostgreSQL 15+
-- Total de tablas: 22
-- =====================================================================

-- Limpieza opcional para recrear desde cero en entorno de pruebas
-- DROP SCHEMA public CASCADE; CREATE SCHEMA public;

-- =====================================================================
-- 1. SEGURIDAD, RBAC Y MENÚ DINÁMICO (4 tablas)
-- =====================================================================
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

-- =====================================================================
-- 2. DOCUMENTOS NORMATIVOS / RESOLUCIONES PDF (1 tabla)
-- =====================================================================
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

-- =====================================================================
-- 3. CONVOCATORIAS, CARGOS/MATERIAS Y OFERTAS (4 tablas)
-- =====================================================================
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

-- =====================================================================
-- 4. POSTULACIONES, EXPEDIENTES Y EVALUACIÓN (7 tablas)
-- =====================================================================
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

-- =====================================================================
-- 5. CU9: MÓDULO DE PAGOS ELECTRÓNICOS - STRIPE Y PLANES (4 tablas)
-- =====================================================================
CREATE TABLE metodo_pago (
    id BIGSERIAL PRIMARY KEY,
    usuario_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci) ON DELETE CASCADE,
    tipo VARCHAR(30) NOT NULL CHECK (tipo IN ('TARJETA_STRIPE', 'QR', 'TRANSFERENCIA')),
    marca VARCHAR(30), -- 'Visa', 'Mastercard'
    ultimos_digitos CHAR(4),
    stripe_payment_method_id VARCHAR(120),
    predeterminado BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE plan_pago (
    cod_plan VARCHAR(30) PRIMARY KEY, -- ej: 'PLAN-CONTADO', 'PLAN-2-CUOTAS'
    nombre VARCHAR(100) NOT NULL,
    numero_cuotas INTEGER NOT NULL CHECK (numero_cuotas >= 1),
    descripcion VARCHAR(200),
    activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE pago_transaccion (
    id BIGSERIAL PRIMARY KEY,
    usuario_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    postulacion_id BIGINT REFERENCES postulacion(id) ON DELETE SET NULL,
    cod_plan VARCHAR(30) NOT NULL REFERENCES plan_pago(cod_plan),
    metodo_pago_id BIGINT REFERENCES metodo_pago(id) ON DELETE SET NULL,
    monto_total NUMERIC(10,2) NOT NULL CHECK (monto_total >= 0),
    moneda CHAR(3) NOT NULL DEFAULT 'BOB',
    estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE'
        CHECK (estado IN ('PENDIENTE', 'PAGADO', 'FALLIDO', 'REEMBOLSADO')),
    stripe_payment_intent_id VARCHAR(120),
    fecha_pago TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE cuota_pago (
    id BIGSERIAL PRIMARY KEY,
    transaccion_id BIGINT NOT NULL REFERENCES pago_transaccion(id) ON DELETE CASCADE,
    numero_cuota INTEGER NOT NULL CHECK (numero_cuota >= 1),
    monto NUMERIC(10,2) NOT NULL CHECK (monto > 0),
    fecha_vencimiento DATE NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE'
        CHECK (estado IN ('PENDIENTE', 'PAGADA', 'VENCIDA')),
    pagado_en TIMESTAMPTZ
);

-- =====================================================================
-- 6. AUDITORÍA WEB Y CONTADOR DE VISITAS (2 tablas)
-- =====================================================================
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

-- =====================================================================
-- 7. ÍNDICES DE RENDIMIENTO
-- =====================================================================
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

-- =====================================================================
-- 9. DATOS INICIALES (SEEDS BASE PARA ARRANCAR)
-- =====================================================================
INSERT INTO rol (cod_rol, nombre, descripcion) VALUES
('ADMIN', 'Administrador', 'Gestión técnica total del sistema'),
('DECANO', 'Decano', 'Máxima autoridad facultativa'),
('VICEDECANO', 'Vicedecano', 'Autoridad académica de convocatorias'),
('EVALUADOR', 'Evaluador', 'Comisión evaluadora de requisitos, méritos y exámenes'),
('POSTULANTE', 'Postulante', 'Estudiante aspirante a auxiliatura');

INSERT INTO plan_pago (cod_plan, nombre, numero_cuotas, descripcion) VALUES
('PLAN-CONTADO', 'Pago Único de Inscripción', 1, 'Pago completo del formulario de postulación vía Stripe'),
('PLAN-2-CUOTAS', 'Plan en 2 Cuotas', 2, 'Fraccionamiento en dos cuotas mensuales');

INSERT INTO menu_item (cod_menu, titulo, ruta_frontend, icono, orden) VALUES
('MENU_DASHBOARD', 'Dashboard y Estadísticas', '/dashboard', 'BarChart3', 1),
('MENU_CONVOCATORIAS', 'Convocatorias y Ofertas', '/convocatorias', 'Megaphone', 2),
('MENU_DOCUMENTOS', 'Resoluciones y PDFs', '/documentos', 'FileText', 3),
('MENU_POSTULACIONES', 'Postulaciones', '/postulaciones', 'ClipboardList', 4),
('MENU_EVALUACION', 'Evaluación y Calificaciones', '/evaluacion', 'CheckSquare', 5),
('MENU_RANKING', 'Ranking y Plazas', '/ranking', 'Award', 6),
('MENU_PAGOS', 'Pagos y Planes (Stripe)', '/pagos', 'CreditCard', 7),
('MENU_USUARIOS', 'Usuarios y Roles', '/usuarios', 'Users', 8),
('MENU_AUDITORIA', 'Bitácora de Auditoría', '/auditoria', 'ShieldAlert', 9);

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
