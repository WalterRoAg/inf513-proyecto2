# Tasks: Fase 4 — Frontend React, temas y UI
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
| T1.1 | COMPLETED | [SETUP] Preparar SPA y entorno de integración | 157 paquetes instalados y lockfile generado. TypeScript terminó sin diagnósticos. |
| T2.1 | COMPLETED | [IMPL] Sesión, once rutas y menú dinámico | Edge confirmó el menú de los cinco roles y su restauración, la revocación del token, el acceso denegado con sesión y la navegación a la bandeja del evaluador. |
| T2.2 | COMPLETED | [IMPL] Temas y accesibilidad | Edge verificó persistencia del tema, modo, escala y contraste y límites de Auto. La revisión visual de login y acceso denegado a 390×844 y 1440×900 confirmó fondo negro, texto blanco, bordes y acento amarillos y ausencia de desbordamiento. Capturas en evidencias/. |
| T2.3 | COMPLETED | [IMPL] Búsqueda global y contador de visitas | Edge consultó INF513 y abrió las categorías de búsqueda. PostgreSQL confirmó los contadores de ruta y sitio durante ambos recorridos. |
| T2.4 | COMPLETED | [TEST] Verificar sesión, accesibilidad, búsqueda y visitas | Ocho escenarios de Edge y una prueba focalizada de búsqueda aprobaron en la build local. Se observaron los cinco menús, token revocado, 403, teclado, 390×844 y 1440×900, límites de Auto y contador sin incrementos por query al perder la confirmación. Laravel verificó registro con CI textual y validación 422. |
| T3.1 | COMPLETED | [IMPL] Usuarios y catálogo académico (CU1–CU2) | DECANO abrió ofertas, creó una cuenta con CI de ceros iniciales, la encontró y cambió su estado. |
| T3.2 | COMPLETED | [IMPL] Postulación y normativa con PDF (CU3) | POSTULANTE descargó tres normativas y su expediente, y el API rechazó la descarga sin credenciales. DECANO versionó un PDF. |
| T3.3 | COMPLETED | [IMPL] Evaluación, ranking y adjudicación (CU4–CU6) | DECANO guardó requisitos, habilitó y obtuvo 86.00. La pantalla bloqueó la plaza hasta resolver el empate y confirmó adjudicación y revocación. |
| T3.4 | COMPLETED | [TEST] Verificar catálogos, expedientes, normativa y evaluación | Edge verificó la descarga de tres normativas, versionado, CI textual, PDF, 86.00, empate y adjudicación/revocación. Laravel verificó duplicidades, cupos, SHA-256, permisos, área ponderada y escrituras concurrentes en PostgreSQL. Ambas ejecuciones terminaron con salida 0. |
| T4.1 | COMPLETED | [IMPL] Métodos, planes, contado, cuotas y comprobantes (CU9) | POSTULANTE recibió 402 sin avanzar de estado. La reanudación reprodujo clave y carga después de la recarga. Se confirmó el contado, las dos cuotas y el comprobante. |
| T4.2 | COMPLETED | [TEST] Verificar pagos y reconciliación sin duplicados | Edge verificó 402, mismo Idempotency-Key y carga tras perder la respuesta, contado, cuotas y comprobante. Laravel verificó titularidad, 409, vencimiento, método predeterminado y concurrencia. PostgreSQL confirmó cero obligaciones de prueba con más de un cobro PAGADO. |
| T5.1 | COMPLETED | [IMPL] Auditoría y dashboard por rol (CU7–CU8) | DECANO consultó los KPI y gráficos reales y recuperó en la bitácora el LOGIN_FAIL generado durante la prueba. |
| T5.2 | COMPLETED | [TEST] Verificar métricas y bitácora por rol | Edge verificó las métricas y el filtro LOGIN_FAIL como DECANO, y la denegación de rutas fuera del menú. Laravel verificó dashboard, auditoría saneada y alcance por rol. Ambas ejecuciones terminaron con salida 0. |
| T6.1 | COMPLETED | [IMPL] Build en subcarpeta y guía TecnoWeb | Las tres compilaciones terminaron con salida 0. Se inspeccionaron prefijo de assets y URL API incorporada en dist. Edge cargó rutas profundas y descargas en la raíz y el montaje local de la subcarpeta. La configuración Apache distingue API y fallback de SPA. |
| T6.2 | COMPLETED | [TEST] Ejecutar recorridos integrados POSTULANTE y DECANO | Edge en dos builds con Laravel y PostgreSQL reales. Raíz: ocho pruebas más búsqueda focalizada, todas con salida 0. Subcarpeta: nueve pruebas, salida 0. Pasaron POSTULANTE, DECANO y acceso de EVALUADOR asignado, rutas profundas, API 404 JSON, tres PDF demo (CONV-01-2026, CONV-02-2026, RES-021-2023) y pagos simulados. La build previa falló el acento de alto contraste y la final corrigió ese resultado. |
| T6.3 | COMPLETED | [TEST] Ejecutar regresión backend de las Fases 1–3 | Segunda ejecución con PostgreSQL 18 desechable fase4_regresion y FASE1_DB_DESECHABLE=1. Salida 0, 39 pruebas aprobadas y 562 aserciones. Incluyó la prueba de alta concurrente que falló la primera vez. Sin cambios de código en backend. |
| T6.4 | COMPLETED | [VERIFY] Verificar los cinco criterios y cerrar entrega | Los cinco criterios de spec §7 se verificaron localmente. Se inspeccionó el inventario, se extrajo y comparó por SHA-256 cada archivo. La copia sin metadatos Git queda documentada, junto con las comprobaciones externas condicionadas. Fecha efectiva 2026-11-26 19:52:27 -04:00 (America/La_Paz). |

