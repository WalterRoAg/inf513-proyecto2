# Tasks: Fase 3 — Pagos, auditoría, estadísticas y visitas
<!-- sdd:progress:start -->
## Task Progress

Status: COMPLETED

| Métrica | Cantidad |
| --- | ---: |
| Total de tareas | 13 |
| Tareas realizadas | 13 |
| Tareas por realizar | 0 |
| Tareas bloqueadas | 0 |
| Tareas en progreso | 0 |
| Progreso | 100.0% |

## Registro de tareas

| ID | Estado | Tarea | Evidencia actual |
| --- | --- | --- | --- |
| T1.1 | COMPLETED | [IMPL] Métodos propios y planes activos | 2026-11-26. PostgreSQL 18.0 aplicó la migración y la suite de pagos comprobó métodos propios, predeterminado, planes activos y denegaciones. 5 pruebas y 96 aserciones. |
| T1.2 | COMPLETED | [TEST] Verificar métodos propios y planes activos | 2026-11-26. Segunda conexión esperó el bloqueo y quedó un solo método predeterminado. Permisos y catálogo activo comprobados. PostgreSQL 18: 9 pruebas y 138 aserciones. |
| T2.1 | COMPLETED | [IMPL] Inscripción al contado o con primer abono | 2026-11-26. Contado, primer abono, 402 simulado, cotización de prueba fijada y transición a REGISTRADA verificados. PostgreSQL 18: 9 pruebas y 138 aserciones. |
| T2.2 | COMPLETED | [TEST] Verificar inscripción al contado o con primer abono | 2026-11-26. Contado y plan, centavos, rechazo 402, fallback USD, atribución del operador y reenvíos sin segundos cobros. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0. |
| T3.1 | COMPLETED | [IMPL] Cuotas pendientes y vencimiento | 2026-11-26. Se verificaron fechas a +30 días, VENCIDA después de hoy, titularidad y último abono sin pérdida de estado. PostgreSQL 18: 9 pruebas y 138 aserciones. |
| T3.2 | COMPLETED | [TEST] Verificar cuotas pendientes y vencimiento | 2026-11-26. Vencida después de hoy, método y titularidad, y carreras de la misma cuota y cuotas distintas con una liquidación por obligación. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0. |
| T4.1 | COMPLETED | [IMPL] Conciliación y recuperación de intentos | 2026-11-26. Reanudación consulta el PaymentIntent, recupera una creación perdida y conserva el intento cuando la clave expira. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0. |
| T4.2 | COMPLETED | [TEST] Verificar conciliación y recuperación de intentos | 2026-11-26. Timeout, rollback tras cobro confirmado, clave expirada y respuesta tardía no provocaron otra confirmación ni efectos duplicados. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0. |
| T5.1 | COMPLETED | [IMPL] Historial y comprobantes | 2026-11-26. Historial y comprobante por titular o autoridad, referencias por cuota y vencimiento al consultar. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0. |
| T5.2 | COMPLETED | [TEST] Verificar historial y comprobantes | 2026-11-26. El comprobante conservó el PaymentIntent de cuota tras la desvinculación. La segunda conexión esperó y recibió transacción PAGADO y cuota PAGADA tras la confirmación concurrente. |
| T6.1 | COMPLETED | [IMPL] Auditoría, dashboard y visitas por rol | 2026-11-26. Bitácora y dashboard SQL por rol, saldo sin doble conteo y contador público conservado. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0. |
| T6.2 | COMPLETED | [TEST] Verificar auditoría, dashboard y visitas por rol | 2026-11-26. LOGIN_FAIL filtrable por decano, 403 de postulante, recaudación 125, saldo 25, instantánea concurrente y dos POST de visitas. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0. |
| T7.1 | COMPLETED | [VERIFY] Cerrar Fase 3 y ejecutar regresiones | 2026-11-26. PostgreSQL 18 local. El rollback conservó el esquema de Fase 2 y la reaplicación pasó. 58 rutas, 90 archivos PHP válidos, 39 pruebas y 562 aserciones incluidas 26 regresiones. Los siete criterios de salida pasaron. Stripe Test se verificó con respuestas HTTP controladas. |

## Checklist rápido

