# Tasks: Fase 1 — Datos, modelos y seguridad base
<!-- sdd:progress:start -->
## Task Progress

Status: COMPLETED

| Métrica | Cantidad |
| --- | ---: |
| Total de tareas | 9 |
| Tareas realizadas | 9 |
| Tareas por realizar | 0 |
| Tareas bloqueadas | 0 |
| Tareas en progreso | 0 |
| Progreso | 100.0% |

## Registro de tareas

| ID | Estado | Tarea | Evidencia actual |
| --- | --- | --- | --- |
| T1.1 | COMPLETED | [SETUP] Preparar un backend ejecutable y una base de pruebas | 2026-11-26. Laravel 12.74.0, PHP 8.2.12, PostgreSQL 18.0. Composer validó el manifiesto, Artisan creó el enlace al disco público y psql respondió desde la base local desechable. |
| T2.1 | COMPLETED | [IMPL] Instalar el catálogo y los datos de dominio desde una base vacía | 2026-11-26. Ocho migraciones aplicadas y semillas completas ejecutadas de nuevo en PostgreSQL 18.0. El cotejo de catálogo y la repetición por conteos se verifican en T2.2. |
| T2.2 | COMPLETED | [TEST] Cotejar migraciones, rollback, modelos y semillas con PostgreSQL | 2026-11-26. Rollback de ocho migraciones dejó cero tablas de aplicación. EsquemaTest pasó el cotejo con SQL canónico, 22 tablas, siete índices, cinco triggers, VARCHAR(40) de Sanctum, relaciones y repetición de semillas. |
| T3.1 | COMPLETED | [IMPL] Proteger los flujos de escritura que cambian límites y puntajes | 2026-11-26. ConcurrenciaTest confirmó el flujo transaccional de oferta, área, postulación y notas. Se observaron bloqueos reales y se verificaron los valores persistidos. |
| T3.2 | COMPLETED | [TEST] Probar los cinco triggers y las carreras con dos conexiones | 2026-11-26. PostgreSQL mostró `wait_event_type=Lock` con bloqueador para cada carrera. Se verificaron el rechazo al agotar margen, la continuación tras rollback, los dos puntajes confirmados y el incremento de dos versiones. |
| T4.1 | COMPLETED | [IMPL] Completar autenticación, perfil y menú dinámico | 2026-11-26. Seis rutas API, tokens Bearer reales, 401/403/422, alta concurrente duplicada rechazada, menú por rol, preferencias persistidas y revocación individual comprobados. |
| T4.2 | COMPLETED | [IMPL] Aplicar RBAC y auditoría a solicitudes protegidas | 2026-11-26. El postulante pudo leer convocatorias y recibió 403 al intentar escribir. La ruta protegida de evaluación confirmó denegación sin efecto, escritura permitida y detalle de bitácora sin secretos. |
| T4.3 | COMPLETED | [TEST] Verificar contratos HTTP, permisos efectivos y almacenamiento | 2026-11-26. Diez pruebas y 107 aserciones, incluidas sesiones, 401/403/422, concurrencia de registro, seis ítems del postulante, bitácora y CORS. Se observaron tres PDFs públicos y un expediente de prueba fuera del enlace. |
| T5.1 | COMPLETED | [VERIFY] Cerrar los cinco criterios obligatorios de la Fase 1 | 2026-11-26. Migración limpia y seeds con salida 0, catálogo 22\|1, decano con token y nueve ítems, login erróneo 401 con LOGIN_FAIL e IP, y seis ítems del postulante. Suite completa con 12 pruebas, 133 aserciones y salida 0. |

## Checklist rápido

- [x] T1.1 [SETUP] Preparar un backend ejecutable y una base de pruebas
- [x] T2.1 [IMPL] Instalar el catálogo y los datos de dominio desde una base vacía
- [x] T2.2 [TEST] Cotejar migraciones, rollback, modelos y semillas con PostgreSQL
- [x] T3.1 [IMPL] Proteger los flujos de escritura que cambian límites y puntajes
- [x] T3.2 [TEST] Probar los cinco triggers y las carreras con dos conexiones
- [x] T4.1 [IMPL] Completar autenticación, perfil y menú dinámico
- [x] T4.2 [IMPL] Aplicar RBAC y auditoría a solicitudes protegidas
- [x] T4.3 [TEST] Verificar contratos HTTP, permisos efectivos y almacenamiento
- [x] T5.1 [VERIFY] Cerrar los cinco criterios obligatorios de la Fase 1