## Checklist rápido

- [x] T1.1 [SETUP] Preparar SPA y entorno de integración
- [x] T2.1 [IMPL] Sesión, once rutas y menú dinámico
- [x] T2.2 [IMPL] Temas y accesibilidad
- [x] T2.3 [IMPL] Búsqueda global y contador de visitas
- [x] T2.4 [TEST] Verificar sesión, accesibilidad, búsqueda y visitas
- [x] T3.1 [IMPL] Usuarios y catálogo académico (CU1–CU2)
- [x] T3.2 [IMPL] Postulación y normativa con PDF (CU3)
- [x] T3.3 [IMPL] Evaluación, ranking y adjudicación (CU4–CU6)
- [x] T3.4 [TEST] Verificar catálogos, expedientes, normativa y evaluación
- [x] T4.1 [IMPL] Métodos, planes, contado, cuotas y comprobantes (CU9)
- [x] T4.2 [TEST] Verificar pagos y reconciliación sin duplicados
- [x] T5.1 [IMPL] Auditoría y dashboard por rol (CU7–CU8)
- [x] T5.2 [TEST] Verificar métricas y bitácora por rol
- [x] T6.1 [IMPL] Build en subcarpeta y guía TecnoWeb
- [x] T6.2 [TEST] Ejecutar recorridos integrados POSTULANTE y DECANO
- [x] T6.3 [TEST] Ejecutar regresión backend de las Fases 1–3
- [x] T6.4 [VERIFY] Verificar los cinco criterios y cerrar entrega

<!-- sdd:progress:end -->

Version: 1
Spec-SHA256: 4668a6100746f66db56e0f7aa2afe4aeafd65a52a95ed11efc40a31da4437411
Plan-SHA256: 9ec6ae8deae67a429c3e4cc73a324d927156d2d185a9e06e36d744155db233a4

## 1. Trazabilidad y estrategia

El backlog deriva de [spec.md](spec.md), [plan.md](plan.md), [AGENTS.md](../../../AGENTS.md), [la constitución](../../constitution.md) y [el esquema SQL canónico](../../../database/schema_completo.sql). Cada tarea vincula decisiones PLAN, reglas RB, requisitos RF y escenarios SC. Las tareas de prueba complementan la implementación por flujo y la verificación final reúne los cinco criterios de la sección 7 de la especificación.