- [x] T1.1 [IMPL] Métodos propios y planes activos
- [x] T1.2 [TEST] Verificar métodos propios y planes activos
- [x] T2.1 [IMPL] Inscripción al contado o con primer abono
- [x] T2.2 [TEST] Verificar inscripción al contado o con primer abono
- [x] T3.1 [IMPL] Cuotas pendientes y vencimiento
- [x] T3.2 [TEST] Verificar cuotas pendientes y vencimiento
- [x] T4.1 [IMPL] Conciliación y recuperación de intentos
- [x] T4.2 [TEST] Verificar conciliación y recuperación de intentos
- [x] T5.1 [IMPL] Historial y comprobantes
- [x] T5.2 [TEST] Verificar historial y comprobantes
- [x] T6.1 [IMPL] Auditoría, dashboard y visitas por rol
- [x] T6.2 [TEST] Verificar auditoría, dashboard y visitas por rol
- [x] T7.1 [VERIFY] Cerrar Fase 3 y ejecutar regresiones

<!-- sdd:progress:end -->

Version: 1
Spec-SHA256: 22156efdd72d72b8a5b9786da4a2c074c0ba6fec8e6c1c01d6aea0d6135f8cc9
Plan-SHA256: 5e967b1b28adfdfcaab019009e0ff75eeec174a3eceb89044423afe044febf5c

## 1. Trazabilidad y estrategia

Entradas [spec v2](spec.md), [plan v1](plan.md), [SQL canónico](../../../database/schema_completo.sql),
[AGENTS.md](../../../AGENTS.md), [constitución](../../constitution.md),
[Fase 1](../01-base-de-datos-y-modelos/tasks.md), [Fase 2](../02-api-rest-y-reglas-negocio/tasks.md)
y [criterios de Fase 3](../../sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md).

Ejecutar Artisan desde `backend/` con PostgreSQL desechable y
`FASE1_DB_DESECHABLE=1`. Probar concurrencia con dos conexiones,
fixtures confirmados, barreras, esperas acotadas y limpieza. Contar
invocaciones al proveedor y cotejar estados y eventos confirmados. Usar
respuestas Stripe Test controladas y modo simulado. Registrar una prueba
contra Stripe Test por separado si existe configuración autorizada.
La interfaz y la impresión se verifican en Fase 4.

| Flujo | Diseño | Tareas |
| --- | --- | --- |
| Métodos propios y planes activos | PLAN-01, PLAN-02 | T1.1, T1.2 |
| Inscripción al contado o con primer abono | PLAN-02, PLAN-03, PLAN-04 | T2.1, T2.2 |
| Cuotas pendientes y vencimiento | PLAN-01, PLAN-02, PLAN-03, PLAN-04 | T3.1, T3.2 |
| Conciliación y recuperación de intentos | PLAN-02, PLAN-03 | T4.1, T4.2 |
| Historial y comprobantes | PLAN-01, PLAN-05 | T5.1, T5.2 |
| Auditoría, dashboard y visitas por rol | PLAN-06 | T6.1, T6.2 |
| Cierre | PLAN-01 a PLAN-06 | T7.1 |

### Siete criterios de salida

| Criterio | Evidencia requerida |
| --- | --- |
| 1. Métodos | Postulante registra 4242, lo marca predeterminado y lo lista. T1.2, SC-01.1.1. |
| 2. Contado | PLAN-CONTADO deja PAGADO, una cuota PAGADA, ID del proveedor y REGISTRADA. T2.2, SC-02.1.1. |
| 3. Cuotas | PLAN-2-CUOTAS registra primer abono y REGISTRADA; el segundo abono liquida la transacción. T2.2 y T3.2, SC-02.1.2 y SC-02.2.1. |
| 4. Rechazo | 0002 devuelve 402 en español, conserva PENDIENTE_PAGO y registra PAGO_FALLIDO. T2.2, SC-02.1.3. |
| 5. Auditoría | DECANO filtra LOGIN_FAIL y POSTULANTE recibe 403. T6.2, SC-03.2.1. |
| 6. Dashboard | Serie académica y nuevas series por rol devuelven tipos numéricos válidos y agregados correctos. T6.2, SC-04.1.1. |
| 7. Visitas | Dos POST de /convocatorias dejan el contador en dos en PostgreSQL. T6.2, SC-04.2.1. |

## 2. Tareas detalladas

