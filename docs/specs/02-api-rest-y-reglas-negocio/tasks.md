# Tasks: Fase 2 — API REST y reglas de negocio
<!-- sdd:progress:start -->
## Task Progress

Status: COMPLETED

| Métrica | Cantidad |
| --- | ---: |
| Total de tareas | 17 |
| Tareas realizadas | 17 |
| Tareas por realizar | 0 |
| Tareas bloqueadas | 0 |
| Tareas en progreso | 0 |
| Progreso | 100.0% |

## Registro de tareas

| ID | Estado | Tarea | Evidencia actual |
| --- | --- | --- | --- |
| T1.1 | COMPLETED | [IMPL] Usuarios y acceso | 2026-11-26. Altas y filtros de usuario, cuenta inactiva, 422 de duplicidad concurrente y auditoría comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0. |
| T1.2 | COMPLETED | [TEST] Verificar usuarios y acceso | 2026-11-26. CI textual, 401/403, autodesactivación y 422 de unicidad durante una carrera confirmados. Suite de Fase 2: 14 pruebas y 252 aserciones. |
| T2.1 | COMPLETED | [IMPL] Convocatorias, cargos, ofertas y áreas | 2026-11-26. Catálogo vigente y CRUD de oferta/áreas comprobados, con bloqueo real y 409 por cupo y peso. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0. |
| T2.2 | COMPLETED | [TEST] Verificar convocatorias, cargos, ofertas y áreas | 2026-11-26. Vigencia anónima, baja de catálogo, pesos y cupos. Una segunda conexión esperó y recibió 409 por el límite. Suite de Fase 2: 14 pruebas y 252 aserciones. |
| T3.1 | COMPLETED | [IMPL] Normativa activa y versionado | 2026-11-26. Descarga activa, versionado, auditoría y v3 después de esperar la versión concurrente comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0. |
| T3.2 | COMPLETED | [TEST] Verificar normativa activa y versionado | 2026-11-26. Normativa activa y versión v1→v2, bloqueo de escritura de postulante, reversión por fallo de disco y dos actualizaciones que publicaron v2 y v3. Suite de Fase 2: 14 pruebas y 252 aserciones. |
| T4.1 | COMPLETED | [IMPL] Postulaciones y expedientes privados | 2026-11-26. PDF privado con SHA-256, vigencia, 409 de máximo y 422 de duplicado comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0. |
| T4.2 | COMPLETED | [TEST] Verificar postulaciones y expedientes privados | 2026-11-26. PDF privado y SHA-256 exacto, adjuntos, límites, rechazo de archivos alterados y rollback por fallo de disco. Carrera de la última postulación devolvió 409. Suite de Fase 2: 14 pruebas y 252 aserciones. |
| T5.1 | COMPLETED | [IMPL] Requisitos, habilitación, méritos y examen | 2026-11-26. Habilitación por requisitos y final 86.00. Escrituras concurrentes conservan notas y versión. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0. |
| T5.2 | COMPLETED | [TEST] Verificar requisitos, habilitación, méritos y examen | 2026-11-26. Requisito más reciente, 409 de pago y ponderación. Bajo concurrencia se confirmó final 86.00 sin perder las dos versiones. Suite de Fase 2: 14 pruebas y 252 aserciones. |
| T6.1 | COMPLETED | [IMPL] Ranking, desempate y adjudicación | 2026-11-26. Ranking, orden por prioridad, 409 de corte y cupo, y adjudicación/revocación comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0. |
| T6.2 | COMPLETED | [TEST] Verificar ranking, desempate y adjudicación | 2026-11-26. Desempate vigente y obsoleto, prioridad y anonimización. Espera en oferta, nota que invalida el empate y 409 de cupo en adjudicación concurrente. Suite de Fase 2: 14 pruebas y 252 aserciones. |
| T7.1 | COMPLETED | [IMPL] Dashboard y búsqueda por rol | 2026-11-26. Búsqueda por rol y dashboard en instantánea coherente durante escrituras concurrentes comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0. |
| T7.2 | COMPLETED | [TEST] Verificar dashboard y búsqueda por rol | 2026-11-26. Resultados por rol y sin duplicados. Dashboard conservó una instantánea consistente durante cambios y búsqueda vio el alcance confirmado. Suite de Fase 2: 14 pruebas y 252 aserciones. |
| T8.1 | COMPLETED | [IMPL] Contador público de visitas | 2026-11-26. GET anónimo y UPSERT público por ruta con dos incrementos confirmados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0. |
| T8.2 | COMPLETED | [TEST] Verificar contador público de visitas | 2026-11-26. Dos peticiones públicas concurrentes confirmaron dos incrementos por ruta y el GET conservó el valor. Suite de Fase 2: 14 pruebas y 252 aserciones. |
| T9.1 | COMPLETED | [VERIFY] Cerrar la Fase 2 con regresión y evidencia | 2026-11-26. PostgreSQL 18 local: migración limpia, 45 rutas API, 78 archivos PHP con sintaxis válida y 26 pruebas con 385 aserciones. Pasaron CI/422, normativa v1→v2/403, cupos y pesos, postulación privada con SHA-256 y máximo cuatro, habilitación→86.00→desempate→GANADOR y búsqueda INF513. Pasaron las 12 pruebas de Fase 1. |