El esquema canónico fija las 22 tablas de dominio. Los recorridos usan la API para identidad y permisos, ofertas y áreas, expedientes, puntajes, adjudicación, cuotas, normativa, visitas y auditoría. La extensión durable de intentos de pago de Fase 3 se conserva. Las aserciones de integración consultan el backend real y, cuando corresponde, PostgreSQL desechable con fixtures aislados. Las pruebas de concurrencia del servidor permanecen en la regresión de Laravel.

Los comandos de cada bloque están previstos para la ejecución y se corren desde frontend salvo indicación explícita. Registrar el comando exacto, salida 0 y resultado observado antes de marcar una tarea COMPLETED. Conservar trazas y capturas saneadas. Las verificaciones externas de TecnoWeb, PDF oficiales finales y Stripe Test se registran según disponibilidad.

## 2. Tareas detalladas

### T1.1 [SETUP] Preparar SPA y entorno de integración
**Status:** COMPLETED
**Depends on:** —
**Traceability:** PLAN-01, RB-01, RF-04.1, SC-04.1.1
**Files:** frontend/package.json, package-lock.json, vite.config.ts, tsconfig, .env.example, src/, playwright.config.ts
**Objective:** Preparar SPA y entorno de integración.
**Work:** Inicializar React, TypeScript, Vite, Tailwind, Router, Axios, Lucide y Recharts con lockfile y scripts build, typecheck y test:e2e. Tipar contrato JSON español, errores por campo, CI textual y decimales; configurar ambientes, API Laravel real, PostgreSQL desechable y fixtures por escenario.
**Done when:** Instalación limpia, arranque y typecheck reproducibles con dependencias locales y plantillas sin secretos.
**Verification:** PASS
**Command:** `npm install --fetch-retries=0 --no-audit --no-fund`; `npm run typecheck`
**Exit code:** 0
**Evidence:** 157 paquetes instalados y lockfile generado. TypeScript terminó sin diagnósticos.

### T2.1 [IMPL] Sesión, once rutas y menú dinámico
**Status:** COMPLETED
**Depends on:** T1.1
**Traceability:** PLAN-02, RB-02, RB-04, RF-01.1, SC-01.1.1, SC-01.1.2
**Files:** frontend/src/{router,auth,layouts,api}/
**Objective:** Sesión, once rutas y menú dinámico.
**Work:** Registrar /login, /register, /dashboard, /documentos, /convocatorias, /postulaciones, /evaluacion, /ranking, /pagos, /usuarios y /auditoria. Aplicar layouts público y privado, restaurar sesión con /auth/me y /menu, resolver accesos y escritura desde menú y servidor, validar retorno interno y aislar caché por cuenta. Incorporar registro, logout y manejo diferenciado de 401, 403, 422 y red.
**Done when:** Acceso directo, refresco y cambio de cuenta respetan sesión y permiso actual. Menú de seis ítems para POSTULANTE y nueve para DECANO.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local`
**Exit code:** 0
**Evidence:** Edge confirmó el menú de los cinco roles y su restauración, la revocación del token, el acceso denegado con sesión y la navegación a la bandeja del evaluador.

### T2.2 [IMPL] Temas y accesibilidad
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-05, RB-03, RF-01.2, SC-01.2.1
**Files:** frontend/src/{theme,layouts,components}/
**Objective:** Temas y accesibilidad.
**Work:** Implementar Niños, Jóvenes y Adultos, modos Día/Noche/Auto por hora local, escala 85–130 %, alto contraste, persistencia y sincronización de preferencias soportadas. Incorporar teclado, foco visible, etiquetas, estados anunciados y diseño adaptable en ambos layouts.
**Done when:** Cambios inmediatos, valores restaurados al recargar y controles utilizables por teclado en móvil y escritorio.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-final-local`
**Exit code:** 0
**Evidence:** Edge verificó persistencia del tema, modo, escala y contraste y límites de Auto. La revisión visual de login y acceso denegado a 390×844 y 1440×900 confirmó fondo negro, texto blanco, bordes y acento amarillos y ausencia de desbordamiento. Capturas en evidencias/.