### T1.1 [IMPL] Métodos propios y planes activos
**Status:** COMPLETED
**Depends on:** —
**Traceability:** PLAN-01, PLAN-02, RB-01, RB-02, RB-03, RF-01.1, RF-01.2, SC-01.1.1, SC-01.1.2, SC-01.2.1
**Files:** CREATE/MODIFY en `backend/`: `PagoController`, Form Requests, política de pagos, rutas y migración de unicidad de predeterminado.
**Objective:** Entregar el flujo de métodos propios y planes activos mediante su contrato HTTP.
**Work:** Gestionar métodos por titular y planes por autoridad con Sanctum, cuenta activa, permiso de menú y JSON en español. Validar los tres tipos, conservar los cuatro dígitos como texto y excluir PAN y CVV. Bloquear al usuario antes de marcar predeterminado. Listar planes activos y preservar el calendario histórico al desactivarlos.
**Done when:** El resultado HTTP y el estado confirmado respetan permisos, persistencia y reglas del flujo.
**Verification:** PASS
**Command:** `php artisan migrate:fresh --seed`; `php artisan test --filter Fase3PagosTest --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. PostgreSQL 18.0 aplicó la migración y la suite de pagos comprobó métodos propios, predeterminado, planes activos y denegaciones. 5 pruebas y 96 aserciones.

### T1.2 [TEST] Verificar métodos propios y planes activos
**Status:** COMPLETED
**Depends on:** T1.1
**Traceability:** PLAN-01, PLAN-02, RB-01, RB-02, RB-03, RF-01.1, RF-01.2, SC-01.1.1, SC-01.1.2, SC-01.2.1
**Files:** CREATE/MODIFY `backend/tests/Feature/` y soporte en `backend/tests/Support/`.
**Objective:** Demostrar el comportamiento funcional y concurrente con evidencia reproducible.
**Work:** Probar 4242 y permisos de lectura/escritura, método ajeno, método eliminado, desactivación de plan y calendario previo intacto. Competir con dos conexiones para marcar dos métodos propios (incluida creación predeterminada) y comprobar unicidad y aislamiento por usuario.
**Done when:** Pasan aserciones de respuestas, registros, auditoría y resultados concurrentes.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Segunda conexión esperó el bloqueo y quedó un solo método predeterminado. Permisos y catálogo activo comprobados. PostgreSQL 18: 9 pruebas y 138 aserciones.

### T2.1 [IMPL] Inscripción al contado o con primer abono
**Status:** COMPLETED
**Depends on:** T1.1
**Traceability:** PLAN-02, PLAN-03, PLAN-04, RB-04, RB-05, RB-06, RB-08, RB-10, RF-02.1, RF-02.3, SC-02.1.1, SC-02.1.2, SC-02.1.3, SC-02.1.4, SC-02.1.5, SC-02.3.1
**Files:** CREATE/MODIFY en `backend/`: migración y modelo `intento_cobro`, servicio de cobro y `StripeService`, configuración de Stripe, CORS, `PagoController` y auditoría.
**Objective:** Entregar el flujo de inscripción al contado o con primer abono mediante su contrato HTTP.
**Work:** Añadir registro durable, claves, restricciones por obligación y referencia de proveedor. Reservar importe BOB, cotización, método, titular y calendario antes de llamar fuera de la transacción a Stripe Test o al simulador; guardar el PaymentIntent antes de confirmarlo. Usar modo y claves estables y verificar moneda, estado e importe exactos. Confirmar contado o primer abono junto con cuotas, transición a REGISTRADA y auditoría del actor. Persistir fallo definitivo y devolver 402. Vencimientos desde la creación +30 días por cuota y residuo en la última.
**Done when:** El resultado HTTP y el estado confirmado respetan permisos, persistencia y reglas del flujo.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Contado, primer abono, 402 simulado, cotización de prueba fijada y transición a REGISTRADA verificados. PostgreSQL 18: 9 pruebas y 138 aserciones.

### T2.2 [TEST] Verificar inscripción al contado o con primer abono
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-02, PLAN-03, PLAN-04, RB-04, RB-05, RB-06, RB-08, RB-10, RF-02.1, RF-02.3, SC-02.1.1, SC-02.1.2, SC-02.1.3, SC-02.1.4, SC-02.1.5, SC-02.3.1
**Files:** CREATE/MODIFY `backend/tests/Feature/` y soporte en `backend/tests/Support/`.
**Objective:** Demostrar el comportamiento funcional y concurrente con evidencia reproducible.
**Work:** Probar contado, dos y tres cuotas, redondeo, 0002/FALLIDO, BOB y alternativa Test con conversión fija, moneda y montos discrepantes, tasa ausente, y autoridad que opera con atribución al postulante. Competir por inscripción y repetir el POST; comprobar un cobro, una transición y un evento, y 409 con clave reutilizada y carga distinta.
**Done when:** Pasan aserciones de respuestas, registros, auditoría y resultados concurrentes.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Contado y plan, centavos, rechazo 402, fallback USD, atribución del operador y reenvíos sin segundos cobros. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0.

### T3.1 [IMPL] Cuotas pendientes y vencimiento
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-01, PLAN-02, PLAN-03, PLAN-04, RB-01, RB-04, RB-07, RB-08, RF-02.2, RF-02.3, SC-02.2.1, SC-02.2.2, SC-02.3.1
**Files:** CREATE/MODIFY en `backend/`: `PagoController`, Form Request de cuota, servicio de cobro e historial de transacciones.
**Objective:** Entregar el flujo de cuotas pendientes y vencimiento mediante su contrato HTTP.
**Work:** Pagar solo como titular con método propio explícito o predeterminado. Aplicar VENCIDA en lectura o proceso cuando el vencimiento local es anterior a hoy, con actualización condicional. Reservar por cuota bajo bloqueo transacción → cuota → intento, confirmar referencia y PAGO_CUOTA, y marcar la transacción PAGADO solo cuando todas las cuotas lo estén.
**Done when:** El resultado HTTP y el estado confirmado respetan permisos, persistencia y reglas del flujo.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Se verificaron fechas a +30 días, VENCIDA después de hoy, titularidad y último abono sin pérdida de estado. PostgreSQL 18: 9 pruebas y 138 aserciones.

### T3.2 [TEST] Verificar cuotas pendientes y vencimiento
**Status:** COMPLETED
**Depends on:** T3.1
**Traceability:** PLAN-01, PLAN-02, PLAN-03, PLAN-04, RB-01, RB-04, RB-07, RB-08, RF-02.2, RF-02.3, SC-02.2.1, SC-02.2.2, SC-02.3.1
**Files:** CREATE/MODIFY `backend/tests/Feature/` y soporte en `backend/tests/Support/`.
**Objective:** Demostrar el comportamiento funcional y concurrente con evidencia reproducible.
**Work:** Probar ayer/hoy, cambio de mes/año, método predeterminado ausente 422, autoridad ajena 403, fallo de cuota y último abono. Competir por la misma cuota y por dos cuotas distintas, y entre vencimiento y liquidación. Confirmar un cobro por cuota y cierre consistente.
**Done when:** Pasan aserciones de respuestas, registros, auditoría y resultados concurrentes.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Vencida después de hoy, método y titularidad, y carreras de la misma cuota y cuotas distintas con una liquidación por obligación. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0.

### T4.1 [IMPL] Conciliación y recuperación de intentos
**Status:** COMPLETED
**Depends on:** T2.1, T3.1
**Traceability:** PLAN-02, PLAN-03, RB-05, RB-06, RB-07, RB-08, RF-02.3, SC-02.3.1, SC-02.3.2
**Files:** CREATE/MODIFY en `backend/`: servicio de cobro, `StripeService`, registro de intentos y respuestas API.
**Objective:** Entregar el flujo de conciliación y recuperación de intentos mediante su contrato HTTP.
**Work:** Reanudar el mismo POST con clave y carga compatibles. Implementar concesión con token de generación, consulta del PaymentIntent en estados inciertos, recuperación de la creación con la misma clave dentro de la ventana segura y finalización idempotente. Mantener 409 mientras no haya certeza, sin fallback simulado ni recreación automática con claves expiradas. Liberar solo cuando el intento ya no pueda cobrar.
**Done when:** El resultado HTTP y el estado confirmado respetan permisos, persistencia y reglas del flujo.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Reanudación consulta el PaymentIntent, recupera una creación perdida y conserva el intento cuando la clave expira. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0.

### T4.2 [TEST] Verificar conciliación y recuperación de intentos
**Status:** COMPLETED
**Depends on:** T4.1
**Traceability:** PLAN-02, PLAN-03, RB-05, RB-06, RB-07, RB-08, RF-02.3, SC-02.3.1, SC-02.3.2
**Files:** CREATE/MODIFY `backend/tests/Feature/` y soporte en `backend/tests/Support/`.
**Objective:** Demostrar el comportamiento funcional y concurrente con evidencia reproducible.
**Work:** Inyectar caída tras reserva, pérdida de ID de creación, timeout al confirmar y fallo del commit posterior al cobro. Simular estado intermedio, clave expirada y respuesta tardía de un ejecutor anterior. Con dos conexiones comprobar reanudación y carrera con habilitación de Fase 2, sin duplicar pago, cuotas, cambio académico ni auditoría.
**Done when:** Pasan aserciones de respuestas, registros, auditoría y resultados concurrentes.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Timeout, rollback tras cobro confirmado, clave expirada y respuesta tardía no provocaron otra confirmación ni efectos duplicados. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0.

### T5.1 [IMPL] Historial y comprobantes
**Status:** COMPLETED
**Depends on:** T2.1, T3.1
**Traceability:** PLAN-01, PLAN-05, RB-01, RB-09, RF-03.1, SC-03.1.1
**Files:** CREATE/MODIFY en `backend/`: `PagoController`, política, proyecciones JSON y rutas.
**Objective:** Entregar el flujo de historial y comprobantes mediante su contrato HTTP.
**Work:** Implementar filtros de autoridad, historial de titular y comprobante con importe BOB, referencias por cobro, fechas, postulante y cuotas. Aplicar autorización por ID, preservar comprobante si se elimina el método y distinguir abono parcial de saldo.
**Done when:** El resultado HTTP y el estado confirmado respetan permisos, persistencia y reglas del flujo.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Historial y comprobante por titular o autoridad, referencias por cuota y vencimiento al consultar. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0.

### T5.2 [TEST] Verificar historial y comprobantes
**Status:** COMPLETED
**Depends on:** T5.1
**Traceability:** PLAN-01, PLAN-05, RB-01, RB-09, RF-03.1, SC-03.1.1
**Files:** CREATE/MODIFY `backend/tests/Feature/` y soporte en `backend/tests/Support/`.
**Objective:** Demostrar el comportamiento funcional y concurrente con evidencia reproducible.
**Work:** Probar historial por rol, acceso ajeno 403, filtros, cuota posterior y comprobante del método eliminado. Consultar durante una liquidación concurrente y comprobar que el resultado no mezcla estados de distintos commits.
**Done when:** Pasan aserciones de respuestas, registros, auditoría y resultados concurrentes.
**Verification:** PASS
**Command:** `php artisan test --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. El comprobante conservó el PaymentIntent de cuota tras la desvinculación. La segunda conexión esperó y recibió transacción PAGADO y cuota PAGADA tras la confirmación concurrente.