<!-- sdd:progress:end -->

Version: 1
Spec-SHA256: ccd94f0f568011635cf2b1e57b0294583de77b3262c9429a9c5bd885e285b10a
Plan-SHA256: 7daa48fb477ec707936aa8b0c1a47a24f14286952dca8ebe41553af53dc979a8

## 1. Trazabilidad y estrategia

Fuentes de trabajo [especificación v2](spec.md), [plan v1](plan.md),
[SQL canónico](../../../database/schema_completo.sql),
[reglas globales](../../../AGENTS.md) y [Fase 1 §6](../../sdd/01_BASE_DE_DATOS_Y_MODELOS.md).

Los flujos son arranque, instalación reproducible, escrituras protegidas por
transacción y recorrido de acceso por API. Tras la instalación, las
escrituras concurrentes y el flujo HTTP pueden avanzar de forma independiente.
Verificar en PostgreSQL 15+ desechable. Registrar los comandos Artisan desde
`backend/` y los comandos SDD desde la raíz. Los comandos de aplicación
se confirman durante la ejecución cuando exista el backend. La evidencia debe
omitir secretos, tokens y contraseñas. La verificación visual de la SPA
corresponde a la Fase 4.

| Flujo | Diseño | Implementación y verificación |
| --- | --- | --- |
| Arranque, instalación y catálogos | PLAN-01, PLAN-02, PLAN-03, PLAN-05 | T1.1, T2.1, T2.2 |
| Integridad y concurrencia | PLAN-04 | T3.1, T3.2 |
| Sesión, menú, RBAC y auditoría | PLAN-06, PLAN-07 | T4.1, T4.2, T4.3 |
| Salida de fase | PLAN-02, PLAN-04, PLAN-05, PLAN-06, PLAN-07 | T5.1 |

### Cinco criterios de salida de la Fase 1

| Criterio | Comprobación | Evidencia prevista |
| --- | --- | --- |
| 1 | `php artisan migrate:fresh --seed` en PostgreSQL desechable finaliza sin errores. | T2.2, T5.1 / comando y salida 0. |
| 2 | Existen exactamente 22 tablas de dominio más `personal_access_tokens`. Los objetos internos del framework se cuentan aparte. | T2.2, T5.1 / consulta de catálogo con nombres y conteo. |
| 3 | `POST /api/auth/login` del decano demo con la contraseña indicada en Fase 1 devuelve un token y nueve ítems de menú. | T4.3, T5.1 / estado exitoso, token presente sin imprimir su valor y conteo de nueve. |
| 4 | Login con contraseña incorrecta devuelve 401 y crea un registro `LOGIN_FAIL` en `bitacora_auditoria`. | T4.3, T5.1 / respuesta y fila nueva con IP del intento. |
| 5 | `GET /api/menu` con el token del postulante demo devuelve exactamente los seis ítems autorizados. | T4.3, T5.1 / códigos dashboard, convocatorias, documentos, postulaciones, pagos y ranking en el orden de catálogo. |

## 2. Tareas detalladas

### T1.1 [SETUP] Preparar un backend ejecutable y una base de pruebas
**Status:** COMPLETED
**Depends on:** —
**Traceability:** PLAN-01, RF-01.1, RB-03
**Files:** CREATE `backend/`, `backend/.env.example`, configuración y migración Sanctum
**Objective:** Arrancar Laravel 11+ con PHP y Composer compatibles y conexión PostgreSQL 15+.
**Work:** Configurar API, idioma español, zona America/La_Paz, proveedor Usuario, CORS para tres orígenes y almacenamiento. Adaptar la migración Sanctum a `tokenable_id VARCHAR(40)` con índice compuesto y retirar migraciones predeterminadas de identidad y sesiones. Preparar PostgreSQL desechable y disco público de normativa y privado de expedientes.
**Done when:** Composer y Artisan arrancan, se comprueba la conexión de prueba y el enlace público deja los expedientes fuera.
**Verification:** PASS
**Command:** `composer validate --no-check-publish`, `php artisan --version`, `php artisan storage:link`, `psql -h 127.0.0.1 -p 55441 -U postgres -d fase1_pruebas -Atc 'SELECT version()'`
**Exit code:** 0
**Evidence:** 2026-11-26. Laravel 12.74.0, PHP 8.2.12, PostgreSQL 18.0. Composer validó el manifiesto, Artisan creó el enlace al disco público y psql respondió desde la base local desechable.