### T2.3 [IMPL] Búsqueda global y contador de visitas
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-01, PLAN-02, RB-04, RB-05, RF-01.3, SC-01.3.1, SC-01.3.2
**Files:** frontend/src/{search,visits,layouts}/
**Objective:** Búsqueda global y contador de visitas.
**Work:** Integrar búsqueda autenticada en cuatro categorías, mínimo dos caracteres y debounce de 300 ms. Cancelar e ignorar resultados obsoletos y resolver destinos autorizados. En el pie público y privado registrar una vez por entrada de ruta lógica. Tras timeout consultar por GET y mostrar cifras confirmadas por ruta y sitio.
**Done when:** El teclado abre registros autorizados. Cambiar query no incrementa y navegar de retorno incrementa una vez.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local`
**Exit code:** 0
**Evidence:** Edge consultó INF513 y abrió las categorías de búsqueda. PostgreSQL confirmó los contadores de ruta y sitio durante ambos recorridos.

### T2.4 [TEST] Verificar sesión, accesibilidad, búsqueda y visitas
**Status:** COMPLETED
**Depends on:** T2.2, T2.3
**Traceability:** PLAN-01, PLAN-02, PLAN-05, RB-01, RB-02, RB-03, RB-04, RB-05, RF-01.1, RF-01.2, RF-01.3, SC-01.1.1, SC-01.1.2, SC-01.2.1, SC-01.3.1, SC-01.3.2
**Files:** frontend/tests/e2e/navegacion.spec.ts
**Objective:** Verificar sesión, accesibilidad, búsqueda y visitas.
**Work:** Probar cinco cuentas, CI textual, token revocado, login rechazado, 403 y evaluador asignado. Verificar búsqueda concurrente, teclado, vacío y error. Comprobar deduplicación y timeout de visitas. Revisar 390×844 y 1440×900, foco, etiquetas, desbordamiento y modo Auto a las 05:59, 06:00, 17:59 y 18:00.
**Done when:** Assertions trazables y revisión visual con capturas saneadas, viewport, entorno y observaciones.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-final-local; npm run test:e2e -- --grep "búsqueda descarta" --output test-results-final-busqueda; php artisan test`
**Exit code:** 0
**Evidence:** Ocho escenarios de Edge y una prueba focalizada de búsqueda aprobaron en la build local. Se observaron los cinco menús, token revocado, 403, teclado, 390×844 y 1440×900, límites de Auto y contador sin incrementos por query al perder la confirmación. Laravel verificó registro con CI textual y validación 422.

### T3.1 [IMPL] Usuarios y catálogo académico (CU1–CU2)
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-03, RB-02, RB-06, RB-08, RF-02.1, RF-03.3, SC-02.1.1, SC-03.3.1
**Files:** frontend/src/features/{usuarios,convocatorias}/
**Objective:** Usuarios y catálogo académico (CU1–CU2).
**Work:** Integrar usuarios, roles, filtros, alta/edición y cambio de estado. Exponer al visitante convocatorias vigentes y ofertas. Integrar convocatorias, cargos, ofertas y áreas para autoridad según permiso, con validación local, errores 422 y actualización tras 409.
**Done when:** CI conserva ceros iniciales. Catálogo anónimo restringido a vigentes y autoridad puede configurar oferta y área conforme a cupos.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local`
**Exit code:** 0
**Evidence:** DECANO abrió ofertas, creó una cuenta con CI de ceros iniciales, la encontró y cambió su estado.

### T3.2 [IMPL] Postulación y normativa con PDF (CU3)
**Status:** COMPLETED
**Depends on:** T3.1
**Traceability:** PLAN-03, RB-06, RB-07, RB-08, RF-02.2, RF-02.3, SC-02.2.1, SC-02.3.1
**Files:** frontend/src/features/{postulaciones,documentos}/, frontend/src/api/
**Objective:** Postulación y normativa con PDF (CU3).
**Work:** Crear postulación con selección dependiente, modalidad, descripción y PDF inicial. Cargar anexos según estado y descargar expediente con Bearer y blob temporal revocable. Validar 5 MiB privado y 15 MiB normativo, tratar errores JSON recibidos como blob y respetar verificación SHA-256 del servidor. Listar tres normativas activas con descarga pública y alta/versionado autorizado.
**Done when:** El dueño y el personal autorizado acceden al PDF conforme al alcance. Los errores de permiso o integridad se muestran sin entregar archivo. El checkout se ofrece cuando corresponde.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local`
**Exit code:** 0
**Evidence:** POSTULANTE descargó tres normativas y su expediente, y el API rechazó la descarga sin credenciales. DECANO versionó un PDF.

