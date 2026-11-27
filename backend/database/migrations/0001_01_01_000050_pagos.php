<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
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
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE cuota_pago;
DROP TABLE pago_transaccion;
DROP TABLE plan_pago;
DROP TABLE metodo_pago;
SQL);
    }
};
