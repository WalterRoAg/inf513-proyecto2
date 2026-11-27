# SDD Fase 3: Módulo de Pagos (Stripe y Planes), Auditoría Web, Dashboard y Contador de Visitas

**Prerrequisitos:** Haber completado y verificado `docs/sdd/01_BASE_DE_DATOS_Y_MODELOS.md` y `docs/sdd/02_API_REST_Y_REGLAS_NEGOCIO.md`, respetando estrictamente `AGENTS.md`.

**Objetivo de la Fase 3:** Implementar en `/backend` los módulos transversales y financieros exigidos por el docente:
1. **CU9 — Módulo de Pagos Electrónicos (`PagoController` + `StripeService`):** Gestión de métodos de pago por usuario, procesamiento de pagos únicos (formulario de inscripción vía Stripe) y planes de pago en cuotas.
2. **CU7 — Auditoría de Calificaciones y Bitácora Web (`AuditoriaController`):** Consulta filtrable de logins exitosos/fallidos, IPs, tráfico y trazabilidad de calificaciones.
3. **CU8 — Estadísticas del Negocio y Acceso (`DashboardController`):** Métricas consolidadas listas para graficar en React (Recharts).
4. **Contador de Visitas Persistente (`VisitaController`):** Incremento atómico por ruta web para mostrar en el Footer.

---

## 1. CU9: Módulo de Pagos Electrónicos (`StripeService` y `PagoController`)

**Middleware base:** `auth:sanctum`, `role.menu:MENU_PAGOS,read|write`.

### 1.1 Arquitectura de `app/Services/StripeService.php`

Para garantizar que el módulo funcione **tanto con claves reales de Stripe en modo Test (`sk_test_...`) como en modo simulado sin internet o sin cuenta activa durante la defensa**, `StripeService` debe implementar una estrategia dual controlada por `.env`:

* Variables en `.env`:
  ```env
  STRIPE_MODE=simulated   # 'test' para API real de Stripe Test Mode, 'simulated' para pasarela simulada
  STRIPE_KEY=pk_test_...
  STRIPE_SECRET=sk_test_...
  STRIPE_CURRENCY=bob
  ```
* **Modo `test` (si `STRIPE_MODE === 'test'` y `STRIPE_SECRET` no está vacío):**
  * Usar `Illuminate\Support\Facades\Http` (sin obligar a librerías pesadas) o el SDK `stripe/stripe-php` contra `https://api.stripe.com/v1/payment_intents` con autenticación Bearer `STRIPE_SECRET`.
  * Crear el `PaymentIntent` con `amount` en centavos (`(int) round($monto * 100)`), `currency = 'bob'` (o `'usd'` si la cuenta Stripe Test no soporta BOB), `confirm = true`, `payment_method = 'pm_card_visa'` (o el `stripe_payment_method_id` guardado), y `automatic_payment_methods[enabled] = false`.
  * Si Stripe devuelve error de red o tarjeta rechazada, capturar el mensaje y retornarlo en español.
* **Modo `simulated` (por defecto si no hay `STRIPE_SECRET`):**
  * Simular la validación de tarjeta/método: si `ultimos_digitos === '0002'` simular tarjeta rechazada (`estado = 'FALLIDO'`, mensaje `"Tarjeta rechazada por fondos insuficientes (simulación Stripe)."`), para cualquier otro valor aprobar el cobro y generar un identificador realista `pi_sim_` + 20 caracteres alfanuméricos.
* **Contrato de retorno de `StripeService::procesarCobro(...)`:**
  ```php
  [
      'exito' => true, // o false
      'payment_intent_id' => 'pi_sim_abc123...' , // o pi_3Qx... real de Stripe
      'estado' => 'PAGADO', // o 'FALLIDO'
      'modo' => 'simulated', // o 'stripe_test'
      'mensaje' => 'Pago procesado correctamente.'
  ]
  ```