### T6.1 [IMPL] Auditoría, dashboard y visitas por rol
**Status:** COMPLETED
**Depends on:** T2.1, T3.1
**Traceability:** PLAN-06, RB-10, RB-11, RB-12, RF-03.2, RF-04.1, RF-04.2, SC-03.2.1, SC-04.1.1, SC-04.2.1
**Files:** CREATE/MODIFY en `backend/`: `AuditoriaController`, `DashboardController`, `Auditoria`, rutas y regresión de `VisitaController`.
**Objective:** Entregar el flujo de auditoría, dashboard y visitas por rol mediante su contrato HTTP.
**Work:** Conservar eventos existentes y metadatos permitidos. Exponer bitácora paginada y filtrable, conteos por acción, recursos e IP fallidas. Agregar recaudación sin doble conteo, saldo pendiente y conteos por estado/plan dentro de la instantánea de Fase 2. Conservar proyecciones por rol, top de rutas para autoridades, siete días de accesos y visitas públicas atómicas.
**Done when:** El resultado HTTP y el estado confirmado respetan permisos, persistencia y reglas del flujo.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Bitácora y dashboard SQL por rol, saldo sin doble conteo y contador público conservado. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0.

### T6.2 [TEST] Verificar auditoría, dashboard y visitas por rol
**Status:** COMPLETED
**Depends on:** T6.1
**Traceability:** PLAN-06, RB-10, RB-11, RB-12, RF-03.2, RF-04.1, RF-04.2, SC-03.2.1, SC-04.1.1, SC-04.2.1
**Files:** CREATE/MODIFY `backend/tests/Feature/` y soporte en `backend/tests/Support/`.
**Objective:** Demostrar el comportamiento funcional y concurrente con evidencia reproducible.
**Work:** Como decano filtrar LOGIN_FAIL y comprobar resumen; rechazar postulante. Verificar 125 BOB recaudados y 25 pendientes, series numéricas y ámbito por rol. Leer agregados durante una actualización y verificar consistencia. Confirmar dos POST de visita concurrentes y GET sin mutación.
**Done when:** Pasan aserciones de respuestas, registros, auditoría y resultados concurrentes.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase3PagosTest|Fase3ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. LOGIN_FAIL filtrable por decano, 403 de postulante, recaudación 125, saldo 25, instantánea concurrente y dos POST de visitas. Suite focalizada: 12 pruebas y 166 aserciones en PostgreSQL 18.0.

