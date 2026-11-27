# Especificación de la Fase 1 — Datos, modelos y seguridad base

Status: APPROVED
Version: 2
Risk: crítico

## 1. Objetivo, contexto y alcance

Dejar operativo `backend/` con Laravel 11+, PHP 8.2+ compatible con la versión
seleccionada, Composer 2 y PostgreSQL 15+. La fase termina cuando se verifica
el esquema de 22 tablas de dominio, Sanctum, los cinco triggers, los datos demo
repetibles y los contratos REST de autenticación, menú y seguridad.

Incluye la persistencia base de los módulos posteriores. Los flujos académicos,
la descarga y gestión de documentos por API, Stripe, estadísticas, contador de
visitas y SPA se completan en las fases correspondientes.

Fuentes [Fase 1](../../sdd/01_BASE_DE_DATOS_Y_MODELOS.md),
[reglas globales](../../../AGENTS.md), [constitución v1](../../constitution.md) y
[esquema SQL canónico](../../../database/schema_completo.sql).
Los contratos de triggers se complementan con
[CU2, CU3 y CU5](../../sdd/02_API_REST_Y_REGLAS_NEGOCIO.md).

| Objetivo | Resultado |
| --- | --- |
| OBJ-01 | Esquema PostgreSQL íntegro y modelos consultables por sus claves de dominio. |
| OBJ-02 | Entorno demo reproducible con datos y permisos de FICCT 2026. |
| OBJ-03 | Sesiones Bearer, perfil, preferencias y menú para clientes REST. |
| OBJ-04 | Autorización en servidor y trazabilidad sin exposición de secretos. |

## 2. Actores y permisos

El visitante puede iniciar sesión o registrarse únicamente como `POSTULANTE`.
Un usuario autenticado accede a su perfil, preferencias, menú y cierre de
sesión. La matriz de semilla concede los permisos siguientes. Su concesión
habilita las rutas que declaren ese permiso y se combina con los controles de
propiedad, asignación y rol específicos de cada módulo.

| Rol | Lectura | Escritura |
| --- | --- | --- |
| ADMIN, DECANO, VICEDECANO | Los nueve menús | Los nueve menús |
| EVALUADOR | Dashboard, convocatorias, documentos, evaluación, ranking | Evaluación |
| POSTULANTE | Dashboard, convocatorias, documentos, postulaciones, pagos, ranking | Postulaciones, pagos |

## 3. Datos funcionales e invariantes

**RB-01.** Las migraciones preservan las columnas, tipos, restricciones, claves
foráneas, valores iniciales y acciones de borrado del SQL canónico §§1–6.
La Fase 1 §2 define el orden de migración. El conjunto
de dominio se distribuye así. Las tablas internas del framework se cuentan
aparte. Se omiten las migraciones predeterminadas de `users`,
`password_reset_tokens` y `sessions`.

| Grupo | Tablas |
| --- | --- |
| RBAC | `rol`, `usuario`, `menu_item`, `rol_menu` |
| Normativa | `documento_normativo` |
| Convocatorias | `convocatoria`, `cargo`, `oferta`, `area_examen` |
| Postulación y evaluación | `postulacion`, `expediente`, `asignacion_evaluador`, `evaluacion_requisito`, `merito`, `examen`, `desempate` |
| Pagos | `metodo_pago`, `plan_pago`, `pago_transaccion`, `cuota_pago` |
| Auditoría y visitas | `bitacora_auditoria`, `visita_pagina` |

**RB-02.** Eloquent declara explícitamente las claves string no incrementales
`cod_rol`, `ci`, `cod_menu`, `cod_documento`, `cod_convocatoria`, `sigla`,
`cod_plan` y `ruta` en sus modelos respectivos. Las identidades compuestas
son `rol_menu(cod_rol,cod_menu)`, `oferta(cod_convocatoria,sigla_cargo)` y
`area_examen(cod_convocatoria,sigla_cargo,area)`. Se consultan por los
componentes pertinentes con relaciones explícitas. `desempate.postulacion_id`
es `BIGINT` no incremental en PostgreSQL, con tipo `int` en Eloquent, y
referencia a la postulación. Las demás claves
numéricas de dominio usan `id` BIGSERIAL según AGENTS.md. Se conservan las
relaciones y conversiones de Fase 1 §3, con timestamps automáticos desactivados
en los modelos de dominio, fechas convertidas y `detalle` de auditoría como array.