### 1.2 Endpoints de Métodos de Pago (por usuario)

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/pagos/metodos` | Auth | Lista los métodos de pago del usuario autenticado (`usuario_ci = auth()->user()->ci`). |
| `POST` | `/api/pagos/metodos` | Auth | Registra un nuevo método de pago (`TARJETA_STRIPE`, `QR`, `TRANSFERENCIA`). |
| `PATCH` | `/api/pagos/metodos/{id}/predeterminado` | Auth | Marca el método como `predeterminado = true` y pone en `false` los demás del mismo usuario. |
| `DELETE` | `/api/pagos/metodos/{id}` | Auth | Elimina un método de pago propio (validar pertenencia por `usuario_ci`). |

**Validación `StoreMetodoPagoRequest` (mensajes en español):**
* `tipo`: `required|in:TARJETA_STRIPE,QR,TRANSFERENCIA`
* `marca`: `required_if:tipo,TARJETA_STRIPE|nullable|string|max:30` (ej. `Visa`, `Mastercard`)
* `ultimos_digitos`: `required_if:tipo,TARJETA_STRIPE|nullable|digits:4`
* `stripe_payment_method_id`: `nullable|string|max:120` (si es vacío y `tipo === 'TARJETA_STRIPE'`, autogenerar `pm_sim_` + 16 caracteres)
* `predeterminado`: `boolean`
* **Seguridad:** NUNCA almacenar número completo de tarjeta ni CVV en la base de datos.

### 1.3 Endpoints de Planes de Pago (`plan_pago`)

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/pagos/planes` | Auth | Lista planes de pago activos (`PLAN-CONTADO`, `PLAN-2-CUOTAS`, etc.). |
| `POST` | `/api/pagos/planes` | `ADMIN`/`DECANO`/`VICEDECANO` | Crea un nuevo plan de pagos con PK `cod_plan` (en mayúsculas), `nombre`, `numero_cuotas` ($\ge 1$), `descripcion`. |
| `PUT` | `/api/pagos/planes/{cod_plan}` | `ADMIN`/`DECANO`/`VICEDECANO` | Actualiza nombre, descripción o estado `activo` del plan. |