## Checklist rápido

- [x] T1.1 [IMPL] Usuarios y acceso
- [x] T1.2 [TEST] Verificar usuarios y acceso
- [x] T2.1 [IMPL] Convocatorias, cargos, ofertas y áreas
- [x] T2.2 [TEST] Verificar convocatorias, cargos, ofertas y áreas
- [x] T3.1 [IMPL] Normativa activa y versionado
- [x] T3.2 [TEST] Verificar normativa activa y versionado
- [x] T4.1 [IMPL] Postulaciones y expedientes privados
- [x] T4.2 [TEST] Verificar postulaciones y expedientes privados
- [x] T5.1 [IMPL] Requisitos, habilitación, méritos y examen
- [x] T5.2 [TEST] Verificar requisitos, habilitación, méritos y examen
- [x] T6.1 [IMPL] Ranking, desempate y adjudicación
- [x] T6.2 [TEST] Verificar ranking, desempate y adjudicación
- [x] T7.1 [IMPL] Dashboard y búsqueda por rol
- [x] T7.2 [TEST] Verificar dashboard y búsqueda por rol
- [x] T8.1 [IMPL] Contador público de visitas
- [x] T8.2 [TEST] Verificar contador público de visitas
- [x] T9.1 [VERIFY] Cerrar la Fase 2 con regresión y evidencia

<!-- sdd:progress:end -->

Version: 1
Spec-SHA256: e6b46c593203c2f7f24231847aebe00ea39c43e95fc8198decb3688616d79c6f
Plan-SHA256: 622e6ebdae9dd8864d817fa25ec71f2b824e0d314b58f3ce9b35dd89e5352a8a

## 1. Trazabilidad y estrategia

Entradas [spec v2](spec.md), [plan v1](plan.md), [SQL canónico](../../../database/schema_completo.sql), [AGENTS.md](../../../AGENTS.md), [constitución](../../constitution.md) y [Fase 1 verificada](../01-base-de-datos-y-modelos/tasks.md).

Cada flujo cubre petición, permisos, persistencia y respuesta. Usar PostgreSQL
desechable, dos conexiones independientes, fixtures confirmados, barreras
observables, tiempos limitados y limpieza. En escrituras verificar resultados
tras commit y rollback. En lecturas verificar consistencia y privacidad mientras
cambian los datos. Ejecutar Artisan desde `backend/` con la conexión de
prueba y `FASE1_DB_DESECHABLE=1`. La SPA y la revisión visual corresponden a Fase 4.

| Flujo | Diseño | Tareas |
| --- | --- | --- |
| Usuarios y acceso | PLAN-01 | T1.1, T1.2 |
| Convocatorias, cargos, ofertas y áreas | PLAN-02, PLAN-07 | T2.1, T2.2 |
| Normativa activa y versionado | PLAN-03, PLAN-07 | T3.1, T3.2 |
| Postulaciones y expedientes privados | PLAN-01, PLAN-02, PLAN-03 | T4.1, T4.2 |
| Requisitos, habilitación, méritos y examen | PLAN-04 | T5.1, T5.2 |
| Ranking, desempate y adjudicación | PLAN-04, PLAN-05 | T6.1, T6.2 |
| Dashboard y búsqueda por rol | PLAN-06 | T7.1, T7.2 |
| Contador público de visitas | PLAN-07 | T8.1, T8.2 |
| Cierre | PLAN-01 a PLAN-07 | T9.1 |