### T2.1 [IMPL] Instalar el catálogo y los datos de dominio desde una base vacía
**Status:** COMPLETED
**Depends on:** T1.1
**Traceability:** PLAN-02, PLAN-03, PLAN-05, RF-01.1, RF-01.2, RF-02.1, RB-01, RB-02, RB-04, RB-05, SC-01.1.1, SC-01.2.1, SC-02.1.1
**Files:** CREATE `backend/database/migrations/`, `backend/database/seeders/`, `backend/app/Models/`; USE `database/schema_completo.sql` y `docs/normativa/` si existe
**Objective:** Obtener una instalación PostgreSQL utilizable por el backend y semillas repetibles.
**Work:** Migrar las 22 tablas por dependencia, conservar restricciones, siete índices, cuatro funciones y cinco triggers canónicos e implementar rollback inverso. Configurar modelos de dominio, ocho claves naturales, BIGSERIAL, desempate y operaciones por clave compuesta completa. Sembrar cinco roles y usuarios con hash, nueve menús y matriz, dos planes, tres PDFs con SHA-256, al menos 20 cargos y las tres convocatorias demo. En docencia asignar cinco plazas por cargo. Reutilizar los archivos de normativa o generar PDF válido, aplicar el protocolo de bloqueos del plan en cargas de ofertas y áreas.
**Done when:** La instalación semilla permite consultar relaciones, permisos y catálogos, y repetir la carga sin duplicar filas, asociaciones ni documentos.
**Verification:** PASS
**Command:** `php artisan migrate:fresh --seed`; `php artisan db:seed`
**Exit code:** 0
**Evidence:** 2026-11-26. Ocho migraciones aplicadas y semillas completas ejecutadas de nuevo en PostgreSQL 18.0. El cotejo de catálogo y la repetición por conteos se verifican en T2.2.

### T2.2 [TEST] Cotejar migraciones, rollback, modelos y semillas con PostgreSQL
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-02, PLAN-03, PLAN-05, RF-01.1, RF-01.2, RF-02.1, SC-01.1.1, SC-01.1.2, SC-01.2.1, SC-02.1.1
**Files:** CREATE pruebas de instalación, relaciones y semillas en `backend/tests/Feature/`
**Objective:** Demostrar equivalencia del esquema y recuperación de una instalación.
**Work:** Comparar dos bases desechables, una migrada y otra cargada desde el SQL canónico. Cotejar catálogo y definiciones de columnas, restricciones, índices, funciones y triggers. Verificar tablas y tokens por separado, rollback y nueva aplicación, CI con cero inicial, claves compuestas, rechazo de duplicados y FK inválidas. Repetir seeds y contrastar conteos, permisos, archivos y hashes.
**Done when:** La prueba detecta DDL divergente, el rollback no deja objetos de dominio residuales y la segunda carga conserva los fixtures.
**Verification:** PASS
**Command:** `php artisan migrate:fresh --seed`; `php artisan migrate:rollback`; consulta `pg_tables`; `php artisan migrate --seed`; `php artisan test --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Rollback de ocho migraciones dejó cero tablas de aplicación. EsquemaTest pasó el cotejo con SQL canónico, 22 tablas, siete índices, cinco triggers, VARCHAR(40) de Sanctum, relaciones y repetición de semillas.

### T3.1 [IMPL] Proteger los flujos de escritura que cambian límites y puntajes
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-04, RB-04, RF-01.2, SC-01.2.2, SC-01.2.3
**Files:** CREATE lógica de transacción de persistencia en `backend/app/`
**Objective:** Habilitar las escrituras protegidas que consumirán los flujos académicos posteriores.
**Work:** En READ COMMITTED usar SELECT FOR UPDATE independiente antes de leer y mutar. Bloquear convocatoria para cupos y máximo, oferta para pesos, y oferta seguida de postulación para notas. Orden global convocatoria → oferta → postulación y orden estable entre pares. Incluir cambios de límites y estados que compiten, recarga de resultados, rollback, timeout y reintentos acotados para 40P01/40001. Conservar DDL y fórmulas canónicas.
**Done when:** Cada camino modifica solo después de conseguir los bloqueos pertinentes y devuelve puntajes persistidos para calificaciones.
**Verification:** PASS
**Command:** `php artisan test --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. ConcurrenciaTest confirmó el flujo transaccional de oferta, área, postulación y notas. Se observaron bloqueos reales y se verificaron los valores persistidos.