### 1.4 Endpoints de Transacciones y Cuotas (`pago_transaccion` y `cuota_pago`)

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/pagos/transacciones` | Auth | Si es `POSTULANTE`, devuelve solo sus transacciones con `cuotas`, `plan`, `metodoPago` y `postulacion`. Si es `DECANO`/`VICEDECANO`/`ADMIN`, devuelve todas con filtros `?estado=`, `?usuario_ci=`, `?cod_convocatoria=`. |
| `POST` | `/api/pagos/procesar` | Auth (`POSTULANTE` / Autoridad) | Procesa el pago de inscripción de una `postulacion_id` bajo un `cod_plan` y `metodo_pago_id`. |
| `POST` | `/api/pagos/cuotas/{id}/pagar` | Auth | Paga una cuota individual pendiente de un plan en cuotas usando Stripe. |
| `GET` | `/api/pagos/transacciones/{id}/comprobante` | Auth | Retorna el JSON estructurado del comprobante de pago (código de transacción, `stripe_payment_intent_id`, postulante, convocatoria, cargo, monto, fecha y detalle de cuotas) para impresión/descarga en React. |

### 1.5 Reglas de Negocio de `POST /api/pagos/procesar`

**Payload esperado (`ProcesarPagoRequest`):**
```json
{
  "postulacion_id": 1,
  "cod_plan": "PLAN-CONTADO",
  "metodo_pago_id": 1
}
```

**Flujo transaccional obligatorio:**
1. Verificar que la `postulacion` existe, pertenece a `auth()->user()->ci` (o que el usuario es autoridad) y está en estado `PENDIENTE_PAGO`. Si ya fue pagada (`REGISTRADA`, `HABILITADO`, etc.), responder `422`: *"Esta postulación ya cuenta con un pago registrado."*
2. Obtener `monto_total` desde `convocatoria.costo_inscripcion` de esa postulación.
3. Verificar que `cod_plan` existe y está `activo = true`, y que `metodo_pago_id` pertenece al usuario autenticado.
4. Calcular el monto de la primera cuota:
   * Si `plan.numero_cuotas == 1` (`PLAN-CONTADO`): `monto_cuota_1 = monto_total`.
   * Si `plan.numero_cuotas > 1` (ej. `PLAN-2-CUOTAS`): dividir `monto_total / numero_cuotas` redondeado a 2 decimales, ajustando cualquier residuo de centavos en la última cuota.
5. Invocar `StripeService::procesarCobro($monto_cuota_1, 'BOB', $metodoPago, "Inscripción Auxiliatura #{$postulacion->id}")`.
6. Dentro de `DB::transaction(...)`:
   * Insertar `pago_transaccion` con `stripe_payment_intent_id` devuelto por Stripe:
     * Si el cobro **falló**: guardar `estado = 'FALLIDO'`, registrar `PAGO_FALLIDO` en `bitacora_auditoria` y retornar HTTP `402` o `422` con el mensaje de error en español.
     * Si el cobro **fue exitoso**:
       * Si `numero_cuotas == 1`: guardar `pago_transaccion.estado = 'PAGADO'` y crear 1 registro en `cuota_pago` (`numero_cuota = 1`, `estado = 'PAGADA'`, `pagado_en = now()`).
       * Si `numero_cuotas > 1`: guardar `pago_transaccion.estado = 'PENDIENTE'` (hasta completar todas las cuotas), crear la cuota 1 como `'PAGADA'` (`pagado_en = now()`) y las cuotas $2 \dots N$ como `'PENDIENTE'` con `fecha_vencimiento = today()->addMonths($i - 1)`.
       * **Habilitación automática de postulación:** Actualizar `postulacion.estado = 'REGISTRADA'` para que quede lista para evaluación de requisitos (CU4).
       * Registrar evento `PAGO_EXITOSO` en `bitacora_auditoria` con `entidad = 'pago_transaccion'`, `entidad_id = transaccion.id` y detalle JSON.

### 1.6 Reglas de Negocio de `POST /api/pagos/cuotas/{id}/pagar`

1. Verificar que la cuota existe, pertenece a una transacción del usuario autenticado (o autoridad) y su estado es `PENDIENTE` o `VENCIDA`.
2. Procesar el cobro del `cuota.monto` con `StripeService`.
3. Marcar `cuota.estado = 'PAGADA'` y `cuota.pagado_en = now()`.
4. Verificar si ya no quedan cuotas pendientes para esa `transaccion_id`; si todas están pagadas, actualizar `pago_transaccion.estado = 'PAGADO'`.
5. Registrar en `bitacora_auditoria` (`PAGO_CUOTA`).

---

## 2. CU7: Auditoría de Calificaciones y Bitácora Web (`AuditoriaController`)

**Middleware:** `auth:sanctum`, `role.menu:MENU_AUDITORIA,read` (roles `ADMIN`, `DECANO`, `VICEDECANO`).

| Método | Ruta | Descripción |
| :--- | :--- | :--- |
| `GET` | `/api/auditoria` | Lista paginada (`per_page=20`) de `bitacora_auditoria` ordenada por `fecha DESC`. |
| `GET` | `/api/auditoria/resumen` | Resumen de seguridad y tráfico para tarjetas superiores de la vista de Auditoría. |

**Filtros soportados en `GET /api/auditoria`:**
* `?accion=` (ej. `LOGIN_OK`, `LOGIN_FAIL`, `ACCESO_DENEGADO`, `PAGO_EXITOSO`, `CALIFICAR`, `POSTULAR`)
* `?usuario_ci=`
* `?ip_origen=`
* `?entidad=` (ej. `merito`, `examen`, `postulacion`, `documento_normativo`, `pago_transaccion`)
* `?fecha_desde=YYYY-MM-DD` y `?fecha_hasta=YYYY-MM-DD`
* `?q=` (búsqueda libre en `correo_intento`, `recurso`, `accion` o `entidad_id`)

**Estructura de `GET /api/auditoria/resumen`:**
```json
{
  "ok": true,
  "mensaje": "Resumen de auditoría.",
  "data": {
    "logins_exitosos": 42,
    "logins_fallidos": 5,
    "accesos_denegados": 2,
    "top_recursos": [
      { "recurso": "/api/convocatorias", "total": 85 },
      { "recurso": "/api/postulaciones", "total": 60 }
    ],
    "ips_fallidas_recientes": [
      { "ip_origen": "127.0.0.1", "intentos": 3, "ultimo_intento": "2026-11-26T15:00:00Z" }
    ]
  }
}
```

---

## 3. CU8: Estadísticas del Negocio y Acceso (`DashboardController`)

**Middleware:** `auth:sanctum`, `role.menu:MENU_DASHBOARD,read`.

| Método | Ruta | Descripción |
| :--- | :--- | :--- |
| `GET` | `/api/dashboard/estadisticas` | Retorna KPIs y series de datos para gráficos Recharts, adaptados al rol del usuario. |

**Estructura de respuesta para `ADMIN`, `DECANO` y `VICEDECANO`:**
```json
{
  "ok": true,
  "mensaje": "Estadísticas generadas correctamente.",
  "data": {
    "kpis": {
      "convocatorias_abiertas": 3,
      "total_postulaciones": 18,
      "postulantes_habilitados": 10,
      "plazas_asignadas": 4,
      "recaudacion_total_bob": 900.00,
      "total_visitas_sitio": 245
    },
    "postulaciones_por_estado": [
      { "estado": "PENDIENTE_PAGO", "total": 2 },
      { "estado": "REGISTRADA", "total": 4 },
      { "estado": "HABILITADO", "total": 8 },
      { "estado": "GANADOR", "total": 4 }
    ],
    "plazas_por_convocatoria": [
      { "cod_convocatoria": "CONV-01-2026-DOC", "plazas_totales": 20, "cubiertas": 3, "vacantes": 17 }
    ],
    "pagos_por_estado": [
      { "estado": "PAGADO", "cantidad": 15, "monto": 750.00 },
      { "estado": "PENDIENTE", "cantidad": 3, "monto": 150.00 }
    ],
    "paginas_mas_visitadas": [
      { "ruta": "/convocatorias", "titulo": "Convocatorias", "contador": 90 },
      { "ruta": "/dashboard", "titulo": "Dashboard", "contador": 75 }
    ],
    "actividad_accesos_7_dias": [
      { "fecha": "2026-11-20", "exitosos": 10, "fallidos": 1 }
    ]
  }
}
```

* **Para `POSTULANTE`:** Retornar `kpis` propios (`mis_postulaciones`, `mis_habilitadas`, `mis_pagos_pendientes`, `convocatorias_abiertas`, `total_visitas_sitio`) y sus listas resumidas para evitar exponer datos financieros o de terceros.
* **Para `EVALUADOR`:** Retornar `kpis` de sus evaluaciones asignadas (`asignadas_total`, `pendientes_evaluar`, `evaluadas`, `total_visitas_sitio`).

---

## 4. Contador de Visitas Persistente (`VisitaController`)

Requisito obligatorio del docente: **debe mostrarse en el pie de página (Footer) de cada vista del sitio**.

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/visitas/registrar` | Público | Incrementa en +1 el contador de la `ruta` enviada y devuelve el contador actualizado de esa página y el total global del sitio. |
| `GET` | `/api/visitas` | Público | Consulta el contador de una ruta específica (`?ruta=/convocatorias`) sin incrementar, o devuelve el listado completo si no se pasa `ruta`. |