### T3.3 [IMPL] Evaluación, ranking y adjudicación (CU4–CU6)
**Status:** COMPLETED
**Depends on:** T3.2
**Traceability:** PLAN-03, RB-06, RB-07, RB-08, RF-02.3, SC-02.3.2, SC-02.3.3
**Files:** frontend/src/features/{evaluacion,ranking}/
**Objective:** Evaluación, ranking y adjudicación (CU4–CU6).
**Work:** Integrar asignaciones, requisitos, habilitación/inhabilitación, méritos y nota general o por área. Excluir pendientes de pago y aplicar alcance de evaluador. Mostrar posiciones y puntajes de API, resolver empate en el corte con grupo completo, prioridad y justificación de al menos diez caracteres, adjudicar y revocar. Ante 409 recargar datos.
**Done when:** La UI muestra puntajes confirmados y respeta autoridad, asignación, cupo y corte, incluidos estados GANADOR y HABILITADO.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local`
**Exit code:** 0
**Evidence:** DECANO guardó requisitos, habilitó y obtuvo 86.00. La pantalla bloqueó la plaza hasta resolver el empate y confirmó adjudicación y revocación.

### T3.4 [TEST] Verificar catálogos, expedientes, normativa y evaluación
**Status:** COMPLETED
**Depends on:** T3.3
**Traceability:** PLAN-03, RB-06, RB-07, RB-08, RF-02.1, RF-02.2, RF-02.3, RF-03.3, SC-02.1.1, SC-02.2.1, SC-02.3.1, SC-02.3.2, SC-02.3.3, SC-03.3.1
**Files:** frontend/tests/e2e/academico.spec.ts
**Objective:** Verificar catálogos, expedientes, normativa y evaluación.
**Work:** Ejecutar alta/edición, duplicidad y CI textual, vigencia y exceso de cupo, tres descargas y versionado normativo, alta y duplicidad con PDF privado, tamaño e integridad alterada en fixture aislado, titularidad y asignación. Probar mérito 80 y examen 90 con final 86.00, área ponderada, empate de corte, carrera entre actores, adjudicación y revocación.
**Done when:** Resultados confirmados contra API y PostgreSQL. Conflictos de concurrencia dejan la UI actualizada y conservan el cupo.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local; php artisan test`
**Exit code:** 0
**Evidence:** Edge verificó la descarga de tres normativas, versionado, CI textual, PDF, 86.00, empate y adjudicación/revocación. Laravel verificó duplicidades, cupos, SHA-256, permisos, área ponderada y escrituras concurrentes en PostgreSQL. Ambas ejecuciones terminaron con salida 0.