### Criterios de salida de Fase 2

| Criterio | Evidencia requerida |
| --- | --- |
| 1. CU1 | Alta con CI numérico y rechazo 422 en español de CI duplicado o inválido. T1.2. |
| 2. Normativa | Descarga de RES-021-2023 como postulante, v1 → v2 como decano y 403 de escritura para postulante. T3.2. |
| 3. CU2 | Oferta creada y rechazo PostgreSQL del exceso de cupo o peso, traducido a 409. T2.2. |
| 4. CU3 | Expediente inicial con SHA-256 y PENDIENTE_PAGO, y rechazo de la quinta postulación cuando el máximo es cuatro. T4.2. |
| 5. CU4–CU6 | Habilitación, mérito 80 y examen 90 con final 86.00, ranking, desempate y adjudicación GANADOR. T5.2 y T6.2. |
| 6. Búsqueda | `q=INF513` devuelve coincidencias por categoría y rol. T7.2. |

T9.1 reúne también la evidencia de dashboard, visitas, privacidad y concurrencia.

## 2. Tareas detalladas

### T1.1 [IMPL] Usuarios y acceso
**Status:** COMPLETED
**Depends on:** —
**Traceability:** PLAN-01, RB-01, RB-02, RF-01.1, SC-01.1.1, SC-01.1.2
**Files:** CREATE/MODIFY UsuarioController, Form Requests, middleware y manejo de excepciones, en `backend/`
**Objective:** Entregar el flujo de usuarios y acceso a través de su contrato HTTP.
**Work:** Implementar CRUD y filtros, CI textual, hash y bloqueo de autodesactivación. Mantener Sanctum, cuenta activa, RBAC, auditoría y JSON 401/403/404/409/422.
**Done when:** La petición autorizada devuelve el resultado acordado y los efectos persistidos coinciden con la spec.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Altas y filtros de usuario, cuenta inactiva, 422 de duplicidad concurrente y auditoría comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0.

### T1.2 [TEST] Verificar usuarios y acceso
**Status:** COMPLETED
**Depends on:** T1.1
**Traceability:** PLAN-01, RB-01, RB-02, RF-01.1, SC-01.1.1, SC-01.1.2
**Files:** CREATE pruebas en `backend/tests/Feature/`; reutilizar `backend/tests/Support/`
**Objective:** Demostrar el comportamiento funcional y concurrente en PostgreSQL.
**Work:** Probar altas, filtros, roles, autodesactivación, token inválido/inactivo y ausencia de secretos. Enviar dos altas con el mismo CI en paralelo: una persiste, la otra devuelve 422 por campo.
**Done when:** Las aserciones cubren respuestas, estado persistido y efectos concurrentes, con evidencia reproducible.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. CI textual, 401/403, autodesactivación y 422 de unicidad durante una carrera confirmados. Suite de Fase 2: 14 pruebas y 252 aserciones.

### T2.1 [IMPL] Convocatorias, cargos, ofertas y áreas
**Status:** COMPLETED
**Depends on:** T1.1
**Traceability:** PLAN-02, PLAN-07, RB-03, RF-01.2, SC-01.2.1, SC-01.2.2, SC-01.2.3
**Files:** CREATE/MODIFY ConvocatoriaController, CargoController, Form Requests y EscriturasAcademicas, en `backend/`
**Objective:** Entregar el flujo de convocatorias, cargos, ofertas y áreas a través de su contrato HTTP.
**Work:** Aplicar vigencia inclusiva en La Paz, proyección anónima sin conteos de postulaciones y catálogo independiente de cargos protegido. Validar fechas, siglas, pesos y cupos con bloqueo convocatoria → oferta y el SQL canónico. Rechazar bajas de ofertas usadas y cambios de áreas con exámenes.
**Done when:** La petición autorizada devuelve el resultado acordado y los efectos persistidos coinciden con la spec.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Catálogo vigente y CRUD de oferta/áreas comprobados, con bloqueo real y 409 por cupo y peso. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0.