**RB-03.** `Usuario` es la identidad autenticable, usa `HasApiTokens` y
oculta `password` al serializar. El proveedor `users` usa dicho modelo. El
`ci` es VARCHAR(20), solo dígitos, y se conserva como texto, incluidos ceros
iniciales. Correo y CI son únicos y el registro no nulo es único.
`personal_access_tokens.tokenable_id` es VARCHAR(40), con índice compuesto
`(tokenable_type, tokenable_id)`. Este índice corresponde a Sanctum.

**RB-04.** PostgreSQL aplica las definiciones exactas de los cinco triggers
por fila y sus funciones según el SQL canónico §8.

| Trigger | Resultado |
| --- | --- |
| `trg_validar_cupo_oferta` | `BEFORE INSERT OR UPDATE` en `oferta`. Rechaza una suma superior a `plazas_totales`, excluyendo del agregado la clave de la nueva fila antes de sumar su valor. |
| `trg_validar_peso_areas` | `BEFORE INSERT OR UPDATE` en `area_examen`. Rechaza una suma superior a 100.00 por oferta, excluyendo el área de la nueva fila antes de sumar su peso. CU5 exige 100.00 exacto al calificar cuando hay áreas. |
| `trg_validar_max_postulaciones` | `BEFORE INSERT` en `postulacion`. Rechaza si el recuento del postulante en esa convocatoria ya alcanzó `max_postulaciones`. El UNIQUE impide duplicar la misma oferta para ese postulante. |
| `trg_recalcular_merito` | `AFTER INSERT OR UPDATE OR DELETE` en `merito`. Invoca `fn_recalcular_puntajes`. |
| `trg_recalcular_examen` | `AFTER INSERT OR UPDATE OR DELETE` en `examen`. Invoca `fn_recalcular_puntajes`. |

La función utiliza `COALESCE(NEW.postulacion_id, OLD.postulacion_id)` para
identificar la postulación. Mérito y examen admiten puntajes de 0 a 100.

- Méritos: `COALESCE(ROUND(AVG(puntaje), 2), 0)` de los méritos de la postulación.
- Examen con áreas: `COALESCE(ROUND(SUM(puntaje * (peso / 100.0)), 2), 0)`
  sobre las filas de examen que coinciden con un área de la oferta mediante
  `area_examen.area = LOWER(examen.area)`. Se suma cada fila coincidente,
  sin promediar por área ni redistribuir el peso de áreas sin calificación.
- Examen sin áreas: `COALESCE(ROUND(AVG(puntaje), 2), 0)` de la postulación.
  CU5 usa `general` en ese caso.
- Final: `ROUND(0.40 * puntaje_meritos + 0.60 * puntaje_examen, 2)`. Cada
  recálculo incrementa `evaluacion_version` en uno e invalida el desempate
  de la versión anterior. Los tres resultados almacenados están sujetos a
  los CHECK de 0 a 100 del SQL.

Los siete índices explícitos de dominio son los del SQL canónico §7.

| Índice | Tabla y columnas |
| --- | --- |
| `idx_postulacion_oferta` | `postulacion(cod_convocatoria, sigla_cargo)` |
| `idx_postulacion_postulante` | `postulacion(postulante_ci)` |
| `idx_bitacora_fecha` | `bitacora_auditoria(fecha DESC)` |
| `idx_bitacora_accion` | `bitacora_auditoria(accion)` |
| `idx_pago_usuario` | `pago_transaccion(usuario_ci)` |
| `idx_merito_postulacion` | `merito(postulacion_id)` |
| `idx_examen_postulacion` | `examen(postulacion_id)` |

**RB-05.** Los seeders de Fase 1 §4 se pueden repetir sin duplicar filas ni
asociaciones. Incluyen los cinco usuarios y roles de la fuente con las
credenciales de prueba especificadas y contraseñas almacenadas como hash.
Incluyen los nueve pares menú/ruta del catálogo, del dashboard a auditoría,
la matriz de §2, `PLAN-CONTADO` de una cuota y `PLAN-2-CUOTAS` de dos.

- Los documentos son `RES-021-2023`, `CONV-01-2026` y `CONV-02-2026`, con
  metadatos de catálogo y SHA-256 del PDF almacenado. Si faltan en
  `docs/normativa/`, se admiten PDFs de demostración válidos como prescribe la fuente.
- El catálogo tiene al menos 20 cargos, usando los códigos de Fase 1 §4 cuando
  los PDFs originales no estén disponibles.