### T4.1 [IMPL] Métodos, planes, contado, cuotas y comprobantes (CU9)
**Status:** COMPLETED
**Depends on:** T3.2
**Traceability:** PLAN-04, RB-06, RB-09, RF-03.1, SC-03.1.1, SC-03.1.2
**Files:** frontend/src/features/pagos/
**Objective:** Métodos, planes, contado, cuotas y comprobantes (CU9).
**Work:** Integrar métodos propios, predeterminado y borrado, planes activos y gestión autorizada, checkout en BOB, historial, cuotas con vencimientos y estados de API y comprobante imprimible. Persistir antes del POST UUID y carga mínima por ambiente, CI, tipo e ID de obligación. Ante timeout, red o resultado incierto conservar reserva y reanudar con idéntica clave y carga incluso tras recargar, sin reintento automático ni cobro paralelo. Tratar 402 y 409 en español y refrescar postulación tras confirmación.
**Done when:** Contado y primera cuota producen REGISTRADA confirmada. La operación incierta se puede retomar desde la misma cuenta. La reserva excluye credenciales y datos de tarjeta.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local`
**Exit code:** 0
**Evidence:** POSTULANTE recibió 402 sin avanzar de estado. La reanudación reprodujo clave y carga después de la recarga. Se confirmó el contado, las dos cuotas y el comprobante.

### T4.2 [TEST] Verificar pagos y reconciliación sin duplicados
**Status:** COMPLETED
**Depends on:** T4.1
**Traceability:** PLAN-04, RB-09, RF-03.1, SC-03.1.1, SC-03.1.2
**Files:** frontend/tests/e2e/pagos.spec.ts
**Objective:** Verificar pagos y reconciliación sin duplicados.
**Work:** Probar 4242 al contado y dos cuotas en postulaciones distintas, método predeterminado, cuota VENCIDA, titularidad, comprobante y rechazo 0002. Enviar el primer POST al backend real y perder su respuesta. Recargar, inspeccionar clave y carga idénticas en la reanudación y comprobar en PostgreSQL un único efecto confirmado. Añadir intento concurrente y conflicto 409.
**Done when:** Cada caso acredita transición, monto, cuotas y recaudación esperados. Registrar pasarela usada y constatación del efecto único.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local; php artisan test; psql -Atc (consulta de duplicados)`
**Exit code:** 0
**Evidence:** Edge verificó 402, mismo Idempotency-Key y carga tras perder la respuesta, contado, cuotas y comprobante. Laravel verificó titularidad, 409, vencimiento, método predeterminado y concurrencia. PostgreSQL confirmó cero obligaciones de prueba con más de un cobro PAGADO.

### T5.1 [IMPL] Auditoría y dashboard por rol (CU7–CU8)
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-03, RB-04, RB-10, RF-03.2, SC-03.2.1
**Files:** frontend/src/features/{auditoria,dashboard}/
**Objective:** Auditoría y dashboard por rol (CU7–CU8).
**Work:** Mostrar estadísticas confirmadas de negocio, finanzas, logins y visitas con Recharts adaptable y valores legibles fuera de gráficos. Integrar resumen de auditoría, filtros, paginación y detalle JSON saneado. Restringir datos por rol y menú efectivo.
**Done when:** Autoridad ve agregados y bitácora reales. Los demás roles reciben solo su alcance.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local`
**Exit code:** 0
**Evidence:** DECANO consultó los KPI y gráficos reales y recuperó en la bitácora el LOGIN_FAIL generado durante la prueba.

### T5.2 [TEST] Verificar métricas y bitácora por rol
**Status:** COMPLETED
**Depends on:** T5.1
**Traceability:** PLAN-03, RB-10, RF-03.2, SC-03.2.1
**Files:** frontend/tests/e2e/metricas.spec.ts
**Objective:** Verificar métricas y bitácora por rol.
**Work:** Generar LOGIN_FAIL real, comprobar filtros y detalle saneado como DECANO y cotejar gráficos/KPI con API, incluidos pagos y visitas. Probar acceso restringido para POSTULANTE y EVALUADOR.
**Done when:** Dashboard coincide con API y la bitácora refleja operaciones efectivamente realizadas, sin exposición entre roles.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-local; php artisan test`
**Exit code:** 0
**Evidence:** Edge verificó las métricas y el filtro LOGIN_FAIL como DECANO, y la denegación de rutas fuera del menú. Laravel verificó dashboard, auditoría saneada y alcance por rol. Ambas ejecuciones terminaron con salida 0.