### T2.2 [TEST] Verificar convocatorias, cargos, ofertas y áreas
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-02, PLAN-07, RB-03, RF-01.2, SC-01.2.1, SC-01.2.2, SC-01.2.3
**Files:** CREATE pruebas en `backend/tests/Feature/`; reutilizar `backend/tests/Support/`
**Objective:** Demostrar el comportamiento funcional y concurrente en PostgreSQL.
**Work:** Probar vigencia, filtros, permisos y altas/bajas. Competir con dos conexiones por último cupo y peso y entre examen y cambio de área. Verificar espera, 409 y estado final tras confirmación o reversión.
**Done when:** Las aserciones cubren respuestas, estado persistido y efectos concurrentes, con evidencia reproducible.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Vigencia anónima, baja de catálogo, pesos y cupos. Una segunda conexión esperó y recibió 409 por el límite. Suite de Fase 2: 14 pruebas y 252 aserciones.

### T3.1 [IMPL] Normativa activa y versionado
**Status:** COMPLETED
**Depends on:** T1.1
**Traceability:** PLAN-03, PLAN-07, RB-06, RF-01.3, SC-01.3.1, SC-01.3.2, SC-01.3.3
**Files:** CREATE/MODIFY DocumentoNormativoController, Form Requests multipart, discos y publicación, en `backend/`
**Objective:** Entregar el flujo de normativa activa y versionado a través de su contrato HTTP.
**Work:** Listar y servir solo normativa activa por API pública sin acceso estático que eluda activo. Autorizar escritura por RBAC, validar PDF de hasta 15360 KiB, conservar referencias sembradas y confirmar versión, SHA-256, autor y bitácora bajo bloqueo.
**Done when:** La petición autorizada devuelve el resultado acordado y los efectos persistidos coinciden con la spec.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Descarga activa, versionado, auditoría y v3 después de esperar la versión concurrente comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0.

### T3.2 [TEST] Verificar normativa activa y versionado
**Status:** COMPLETED
**Depends on:** T3.1
**Traceability:** PLAN-03, PLAN-07, RB-06, RF-01.3, SC-01.3.1, SC-01.3.2, SC-01.3.3
**Files:** CREATE pruebas en `backend/tests/Feature/`; reutilizar `backend/tests/Support/`
**Objective:** Demostrar el comportamiento funcional y concurrente en PostgreSQL.
**Work:** Descargar RES-021-2023 como visitante y postulante, versionar v1 → v2 como decano y comprobar 403 de escritura e inactivos excluidos incluso por URL directa. Simular fallo de disco/BD y dos reemplazos concurrentes. Verificar archivos y versiones confirmadas y limpieza.
**Done when:** Las aserciones cubren respuestas, estado persistido y efectos concurrentes, con evidencia reproducible.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Normativa activa y versión v1→v2, bloqueo de escritura de postulante, reversión por fallo de disco y dos actualizaciones que publicaron v2 y v3. Suite de Fase 2: 14 pruebas y 252 aserciones.

### T4.1 [IMPL] Postulaciones y expedientes privados
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-01, PLAN-02, PLAN-03, RB-04, RB-05, RF-02.1, RF-02.2, SC-02.1.1, SC-02.1.2, SC-02.1.3, SC-02.2.1, SC-02.2.2
**Files:** CREATE/MODIFY PostulacionController, Form Requests multipart, políticas y EscriturasAcademicas, en `backend/`
**Objective:** Entregar el flujo de postulaciones y expedientes privados a través de su contrato HTTP.
**Work:** Validar vigencia, máximo, titular y PDF de hasta 5120 KiB. Confirmar alta y expediente con compensación de archivos. Aplicar ámbito por titular, autoridad o asignación por CI. Permitir adjuntos en PENDIENTE_PAGO/REGISTRADA. Verificar SHA-256 sobre los bytes que se descargarán del disco privado.
**Done when:** La petición autorizada devuelve el resultado acordado y los efectos persistidos coinciden con la spec.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. PDF privado con SHA-256, vigencia, 409 de máximo y 422 de duplicado comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0.