### T3.2 [TEST] Probar los cinco triggers y las carreras con dos conexiones
**Status:** COMPLETED
**Depends on:** T3.1
**Traceability:** PLAN-04, RB-04, RF-01.2, SC-01.2.2, SC-01.2.3
**Files:** CREATE pruebas PostgreSQL concurrentes en `backend/tests/Feature/`
**Objective:** Reproducir la espera y verificar el resultado después de commit o rollback.
**Work:** Usar dos conexiones de escritura independientes, fixtures confirmados, barreras observables y timeout. Probar último cupo, peso y lugar de postulación: A ocupa el margen, B espera, A confirma y B se rechaza; al revertir A, B puede proceder. Verificar duplicados y el caso inicial sin hijos. Competir con mérito y examen de la misma postulación y comprobar que ambos aportan al resultado y que la versión aumenta dos veces. Cubrir inserción, actualización y borrado, promedio, ponderación, agregado vacío y desempate obsoleto. Liberar conexiones y limpiar fixtures aun ante fallo.
**Done when:** La evidencia identifica las dos conexiones y muestra espera, estados finales, versiones y ausencia de violaciones en PostgreSQL.
**Verification:** PASS
**Command:** `php artisan test --filter 'ConcurrenciaTest|SeguridadTest'`
**Exit code:** 0
**Evidence:** 2026-11-26. PostgreSQL mostró `wait_event_type=Lock` con bloqueador para cada carrera. Se verificaron el rechazo al agotar margen, la continuación tras rollback, los dos puntajes confirmados y el incremento de dos versiones.

### T4.1 [IMPL] Completar autenticación, perfil y menú dinámico
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-06, RB-03, RB-05, RB-06, RB-07, RF-03.1, RF-03.2, SC-03.1.1, SC-03.1.2, SC-03.1.3, SC-03.2.1, SC-03.2.2
**Files:** CREATE controladores, Form Requests y consulta compartida en `backend/app/`; MODIFY `backend/routes/api.php` y `backend/bootstrap/app.php`
**Objective:** Completar inicio, alta y continuidad de sesión con Bearer Token.
**Work:** Implementar login, registro únicamente como POSTULANTE, perfil, preferencias, menú y logout de token actual. Guardar auditoría de login y logout; mantener transacciones de token y alta, y traducir 23505 de correo, CI o registro a 422 por campo. Responder 401, 403 y 422 en español conforme a la spec. Consultar ítems activos y legibles del rol vigente, ordenados por orden y código.
**Done when:** Usuarios demo pueden obtener y usar tokens, las preferencias persisten, el menú refleja permisos actuales y las respuestas excluyen contraseñas.
**Verification:** PASS
**Command:** `php artisan route:list --path=api`; `php artisan test --display-warnings`
**Exit code:** 0
**Evidence:** 2026-11-26. Seis rutas API, tokens Bearer reales, 401/403/422, alta concurrente duplicada rechazada, menú por rol, preferencias persistidas y revocación individual comprobados.

### T4.2 [IMPL] Aplicar RBAC y auditoría a solicitudes protegidas
**Status:** COMPLETED
**Depends on:** T4.1
**Traceability:** PLAN-07, RB-05, RB-06, RB-07, RF-04.1, RF-04.2, SC-04.1.1, SC-04.2.1
**Files:** CREATE `backend/app/Http/Middleware/CheckRoleMenu.php` y `RegistrarAuditoria.php`; MODIFY `backend/bootstrap/app.php` y `backend/routes/api.php`
**Objective:** Autorizar la acción declarada y conservar trazabilidad de sus efectos.
**Work:** Registrar alias, autenticar primero, verificar permiso read o write de la matriz y emitir 403 con ACCESO_DENEGADO antes del efecto de negocio. Auditar mutaciones protegidas, con IP, ruta, acción y CI, mediante lista permitida de detalle. Conservar denegaciones si la operación se revierte y evitar duplicar LOGOUT.
**Done when:** Una ruta protegida de prueba demuestra la diferencia entre permiso de lectura y escritura, y sus eventos se persisten sin secretos.
**Verification:** PASS
**Command:** `php artisan test --filter 'ConcurrenciaTest|SeguridadTest'`
**Exit code:** 0
**Evidence:** 2026-11-26. El postulante pudo leer convocatorias y recibió 403 al intentar escribir. La ruta protegida de evaluación confirmó denegación sin efecto, escritura permitida y detalle de bitácora sin secretos.