### T6.1 [IMPL] Build en subcarpeta y guía TecnoWeb
**Status:** COMPLETED
**Depends on:** T2.1
**Traceability:** PLAN-06, RB-01, RB-11, RF-04.1, SC-04.1.1
**Files:** frontend/vite.config.ts, frontend/.env.example, configuración TecnoWeb, docs/operations-guide.md
**Objective:** Build en subcarpeta y guía TecnoWeb.
**Work:** Alinear VITE_BASE_PATH, basename y assets. Preparar / y /inf513/grupo09sa/proyecto2/. Configurar VITE_API_URL y CORS, separar /api del fallback SPA y documentar publicación y reversión del build sin afectar auditoría ni intentos de cobro.
**Done when:** Builds servibles con acceso directo, assets locales, respuestas JSON y descargas desde Laravel en ambas bases.
**Verification:** PASS
**Command:** `npm run build -- --outDir dist-local; npm run build; npm run build -- --outDir dist-e2e-final`
**Exit code:** 0
**Evidence:** Las tres compilaciones terminaron con salida 0. Se inspeccionaron prefijo de assets y URL API incorporada en dist. Edge cargó rutas profundas y descargas en la raíz y el montaje local de la subcarpeta. La configuración Apache distingue API y fallback de SPA.

### T6.2 [TEST] Ejecutar recorridos integrados POSTULANTE y DECANO
**Status:** COMPLETED
**Depends on:** T2.4, T3.4, T4.2, T5.2, T6.1
**Traceability:** PLAN-06, RB-01, RB-11, RF-04.1, SC-04.1.1, SC-04.1.3
**Files:** frontend/tests/e2e/{postulante,decano}.spec.ts, frontend/playwright.config.ts
**Objective:** Ejecutar recorridos integrados POSTULANTE y DECANO.
**Work:** Con navegador y backend reales ejecutar ambas rutas base y contextos aislados. POSTULANTE: menú, normativa, búsqueda, postulación con PDF, contado/cuotas, comprobante y contador. DECANO: menú, nueva versión normativa, evaluación, ranking, empate, adjudicación/revocación, LOGIN_FAIL, auditoría y dashboard. Registrar archivos normativos y modo Stripe local; documentar controles externos condicionados.
**Done when:** Los dos recorridos pasan sobre instalaciones con fixtures reproducibles. Verificar navegación directa, CORS, API y blobs con trazas saneadas.
**Verification:** PASS
**Command:** `npm run test:e2e -- --output test-results-final-local; npm run test:e2e -- --grep "búsqueda descarta" --output test-results-final-busqueda; npm run test:e2e -- --output test-results-final-subcarpeta`
**Exit code:** 0
**Evidence:** Edge en dos builds con Laravel y PostgreSQL reales. Raíz: ocho pruebas más búsqueda focalizada, todas con salida 0. Subcarpeta: nueve pruebas, salida 0. Pasaron POSTULANTE, DECANO y acceso de EVALUADOR asignado, rutas profundas, API 404 JSON, tres PDF demo (CONV-01-2026, CONV-02-2026, RES-021-2023) y pagos simulados. La build previa falló el acento de alto contraste y la final corrigió ese resultado.

### T6.3 [TEST] Ejecutar regresión backend de las Fases 1–3
**Status:** COMPLETED
**Depends on:** T6.2
**Traceability:** PLAN-06, RB-11, RF-04.1, SC-04.1.1, SC-04.1.3
**Files:** backend/tests/, tasks.md
**Objective:** Ejecutar regresión backend de las Fases 1–3.
**Work:** Ejecutar la suite de Laravel sobre PostgreSQL desechable con FASE1_DB_DESECHABLE=1. Verificar preservación de las 39 pruebas de referencia, incluidos permisos, auditoría, concurrencia e idempotencia. Registrar pruebas adicionales si las hay y el conteo observado.
**Done when:** Salida 0 en la suite completa y evidencia de que las 39 pruebas de referencia siguen pasando.
**Verification:** PASS
**Command:** `php artisan test`
**Exit code:** 0
**Evidence:** Segunda ejecución con PostgreSQL 18 desechable fase4_regresion y FASE1_DB_DESECHABLE=1. Salida 0, 39 pruebas aprobadas y 562 aserciones. Incluyó la prueba de alta concurrente que falló la primera vez. Sin cambios de código en backend.