### T4.2 [TEST] Verificar postulaciones y expedientes privados
**Status:** COMPLETED
**Depends on:** T4.1
**Traceability:** PLAN-01, PLAN-02, PLAN-03, RB-04, RB-05, RF-02.1, RF-02.2, SC-02.1.1, SC-02.1.2, SC-02.1.3, SC-02.2.1, SC-02.2.2
**Files:** CREATE pruebas en `backend/tests/Feature/`; reutilizar `backend/tests/Support/`
**Objective:** Demostrar el comportamiento funcional y concurrente en PostgreSQL.
**Work:** Probar costo cero/positivo, PDF inválido, convocatoria vencida y quinta postulación 409, duplicado 422, descarga por rol y alteración del hash. Competir por el último registro o entre adjuntar y cambiar el estado. Comprobar rollback sin huérfanos ni ruta pública.
**Done when:** Las aserciones cubren respuestas, estado persistido y efectos concurrentes, con evidencia reproducible.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. PDF privado y SHA-256 exacto, adjuntos, límites, rechazo de archivos alterados y rollback por fallo de disco. Carrera de la última postulación devolvió 409. Suite de Fase 2: 14 pruebas y 252 aserciones.

### T5.1 [IMPL] Requisitos, habilitación, méritos y examen
**Status:** COMPLETED
**Depends on:** T4.1
**Traceability:** PLAN-04, RB-07, RB-08, RF-03.1, RF-03.2, SC-03.1.1, SC-03.1.2, SC-03.2.1
**Files:** CREATE/MODIFY EvaluacionController, Form Requests, política y EscriturasAcademicas, en `backend/`
**Objective:** Entregar el flujo de requisitos, habilitación, méritos y examen a través de su contrato HTTP.
**Work:** Asignar evaluador activo por tipo/área. Validar pago, asignación y último registro por requisito. Impedir cambios de habilitación de GANADOR. Exigir HABILITADO, peso 100 cuando aplique, área válida y ningún ganador en la oferta antes de calificar. Devolver puntajes y versión recalculados por triggers.
**Done when:** La petición autorizada devuelve el resultado acordado y los efectos persistidos coinciden con la spec.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Habilitación por requisitos y final 86.00. Escrituras concurrentes conservan notas y versión. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0.

### T5.2 [TEST] Verificar requisitos, habilitación, méritos y examen
**Status:** COMPLETED
**Depends on:** T5.1
**Traceability:** PLAN-04, RB-07, RB-08, RF-03.1, RF-03.2, SC-03.1.1, SC-03.1.2, SC-03.2.1
**Files:** CREATE pruebas en `backend/tests/Feature/`; reutilizar `backend/tests/Support/`
**Objective:** Demostrar el comportamiento funcional y concurrente en PostgreSQL.
**Work:** Probar permisos, pago pendiente 409, requisitos recientes, nota 80 y examen 90 con final 86.00 y examen ponderado. Competir entre revisión y habilitación y entre dos escrituras de notas. Confirmar resultado equivalente a ejecución serial y ambos incrementos de versión.
**Done when:** Las aserciones cubren respuestas, estado persistido y efectos concurrentes, con evidencia reproducible.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Requisito más reciente, 409 de pago y ponderación. Bajo concurrencia se confirmó final 86.00 sin perder las dos versiones. Suite de Fase 2: 14 pruebas y 252 aserciones.

### T6.1 [IMPL] Ranking, desempate y adjudicación
**Status:** COMPLETED
**Depends on:** T5.1
**Traceability:** PLAN-04, PLAN-05, RB-09, RB-10, RF-03.3, RF-03.4, SC-03.3.1, SC-03.4.1
**Files:** CREATE/MODIFY RankingController, RankingService, Form Requests y política, en `backend/`
**Objective:** Entregar el flujo de ranking, desempate y adjudicación a través de su contrato HTTP.
**Work:** Ordenar elegibles por final, examen y méritos DESC. Aplicar prioridad vigente ASC solo con igualdad de la tupla. Detectar el grupo que cruza el corte y exigir resolución completa con justificación de al menos diez caracteres. Recomputar corte y cupo bajo bloqueo y cambiar estado y bandera juntos. Proyectar solo identidades permitidas.
**Done when:** La petición autorizada devuelve el resultado acordado y los efectos persistidos coinciden con la spec.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Ranking, orden por prioridad, 409 de corte y cupo, y adjudicación/revocación comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0.