- `CONV-01-2026-DOC` tiene 20 plazas, ofertas INF513/INF312/INF220/MAT302 y
  áreas escrito 60/práctico 40. El fixture asigna cinco plazas a cada uno de
  los cuatro cargos. `CONV-01-2026-SALA` tiene 32 plazas, con
  LAB-COMP 20 (soporte técnico 50/redes 25/software 25), LAB-REDES 3,
  LAB-SOFT 6 y LAB-ELEC 3. `CONV-01-2026-LAB` tiene dos plazas LAB-SERV y
  áreas práctico 60/teórico 40. Las tres están abiertas y cuestan 50.00 BOB.
  Se preservan los códigos de tipo y área definidos en la fuente.

**RB-06.** Toda mutación `POST`, `PUT`, `PATCH` usa `FormRequest` con
`messages()` en español. La respuesta de éxito usa `ok: true`, `mensaje`
y `data`. La validación devuelve 422 con `ok: false`, `mensaje:
"Errores de validación"` y `errors` por campo. Los errores de autenticación
y autorización utilizan `ok: false` y un mensaje en español.

| HTTP | Condición | Mensaje |
| --- | --- | --- |
| 401 | Login con correo desconocido o contraseña incorrecta | Credenciales incorrectas. |
| 403 | Login con credenciales correctas y cuenta inactiva | La cuenta está inactiva. |
| 403 | Usuario sin permiso para el recurso | No tiene permisos para acceder a este recurso. |
| 422 | Entrada inválida o registro duplicado por `correo`, `ci` o `registro` | Errores de validación |

En un registro duplicado, `errors` identifica los campos en conflicto con
mensajes en español, incluso cuando la restricción UNIQUE detecta el conflicto
durante el guardado. La validación de entrada precede a la comprobación de
credenciales y estas se comprueban antes de evaluar si la cuenta está activa.

**RB-07.** Auditar `LOGIN_OK`, `LOGIN_FAIL`, `LOGOUT`, `ACCESO_DENEGADO`
y las mutaciones protegidas. Guardar IP, recurso y acción, CI cuando esté
disponible, correo del intento cuando aplique y detalle JSON. Excluir
contraseñas, tokens, cabeceras de autorización, claves y números de tarjeta.

## 4. Flujos, estados y comportamiento observable

| Endpoint | Entrada y resultado |
| --- | --- |
| `POST /api/auth/login` | Correo y contraseña. Si las credenciales corresponden a un usuario activo, emite token y devuelve `data: {token, usuario, menu}`. Un intento fallido se audita y no emite token. |
| `POST /api/auth/register` | CI, registro, nombres, apellidos, correo, contraseña y teléfono. Crea únicamente un `POSTULANTE` y devuelve token, usuario y menú. La entrada inválida o en conflicto conserva la integridad de usuarios y tokens. |
| `POST /api/auth/logout` | Revoca el Bearer Token actual y deja el evento de cierre. Otros tokens no se revocan. |
| `GET /api/auth/me` | Devuelve el perfil autenticado con preferencias, sin contraseña. |
| `PATCH /api/auth/preferencias` | Actualiza las preferencias del titular. `tema_preferido` admite `ninos`, `jovenes`, `adultos`. `modo_oscuro` es booleano. Las preferencias válidas sobreviven a otra consulta de perfil. |
| `GET /api/menu` | Devuelve ítems activos legibles del rol actual ordenados por `orden ASC`. Si no existen, devuelve una lista vacía. El login y registro aplican el mismo filtro. |

Ante credenciales Bearer ausentes, inválidas o revocadas, las rutas protegidas
rechazan la solicitud como no autenticada. Con token válido,
`CheckRoleMenu` (`role.menu:COD_MENU,read|write`) verifica la operación
solicitada y devuelve 403 con `No tiene permisos para acceder a este recurso.`
si falta el permiso. Registra la denegación y no ejecuta la mutación.
`RegistrarAuditoria` (`auditoria`) se aplica a rutas protegidas con POST,
PUT, PATCH y DELETE. El contrato observable de la fase termina en la API.

## 5. Requisitos EARS