### T6.4 [VERIFY] Verificar los cinco criterios y cerrar entrega
**Status:** COMPLETED
**Depends on:** T6.3
**Traceability:** PLAN-06, RB-01, RB-11, RF-04.1, SC-04.1.1, SC-04.1.2, SC-04.1.3
**Files:** README.md, docs/DOCUMENTACION_TECNICA.md, docs/operations-guide.md, tasks.md, 2026-2_INF513-P2_grupo09sa.tar.gz
**Objective:** Verificar los cinco criterios y cerrar entrega.
**Work:** Cotejar build, accesibilidad, recorridos POSTULANTE y DECANO, regresión y entrega con la sección 7 de spec. Documentar tres capas, 22 tablas y extensión de intentos, cuentas demo y pasos reproducibles. Revisar árbol, remoto e historial disponibles sin publicar e indicar si falta Git o remoto. Registrar fecha y hora observadas en America/La_Paz al cierre formal, empaquetar esa documentación y verificar listado, extracción limpia y SHA-256. Excluir secretos, .env reales, archivos privados, .git, vendor y node_modules. Documentar el estado remoto de TecnoWeb y los recursos externos según disponibilidad.
**Done when:** Cinco criterios con evidencia real, paquete reproducible e íntegro y verificación final del estado SDD. Comprobaciones externas condicionadas quedan registradas junto a los resultados locales.
**Verification:** PASS
**Command:** `python docs/tools/package_fase4.py; tar -tf 2026-2_INF513-P2_grupo09sa.tar.gz; python .sdd/tools/sdd_validate.py progress y check`
**Exit code:** 0
**Evidence:** Los cinco criterios de spec §7 se verificaron localmente. Se inspeccionó el inventario, se extrajo y comparó por SHA-256 cada archivo. La copia sin metadatos Git queda documentada, junto con las comprobaciones externas condicionadas. Fecha efectiva 2026-11-26 19:52:27 -04:00 (America/La_Paz).

## 3. Bitácora

Backlog inicial. Las pruebas, los resultados y la fecha efectiva de entrega se registrarán durante la ejecución y el cierre formal.

- 2026-11-26 (America/La_Paz). Primera regresión `php artisan test` con PostgreSQL 18 desechable y `FASE1_DB_DESECHABLE=1`: salida 1, 38 pruebas aprobadas y una falla al esperar el bloqueo en `ConcurrenciaTest`. Instalación de Chromium: salida 1 por DNS de cdn.playwright.dev. Se reutilizará Edge local.

- 2026-11-26 (America/La_Paz). Segunda ejecución de `php artisan test` en PostgreSQL desechable `fase4_regresion`: salida 0, 39 pruebas y 562 aserciones, incluida la carrera de registro. Backend sin cambios de código.
- 2026-11-26 (America/La_Paz). `E2E_BROWSER=msedge npm run test:e2e`: salida 0, cuatro pruebas. Confirmadas evaluación 86.00, desempate, adjudicación/revocación, normativa y auditoría de DECANO, descarga privada y pago idempotente con pérdida de respuesta de POSTULANTE y navegación a 390×844 y 1440×900. La primera corrida detectó el selector de apariencia; se corrigió su nombre accesible y pasó al repetir.
- 2026-11-26 (America/La_Paz). `npm run build` con base local, con base TecnoWeb y para integración local de subcarpeta: salida 0 en las tres variantes. Se validaron el prefijo de los activos y la URL API compilada de producción. La carga diferida del módulo de estadísticas eliminó el aviso de tamaño de bundle.

- 2026-11-26 19:52:27 -04:00 (America/La_Paz). Cierre local. `npm ci --offline --no-audit --no-fund` en carpeta temporal: salida 0, 157 paquetes instalados desde el lockfile. `git status --short`: salida 1, copia sin metadatos Git. Capturas revisadas en `evidencias/login-390.png` y `evidencias/rbac-1440.png`. La prueba de subcarpeta final corrigió el fallo de contraste observado en la build previa. TecnoWeb remoto, PDF oficiales y Stripe Test externo quedan condicionados al acceso.