### T6.2 [TEST] Verificar ranking, desempate y adjudicación
**Status:** COMPLETED
**Depends on:** T6.1
**Traceability:** PLAN-04, PLAN-05, RB-09, RB-10, RF-03.3, RF-03.4, SC-03.3.1, SC-03.4.1
**Files:** CREATE pruebas en `backend/tests/Feature/`; reutilizar `backend/tests/Support/`
**Objective:** Demostrar el comportamiento funcional y concurrente en PostgreSQL.
**Work:** Probar igualdad parcial y exacta, cruce, justificación, versión obsoleta y resolución parcial. Competir entre nota y desempate y entre dos adjudicaciones por la última plaza. Verificar 409 ante corte pendiente o cupo agotado y revocación a HABILITADO con bandera falsa.
**Done when:** Las aserciones cubren respuestas, estado persistido y efectos concurrentes, con evidencia reproducible.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Desempate vigente y obsoleto, prioridad y anonimización. Espera en oferta, nota que invalida el empate y 409 de cupo en adjudicación concurrente. Suite de Fase 2: 14 pruebas y 252 aserciones.

### T7.1 [IMPL] Dashboard y búsqueda por rol
**Status:** COMPLETED
**Depends on:** T4.1, T5.1
**Traceability:** PLAN-06, RB-11, RB-12, RF-04.1, RF-04.2, SC-04.1.1, SC-04.2.1
**Files:** CREATE/MODIFY DashboardController, BusquedaController y validación de consulta, en `backend/`
**Objective:** Entregar el flujo de dashboard y búsqueda por rol a través de su contrato HTTP.
**Work:** Aplicar ILIKE vinculado y alcance por rol antes de limitar a cinco por categoría. Construir agregados reales en PostgreSQL con instantánea común y sin duplicar asignaciones. Incluir convocatorias, postulaciones, habilitación, plazas, evaluación y puntajes según RB-12.
**Done when:** La petición autorizada devuelve el resultado acordado y los efectos persistidos coinciden con la spec.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Búsqueda por rol y dashboard en instantánea coherente durante escrituras concurrentes comprobados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0.

### T7.2 [TEST] Verificar dashboard y búsqueda por rol
**Status:** COMPLETED
**Depends on:** T7.1
**Traceability:** PLAN-06, RB-11, RB-12, RF-04.1, RF-04.2, SC-04.1.1, SC-04.2.1
**Files:** CREATE pruebas en `backend/tests/Feature/`; reutilizar `backend/tests/Support/`
**Objective:** Demostrar el comportamiento funcional y concurrente en PostgreSQL.
**Work:** Probar q=INF513, listas vacías, término corto 422, límite y ámbito. Comparar dashboard con fixtures para cada rol. Coordinar dos conexiones con cambios académicos o de asignación y verificar consistencia de KPI/series y privacidad de búsqueda durante la lectura.
**Done when:** Las aserciones cubren respuestas, estado persistido y efectos concurrentes, con evidencia reproducible.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Resultados por rol y sin duplicados. Dashboard conservó una instantánea consistente durante cambios y búsqueda vio el alcance confirmado. Suite de Fase 2: 14 pruebas y 252 aserciones.

### T8.1 [IMPL] Contador público de visitas
**Status:** COMPLETED
**Depends on:** T1.1
**Traceability:** PLAN-07, RB-13, RF-04.3, SC-04.3.1
**Files:** CREATE/MODIFY VisitaController, RegistrarVisitaRequest y filtro de ruta, en `backend/`
**Objective:** Entregar el flujo de contador público de visitas a través de su contrato HTTP.
**Work:** Exponer GET /api/visitas y POST /api/visitas/registrar anónimos. Normalizar ruta local y validar título. Implementar UPSERT atómico por ruta. Devolver contador y total al registrar. GET consulta sin mutar, con cero para ruta ausente.
**Done when:** La petición autorizada devuelve el resultado acordado y los efectos persistidos coinciden con la spec.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. GET anónimo y UPSERT público por ruta con dos incrementos confirmados. Suite de Fase 2: 11 pruebas y 193 aserciones en PostgreSQL 18.0.