| ID | Requisito | Trazabilidad |
| --- | --- | --- |
| RF-01.1 | Cuando se ejecuten las migraciones en un PostgreSQL vacío, el sistema debe crear el esquema de dominio, restricciones, triggers, índices y tabla de tokens indicados. | OBJ-01, RB-01–04 |
| RF-01.2 | Cuando se guarden o consulten entidades, el sistema debe conservar su identidad, validar sus referencias y aplicar las reglas de integridad y recálculo en PostgreSQL. | OBJ-01, RB-01–04 |
| RF-02.1 | Cuando se ejecuten los seeders demo en una instalación limpia o se repitan, el sistema debe dejar consultable el catálogo de FICCT 2026 sin duplicados. | OBJ-02, RB-04–05 |
| RF-03.1 | Cuando un usuario activo presente credenciales válidas o un visitante complete un registro válido, el sistema debe devolver el token, perfil y menú correspondientes. | OBJ-03, RB-03, RB-05–07 |
| RF-03.2 | Cuando un usuario autenticado consulte perfil o menú, cambie sus preferencias o cierre su sesión, el sistema debe aplicar la operación al titular o token actual y persistir sus efectos. | OBJ-03, RB-03, RB-05–07 |
| RF-04.1 | Cuando se solicite una ruta protegida, el sistema debe exigir autenticación y aplicar el permiso de lectura o escritura declarado antes de ejecutar el recurso. | OBJ-04, RB-05–07 |
| RF-04.2 | Cuando ocurra un evento auditable, el sistema debe registrarlo con el contexto requerido y excluir valores sensibles. | OBJ-04, RB-07 |

## 6. Criterios de aceptación y escenarios

| ID | RF | Dado / Cuando / Entonces |
| --- | --- | --- |
| SC-01.1.1 | RF-01.1 | PostgreSQL desechable vacío / se ejecuta `php artisan migrate:fresh --seed` / termina con código 0 y el catálogo coincide con el SQL canónico en las 22 tablas de dominio, restricciones, cinco triggers con sus funciones y siete índices explícitos. Existe además `personal_access_tokens` según RB-03. |
| SC-01.1.2 | RF-01.1 | Una base de prueba migrada / se revierten y vuelven a aplicar migraciones / se retiran y recrean objetos con sus dependencias sin residuos ni errores. |
| SC-01.2.1 | RF-01.2 | Usuario con CI que empieza en cero y ofertas de cargos repetidos en distintas convocatorias / se persisten y consultan modelos y relaciones / se conserva el CI exacto, las relaciones compuestas se limitan a su oferta y se rechazan duplicados o referencias inválidas. |
| SC-01.2.2 | RF-01.2 | Ofertas y áreas cercanas a sus límites y un postulante cercano a su máximo / se realizan escrituras válidas y excesivas, incluidas concurrentes / quedan los datos válidos y ninguna operación confirmada supera el límite ni duplica una postulación. |
| SC-01.2.3 | RF-01.2 | Postulaciones con y sin áreas / se insertan dos méritos de 60 y 80 y exámenes de 90 y 50, con pesos 60 y 40 en la oferta ponderada / los méritos valen 70 en ambas, el examen vale 74 en la ponderada y 70 en la otra, y los finales son 72.40 y 70.00. Al editar o borrar una nota se recalcula y avanza la versión. Un agregado sin filas vale cero y el desempate previo pierde vigencia. |
| SC-02.1.1 | RF-02.1 | Semillas aplicadas, con fuentes PDF presentes o ausentes / se ejecutan otra vez / coinciden claves, permisos, conteos y datos confirmados de RB-05, y los tres documentos tienen archivo PDF válido y checksum coincidente. |
| SC-03.1.1 | RF-03.1 | Decano demo activo / inicia sesión con la contraseña demo / recibe un token vinculado a su CI y nueve ítems de menú, y el perfil no contiene la contraseña. |
| SC-03.1.2 | RF-03.1 | Una cuenta existente y solicitudes de registro / se intenta un alta válida o un duplicado por correo, CI o registro, incluido un envío concurrente / un alta exitosa solo puede crear un POSTULANTE y cada duplicado recibe 422 con el campo en español, sin otra cuenta ni token. |
| SC-03.1.3 | RF-03.1 | Correo desconocido, contraseña incorrecta o cuenta inactiva / se inicia sesión / los dos primeros casos reciben 401 y el último 403 si las credenciales son correctas. Se registra `LOGIN_FAIL` con IP y no se emite token. Una entrada inválida recibe 422 con mensajes en español. |
| SC-03.2.1 | RF-03.2 | Token de postulante demo / consulta menú y luego se desactiva uno de sus ítems / obtiene inicialmente los seis permitidos y la siguiente respuesta omite el inactivo, siempre ordenada. Un rol sin ítems legibles obtiene una lista vacía. |
| SC-03.2.2 | RF-03.2 | Titular con dos tokens / modifica preferencias, consulta perfil y cierra con uno / persisten las preferencias y solo queda vigente el otro token. Un tema inválido devuelve 422 y conserva los valores previos. |
| SC-04.1.1 | RF-04.1 | Ruta protegida de prueba con permiso de escritura / se llama sin token, con token revocado, con rol de solo lectura y con permiso de escritura / se rechazan las dos primeras como no autenticadas, la tercera devuelve 403 y registra la denegación, y la última ejecuta la operación. |
| SC-04.2.1 | RF-04.2 | Eventos de sesión, intento denegado y mutación protegida / se inspecciona la bitácora / están las acciones, el recurso, la IP y la identidad aplicable. El detalle queda libre de secretos y la denegación carece de efectos de negocio. |