### T7.1 [VERIFY] Cerrar Fase 3 y ejecutar regresiones
**Status:** COMPLETED
**Depends on:** T1.2, T2.2, T3.2, T4.2, T5.2, T6.2
**Traceability:** PLAN-01, PLAN-02, PLAN-03, PLAN-04, PLAN-05, PLAN-06, SC-01.1.1, SC-02.1.1, SC-02.1.2, SC-02.1.3, SC-02.2.1, SC-02.3.2, SC-03.2.1, SC-04.1.1, SC-04.2.1
**Files:** MODIFY evidencias en `tasks.md`.
**Objective:** Verificar la entrega integrada y las regresiones de ambas fases previas.
**Work:** Ejecutar instalación limpia, migración desde Fase 2 y rollback en un entorno descartable según el plan. Cotejar esquema canónico y extensión. Listar rutas y ejecutar suite completa. Revisar los siete criterios de salida y los escenarios de concurrencia, conciliación y datos por rol. Registrar comando, entorno, código de salida y resultado saneado.
**Done when:** Los siete criterios y las regresiones tienen evidencia de salida 0 y el tablero queda sincronizado.
**Verification:** PASS
**Command:** `php artisan migrate:fresh --seed`; `php artisan migrate:rollback --step=1`; `psql` con cotejo de esquema; `php artisan migrate`; `php artisan route:list --path=api --json`; `php -l`; `php artisan test --display-warnings`; `sdd_validate.py progress` y `check`
**Exit code:** 0
**Evidence:** 2026-11-26. PostgreSQL 18 local. El rollback conservó el esquema de Fase 2 y la reaplicación pasó. 58 rutas, 90 archivos PHP válidos, 39 pruebas y 562 aserciones incluidas 26 regresiones. Los siete criterios de salida pasaron. Stripe Test se verificó con respuestas HTTP controladas.

## 3. Bitácora

- 2026-11-26. Tablero inicial. Pruebas funcionales en `NOT_RUN`.
- Ejecutar `python .sdd/tools/sdd_validate.py progress docs/specs/03-pagos-stripe-y-auditoria/tasks.md`
  tras cada transición y `python .sdd/tools/sdd_validate.py check docs/specs/03-pagos-stripe-y-auditoria`
  antes de ejecutar o cerrar el módulo.

- 2026-11-26. Cierre contra PostgreSQL 18.0 local en `fase3_pruebas`
  (puerto 55443), PHP 8.2.12 y Laravel 12.74.0. La suite completa dio
  salida 0 con 39 pruebas y 562 aserciones. No había metadatos Git.
  SHA-256 del inventario de fuentes verificado: `2f885e833ce87d73e13157ede0bced0f23d361f52579084e2caa6b174deab83d`.
- La comparación canónica de Fase 1 conserva sus 22 tablas, índices
  y triggers. La migración aditiva se verificó por separado con
  rollback y reaplicación desde el esquema de Fase 2.
- Stripe Test se ejercitó con HTTP controlado, incluidas discrepancias
  de resultado, timeout, recuperación y fallback de moneda. No se
  ejecutó una transacción contra una cuenta externa de Stripe.