### T4.3 [TEST] Verificar contratos HTTP, permisos efectivos y almacenamiento
**Status:** COMPLETED
**Depends on:** T4.2
**Traceability:** PLAN-01, PLAN-06, PLAN-07, RF-03.1, RF-03.2, RF-04.1, RF-04.2, SC-03.1.1, SC-03.1.2, SC-03.1.3, SC-03.2.1, SC-03.2.2, SC-04.1.1, SC-04.2.1
**Files:** CREATE pruebas HTTP e integración en `backend/tests/Feature/`
**Objective:** Demostrar el recorrido desde la petición hasta la respuesta y la bitácora.
**Work:** Probar tokens reales, CI string, login válido, contraseña incorrecta, cuenta inactiva, validación, registro concurrente duplicado y exclusión de privilegios. Verificar perfil, preferencia inválida, dos tokens y revocación de uno, menú ordenado, ítem inactivo y lista vacía. Probar lectura/escritura, denegación sin mutación, metadatos de auditoría y exclusión de secretos. Comprobar preflight para orígenes previstos y ajenos, normativa enlazada y expediente inaccesible directamente.
**Done when:** La suite demuestra los resultados esperados de cada contrato y los efectos persistentes asociados.
**Verification:** PASS
**Command:** `php artisan test --filter 'ConcurrenciaTest|SeguridadTest'`; comprobación PowerShell de `public/storage`
**Exit code:** 0
**Evidence:** 2026-11-26. Diez pruebas y 107 aserciones, incluidas sesiones, 401/403/422, concurrencia de registro, seis ítems del postulante, bitácora y CORS. Se observaron tres PDFs públicos y un expediente de prueba fuera del enlace.

### T5.1 [VERIFY] Cerrar los cinco criterios obligatorios de la Fase 1
**Status:** COMPLETED
**Depends on:** T2.2, T3.2, T4.3
**Traceability:** PLAN-02, PLAN-04, PLAN-05, PLAN-06, PLAN-07, SC-01.1.1, SC-03.1.1, SC-03.1.3, SC-03.2.1, SC-04.2.1
**Files:** MODIFY evidencia de `tasks.md` y enlazar resultados saneados
**Objective:** Comprobar la instalación completa y el contrato integrado antes de iniciar la Fase 2.
**Work:** Ejecutar los cinco criterios de la tabla inicial desde una base limpia. Ejecutar también la suite completa, revisar permisos, concurrencia y auditoría y registrar comando, entorno, código de salida y evidencia sanitizada. Actualizar el progreso generado y verificar el módulo.
**Done when:** Los cinco criterios y las pruebas de integración pasan con evidencia específica, y el tablero queda sincronizado.
**Verification:** PASS
**Command:** `php artisan migrate:fresh --seed`; `psql` con consulta a `pg_tables`; `php artisan test --display-warnings`; `sdd_validate.py progress` y `check`
**Exit code:** 0
**Evidence:** 2026-11-26. Migración limpia y seeds con salida 0, catálogo 22|1, decano con token y nueve ítems, login erróneo 401 con LOGIN_FAIL e IP, y seis ítems del postulante. Suite completa con 12 pruebas, 133 aserciones y salida 0.

## 3. Bitácora

- 2026-11-26. Backlog inicial derivado de la especificación v2 y el plan v1.
  Todas las tareas quedan en `PENDING` con comprobaciones funcionales
  `NOT_RUN`.
- Tras cada transición ejecutar `python .sdd/tools/sdd_validate.py progress
  docs/specs/01-base-de-datos-y-modelos/tasks.md`. Antes de ejecutar o cerrar
  el módulo, usar `python .sdd/tools/sdd_validate.py check
  docs/specs/01-base-de-datos-y-modelos`.

- 2026-11-26. Ejecución local con PHP 8.2.12, Laravel 12.74.0 y PostgreSQL
  18.0. La base de integración fue `fase1_pruebas` en el puerto 55441.
  Para reproducir la suite en otra base desechable, configurar sus variables
  de conexión y `FASE1_DB_DESECHABLE=1` antes de ejecutar `php artisan test`.
  Durante la ejecución no había metadatos Git en la copia de trabajo.
  SHA-256 del inventario de código, configuración plantilla, dependencias,
  pruebas y fixtures verificados: `97341b5f0d37257091514f4e1ff6362bb154d7d2b802bd4c623f7899557be9f9`.
- 2026-11-26. Los tres PDF de demostración se usaron porque los originales
  no estaban disponibles. Se comprobó la publicación de normativa y el
  almacenamiento privado de expedientes. Las comprobaciones de interfaz
  React corresponden a la Fase 4.