### T8.2 [TEST] Verificar contador público de visitas
**Status:** COMPLETED
**Depends on:** T8.1
**Traceability:** PLAN-07, RB-13, RF-04.3, SC-04.3.1
**Files:** CREATE pruebas en `backend/tests/Feature/`; reutilizar `backend/tests/Support/`
**Objective:** Demostrar el comportamiento funcional y concurrente en PostgreSQL.
**Work:** Probar normalización, validación y primera visita. Enviar dos incrementos concurrentes por la misma ruta, verificar exactamente dos incrementos y el total y comprobar que un GET posterior no altera el contador.
**Done when:** Las aserciones cubren respuestas, estado persistido y efectos concurrentes, con evidencia reproducible.
**Verification:** PASS
**Command:** `php artisan test --filter 'Fase2ApiTest|Fase2ConcurrenciaTest' --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Dos peticiones públicas concurrentes confirmaron dos incrementos por ruta y el GET conservó el valor. Suite de Fase 2: 14 pruebas y 252 aserciones.

### T9.1 [VERIFY] Cerrar la Fase 2 con regresión y evidencia
**Status:** COMPLETED
**Depends on:** T1.2, T2.2, T3.2, T4.2, T5.2, T6.2, T7.2, T8.2
**Traceability:** PLAN-01, PLAN-02, PLAN-03, PLAN-04, PLAN-05, PLAN-06, PLAN-07, SC-01.1.1, SC-01.2.1, SC-01.3.1, SC-02.1.1, SC-02.1.2, SC-03.2.1, SC-03.3.1, SC-03.4.1, SC-04.1.1, SC-04.2.1, SC-04.3.1
**Files:** MODIFY evidencia de tasks.md
**Objective:** Comprobar la entrega integrada antes de avanzar.
**Work:** Correr migraciones y seeds en base desechable, cotejar rutas y ejecutar suite completa incluidas regresiones de Fase 1. Validar los seis criterios y el recorrido integrado de habilitación a adjudicación. Registrar entorno, revisión, comandos y resultados sin secretos ni contenido de expedientes.
**Done when:** Todos los criterios tienen evidencia de salida 0 y el tablero está sincronizado.
**Verification:** PASS
**Command:** `php artisan migrate:fresh --seed`; `php artisan route:list --path=api --json`; `php -l`; `php artisan test --display-warnings`; `sdd_validate.py progress` y `check`
**Exit code:** 0
**Evidence:** 2026-11-26. PostgreSQL 18 local: migración limpia, 45 rutas API, 78 archivos PHP con sintaxis válida y 26 pruebas con 385 aserciones. Pasaron CI/422, normativa v1→v2/403, cupos y pesos, postulación privada con SHA-256 y máximo cuatro, habilitación→86.00→desempate→GANADOR y búsqueda INF513. Pasaron las 12 pruebas de Fase 1.

## 3. Bitácora

- 2026-11-26. Backlog inicial con pruebas funcionales en `NOT_RUN`.
- Ejecutar `python .sdd/tools/sdd_validate.py progress docs/specs/02-api-rest-y-reglas-negocio/tasks.md`
  tras cada transición y `python .sdd/tools/sdd_validate.py check docs/specs/02-api-rest-y-reglas-negocio`
  antes de ejecutar o cerrar el módulo.

- 2026-11-26. Cierre en PostgreSQL 18.0 local, base desechable `fase2_pruebas`
  en 55442, con PHP 8.2.12 y Laravel 12.74.0. La suite consolidada obtuvo
  26 PASS y 385 aserciones. Las pruebas de concurrencia comprobaron esperas
  en el servidor y resultados confirmados. No había metadatos Git en esta
  copia. SHA-256 del inventario de fuentes verificado: `7e35bcd4db5621e9e71b8192f58a4e7185c46117d369d5bd7c006c9bc73da203`.
- La regresión de esquema de Fase 1 comprueba que el disco normativo
  conserva los archivos sembrados y que la descarga de Fase 2 controla
  el estado activo por API. Se retiró el enlace estático local heredado.