## 7. Integraciones, efectos y requisitos de calidad

- Configurar entorno español y zona `America/La_Paz`. Mantener secretos en
  `.env` local y publicar únicamente `.env.example`, con la configuración
  de PostgreSQL y valores plantilla de Stripe de Fase 1 §1.
- CORS admite `http://localhost:5173`, `http://127.0.0.1:5173` y
  `https://www.tecnoweb.org.bo`, con soporte de credenciales y encabezados
  Authorization, Content-Type y Accept. Verificar preflight desde esos orígenes
  y rechazo de un origen ajeno.
- Preparar almacenamiento y enlace de normativa para los PDFs de semilla.
  El almacenamiento previsto de expedientes debe impedir la descarga directa
  que eluda el control de acceso de INV-CAL-02, incluso al ejecutar
  `php artisan storage:link`.
- El plan técnico documentará concurrencia en límites agregados, recuperación de
  migraciones y transacciones, integridad al emitir tokens y estrategia para
  probar permisos y auditoría. Las pruebas destructivas usan una base aislada.
  La evidencia funcional queda pendiente hasta ejecutar la implementación.

## 8. Registro de inferencias y decisiones

| ID | Hallazgo | Clasificación | Origen | Acción |
| --- | --- | --- | --- | --- |
| INF-01 | Inicio con base vacía y posible ausencia de PDFs | HECHO | Fase 1 §§4, 6 | Permitir PDFs de demostración y probar la repetición de semillas. |
| INF-02 | Los límites agregados pueden fallar por escrituras simultáneas | DERIVADO | RB-04 | Verificar concurrencia sin imponer mecanismo SQL en la especificación. |
| INF-03 | El cierre afecta únicamente el token de la solicitud | HECHO | Fase 1 §5.1 | Verificar revocación y continuidad de otro token. |
| INF-04 | El menú puede quedar vacío o cambiar con los permisos | DERIVADO | RB-05 y Fase 1 §5.1 | Resolver cada consulta con datos vigentes. El middleware aplica permisos independientemente del menú visible. |
| INF-05 | Un enlace de almacenamiento público puede eludir el control de expedientes | DERIVADO | INV-CAL-02 | Mantener acceso efectivo restringido. El diseño del almacenamiento se decide en el plan. |
| INF-06 | El alta inválida o duplicada debe preservar la consistencia de cuenta y token | DERIVADO | RB-03 y RB-06 | Probar reintento y ausencia de efectos parciales. |
| INF-07 | El esquema SQL está disponible | HECHO | SQL canónico §§1–8 y confirmación de revisión | Verificar equivalencia de tablas, restricciones, índices y triggers. |
| INF-08 | Reparto de docencia sin desglose en la fuente | TÉCNICO | Fase 1 §4 y SQL canónico §9 | Usar 5 plazas por cargo en el fixture demo. |
| INF-09 | Estados HTTP confirmados | HECHO | Instrucción de revisión del 2026-11-26 | Aplicar RB-06 y comprobarlo en los escenarios de autenticación. |

## 9. Trazabilidad y pendientes

Los RF de §5 vinculan objetivos con reglas. Los SC de §6 cubren cada RF y
conservan las comprobaciones explícitas de Fase 1 §6. La revisión de Fase 1
debe conservar las referencias de §§1–5 de la fuente como parte del contrato.

**Revisión del 2026-11-26 · APPROVED.** P-01 se cerró con el SQL canónico y
la confirmación directa de las fórmulas. P-02 se cerró con el reparto demo
registrado en RB-05. P-03 se cerró con los estados HTTP confirmados en RB-06.
La aclaración directa del solicitante cubre las decisiones revisadas de
integridad y del contrato de API.

El plan debe especificar cómo serializar las operaciones concurrentes de los
límites agregados en los flujos que los aplican. Las funciones canónicas usan
consultas agregadas sin bloqueo explícito. SC-01.2.2 comprueba las escrituras
por esos flujos. La revisión documental está completa. Las comprobaciones
de migraciones, endpoints y semillas quedan en estado `NOT_RUN`.
