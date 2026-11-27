<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE intento_cobro (
    id UUID PRIMARY KEY,
    tipo VARCHAR(15) NOT NULL CHECK (tipo IN ('INSCRIPCION', 'CUOTA')),
    estado VARCHAR(15) NOT NULL CHECK (estado IN ('RESERVADO', 'PENDIENTE', 'CONFIRMADO', 'FALLIDO')),
    transaccion_id BIGINT NOT NULL REFERENCES pago_transaccion(id),
    postulacion_id BIGINT REFERENCES postulacion(id),
    cuota_id BIGINT REFERENCES cuota_pago(id),
    actor_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    titular_ci VARCHAR(20) NOT NULL REFERENCES usuario(ci),
    metodo_id BIGINT REFERENCES metodo_pago(id) ON DELETE SET NULL,
    clave_cliente VARCHAR(255),
    huella CHAR(64) NOT NULL,
    moneda_proveedor VARCHAR(3) NOT NULL,
    monto_bob_centavos BIGINT NOT NULL CHECK (monto_bob_centavos > 0),
    unidades_proveedor BIGINT NOT NULL CHECK (unidades_proveedor > 0),
    tasa NUMERIC(24,12) NOT NULL CHECK (tasa > 0),
    modo VARCHAR(15) NOT NULL CHECK (modo IN ('simulated', 'stripe_test')),
    cuenta CHAR(64) NOT NULL,
    payment_intent_id VARCHAR(120),
    datos JSONB NOT NULL,
    mensaje TEXT,
    generacion INTEGER NOT NULL DEFAULT 0,
    ocupado_hasta TIMESTAMPTZ,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CHECK ((tipo = 'INSCRIPCION' AND postulacion_id IS NOT NULL AND cuota_id IS NULL)
        OR (tipo = 'CUOTA' AND cuota_id IS NOT NULL AND postulacion_id IS NULL)),
    UNIQUE (actor_ci, tipo, clave_cliente),
    UNIQUE (modo, cuenta, payment_intent_id)
);
CREATE UNIQUE INDEX intento_inscripcion_activo ON intento_cobro(postulacion_id)
    WHERE tipo = 'INSCRIPCION' AND estado <> 'FALLIDO';
CREATE UNIQUE INDEX intento_cuota_activo ON intento_cobro(cuota_id)
    WHERE tipo = 'CUOTA' AND estado <> 'FALLIDO';
CREATE UNIQUE INDEX cuota_numero_por_transaccion ON cuota_pago(transaccion_id, numero_cuota);
CREATE UNIQUE INDEX metodo_predeterminado_por_usuario ON metodo_pago(usuario_ci) WHERE predeterminado;
SQL);
    }

    public function down(): void
    {
        if (DB::table('intento_cobro')->exists()) {
            throw new RuntimeException('Conserve el registro de intentos al revertir el código de pagos.');
        }

        DB::unprepared('DROP TABLE intento_cobro; DROP INDEX cuota_numero_por_transaccion; DROP INDEX metodo_predeterminado_por_usuario;');
    }
};