**Implementación atómica en PostgreSQL (`POST /api/visitas/registrar`):**
* Validar `ruta`: `required|string|max:150` (normalizar asegurando que empiece con `/` y sin query strings).
* Validar `titulo`: `nullable|string|max:100`.
* Ejecutar `UPSERT` atómico para evitar condiciones de carrera:
  ```sql
  INSERT INTO visita_pagina (ruta, titulo, contador, ultima_visita)
  VALUES (?, ?, 1, NOW())
  ON CONFLICT (ruta)
  DO UPDATE SET
      contador = visita_pagina.contador + 1,
      titulo = COALESCE(EXCLUDED.titulo, visita_pagina.titulo),
      ultima_visita = NOW()
  RETURNING ruta, titulo, contador, ultima_visita;
  ```
* Calcular además `total_sitio = VisitaPagina::sum('contador')` y devolver:
  ```json
  {
    "ok": true,
    "mensaje": "Visita registrada.",
    "data": {
      "ruta": "/convocatorias",
      "titulo": "Convocatorias y Ofertas",
      "contador": 15,
      "total_sitio": 120
    }
  }
  ```

---

## 5. Criterios de Verificación de la Fase 3

Antes de pasar a la Fase 4, el asistente debe crear y ejecutar pruebas automatizadas (`php artisan test`) que verifiquen:

1. **Métodos de pago:** Un `POSTULANTE` crea una tarjeta Stripe (`ultimos_digitos: 4242`), la marca como predeterminada y la lista correctamente.
2. **Pago Único (`PLAN-CONTADO`):** Al procesar el pago de una postulación en `PENDIENTE_PAGO`, `pago_transaccion.estado` queda `PAGADO`, se crea 1 cuota `PAGADA`, se guarda `stripe_payment_intent_id`, y `postulacion.estado` cambia automáticamente a `REGISTRADA`.
3. **Plan en Cuotas (`PLAN-2-CUOTAS`):** Al procesar con `PLAN-2-CUOTAS`, se crean 2 cuotas (cuota 1 `PAGADA`, cuota 2 `PENDIENTE`), la postulación pasa a `REGISTRADA`, y al pagar la cuota 2 (`POST /api/pagos/cuotas/{id}/pagar`), `pago_transaccion.estado` cambia a `PAGADO`.
4. **Pago Fallido:** Con tarjeta terminada en `0002` en modo `simulated`, el pago se rechaza con mensaje en español, la postulación permanece en `PENDIENTE_PAGO` y se registra `PAGO_FALLIDO` en `bitacora_auditoria`.
5. **Auditoría (CU7):** `GET /api/auditoria` como `DECANO` filtra por `accion=LOGIN_FAIL` y devuelve registros; como `POSTULANTE` responde `403`.
6. **Dashboard (CU8):** `GET /api/dashboard/estadisticas` devuelve todas las series con tipos numéricos válidos sin errores SQL.
7. **Contador de Visitas:** Llamar 2 veces a `POST /api/visitas/registrar` con `ruta: "/convocatorias"` incrementa el contador de `1` a `2` de forma persistente en PostgreSQL.