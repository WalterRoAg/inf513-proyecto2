# Plan técnico de la Fase 1 — Datos, modelos y seguridad base

Status: APPROVED
Version: 1
Spec-SHA256: ccd94f0f568011635cf2b1e57b0294583de77b3262c9429a9c5bd885e285b10a
Constitution-SHA256: 08c2fda401a771bb4bf831f93540ca32a6577c9502e55d75ba14d259577801d2

## 1. Arquitectura y decisiones

Entradas revisadas el 2026-11-26. [Especificación v2](spec.md),
[constitución v1](../../constitution.md), [reglas globales](../../../AGENTS.md),
[SQL canónico](../../../database/schema_completo.sql) y
[documento de Fase 1](../../sdd/01_BASE_DE_DATOS_Y_MODELOS.md).
El repositorio aporta el DDL y la especificación. `backend/` aún no existe.

- **PLAN-01.** Laravel 11 o superior compatible con el PHP de destino,
  Composer 2, Sanctum y PostgreSQL 15+. Fijar la versión y dependencias
  transitivas en `composer.lock` al crear el proyecto. Mantener una API JSON
  bajo `/api`, con Bearer Token y proveedor Eloquent `Usuario`.
- **PLAN-02.** Las migraciones reproducen el DDL canónico. Comparar la estructura
  real de PostgreSQL con una base de referencia cargada desde el SQL. Las
  migraciones son el mecanismo de instalación del backend.
- **PLAN-03.** Eloquent mantiene las claves naturales y numéricas sin cambios
  en el esquema. Las operaciones por identidad compuesta usan todas las
  columnas de la clave de manera explícita.
- **PLAN-04.** Las escrituras respetan bloqueos de fila por agregado,
  adquiridos antes de la mutación. PostgreSQL conserva sus triggers
  canónicos y calcula los puntajes. Bloquear la fila existente permite
  proteger también el primer hijo, cuando el agregado aún está vacío.
- **PLAN-05.** Los seeds demo se ejecutan explícitamente en entornos de
  demostración y pruebas. Las claves de dominio estabilizan las corridas.
- **PLAN-06.** Controladores pequeños para sesión, preferencias y menú,
  Form Requests y respuestas JSON uniformes. El menú de sesión usa la misma
  consulta que la ruta de menú.
- **PLAN-07.** Auth, RBAC y auditoría tienen responsabilidades delimitadas.
  La autorización se aplica antes de la mutación y la bitácora almacena
  metadatos permitidos.

## 2. Alcance físico de cambios

| Operación | Ruta prevista y responsabilidad |
| --- | --- |
| CREATE | `backend/` con Composer, Artisan, skeleton Laravel y `.env.example`. |
| MODIFY | `backend/bootstrap/app.php`, `routes/api.php`, `config/auth.php`, `config/cors.php` y configuración de base, locale y discos. Instalar Sanctum con `php artisan install:api`, publicar CORS si el skeleton no lo incluye. |
| DELETE | Migración base del skeleton para `users`, `password_reset_tokens` y `sessions`, antes de aplicar la primera migración. Elegir drivers locales de caché, sesión y cola compatibles con las tablas efectivamente instaladas. |
| CREATE/MODIFY | `backend/database/migrations/`, `database/seeders/`, `app/Models/`. Adaptar la migración generada por Sanctum antes de ejecutarla. |
| CREATE | `backend/app/Http/Controllers/`, `Requests/`, `Middleware/` dentro de `app/Http/`. Consulta de menú reutilizable, lógica de transacción para mutaciones y registro de auditoría compartido por sus consumidores. |
| CREATE | `backend/storage/app/public/normativa/` y `backend/storage/app/private/expedientes/`. Fixtures PDF demo cuando falten los originales. `backend/tests/Feature/` y pruebas de integridad PostgreSQL. |

Configurar `APP_LOCALE=es`, `APP_FALLBACK_LOCALE=es` y
`APP_TIMEZONE=America/La_Paz` y enlazar esos parámetros en la configuración del
skeleton cuando corresponda. Usar `DB_CONNECTION=pgsql`, conexión local del
documento de Fase 1 y esquema `grupo09sa` en TecnoWeb. La plantilla incluye
variables Stripe vacías y `STRIPE_MODE=simulated`. Configurar CORS para API
con los tres orígenes exactos de la spec, soporte de credenciales, métodos API
y encabezados Authorization, Content-Type y Accept. Las rutas usan Bearer
Token aun con soporte CORS de credenciales.

Ejecutar `php artisan storage:link` para normativa. Guardar los expedientes en
el disco privado fuera del enlace, aplicando INV-CAL-02. La fase posterior
servirá esos archivos a través de su endpoint autorizado. Probar el acceso
a una normativa y la inaccesibilidad directa de un PDF privado.

## 3. Persistencia e integraciones

### Migraciones y modelos

| Orden de dominio | Tablas u objetos |
| --- | --- |
| 1 | `rol`, `usuario`, `menu_item`, `rol_menu` |
| 2 | `documento_normativo` |
| 3 | `convocatoria`, `cargo`, `oferta`, `area_examen` |
| 4 | `postulacion`, `expediente`, `asignacion_evaluador`, `evaluacion_requisito`, `merito`, `examen`, `desempate` |
| 5 | `metodo_pago`, `plan_pago`, `pago_transaccion`, `cuota_pago` |
| 6 | `bitacora_auditoria`, `visita_pagina` |
| 7 | Siete índices explícitos de RB-04, cuatro funciones y cinco triggers de las secciones 7–8 del SQL. |

Preservar tipos, longitudes, precisión, defaults, nullabilidad, CHECK,
UNIQUE, orientación de índices y FK compuestas con sus acciones de borrado.
Usar SQL PostgreSQL en migraciones donde el Schema Builder no reproduzca
el DDL de forma directa, incluido PL/pgSQL mediante `DB::unprepared`.
Excluir los INSERT del SQL del DDL de migración. `down()` elimina primero
triggers, funciones e índices, y luego tablas en orden inverso. La migración
separada de `personal_access_tokens` conserva las columnas estándar de
Sanctum con `tokenable_type` string y `tokenable_id` VARCHAR(40), ambos en un
índice compuesto. Probar la creación y revocación con un CI que comienza en cero.

Declarar tabla explícita y `timestamps = false` en modelos de dominio,
casts de fechas, booleanos y `detalle` como array. Configurar las ocho
claves string de RB-02 con `primaryKey`, `incrementing = false` y
`keyType = 'string'`. Usar `id` para BIGSERIAL y `postulacion_id` con
`keyType = 'int'` y sin incremento en Desempate. Definir las relaciones de
Fase 1 §3 con claves explícitas. `Usuario` extiende `Authenticatable`,
usa `HasApiTokens` y oculta `password`. Para `rol_menu`, usar
`belongsToMany` con sus columnas de pivote. Para `oferta` y
`area_examen`, usar Query Builder para localizar, actualizar o borrar por
tupla completa. Las consultas de áreas de una oferta filtran a la vez por
convocatoria y cargo. Evitar métodos de instancia que dependan de una PK
simple para escrituras sobre esas tablas.

### Transacciones y concurrencia

Usar `DB::transaction` sobre una sola conexión de escritura a PostgreSQL
con `READ COMMITTED`. Tras abrir la transacción, adquirir cada bloqueo con
una sentencia `SELECT ... FOR UPDATE` independiente (Query Builder
`lockForUpdate()`). Solo después de obtenerlo volver a leer estado y
límites y emitir la sentencia de escritura que disparará los triggers.
La sentencia posterior ve lo que confirmó la transacción que tenía el
bloqueo. Esperar en el UPDATE final del trigger de puntajes sería tarde:
dos sesiones podrían haber calculado sus agregados sobre datos distintos.
[Aislamiento de PostgreSQL 15](https://www.postgresql.org/docs/15/transaction-iso.html),
[bloqueo pesimista de Laravel](https://laravel.com/docs/11.x/queries#pessimistic-locking).

| Operación | Bloqueo y alcance |
| --- | --- |
| Cupos de oferta | Bloquear la fila de `convocatoria` por `cod_convocatoria`. Aplicar el mismo bloqueo al cambiar `plazas_totales`. Verificar debajo del bloqueo que una reducción admite las plazas ofertadas y que el INSERT/UPDATE de oferta cumple el cupo. |
| Máximo de postulaciones | Bloquear la misma fila de `convocatoria` antes de contar o insertar. Compartir el bloqueo con cambios de `max_postulaciones` y verificar que una reducción mantiene válidos los conteos. Se serializa por convocatoria, incluso para postulantes distintos. El UNIQUE sigue siendo la defensa frente a duplicados. |
| Pesos de áreas | Bloquear `oferta` por ambos componentes antes de mutar áreas. Usar ese mismo bloqueo para verificar vigencia de la oferta y pesos al registrar exámenes. Antes de reconfigurar ponderaciones, comprobar bajo el bloqueo la condición de CU5 sobre exámenes existentes. |
| Puntajes | Para méritos y exámenes, bloquear la misma `oferta` y después la fila de `postulacion` por `id` antes de cada INSERT, UPDATE o DELETE. Confirmar pertenencia, asignación y estado con lecturas vigentes. El trigger compartido recalcula ambos agregados y avanza la versión sobre datos ya serializados. Recargar la postulación antes de formar la respuesta. Adjudicación y cambios de estado que condicionen una evaluación respetan el mismo orden y bloqueos correspondientes. |

Los flujos que toman varios bloqueos siguen el orden convocatoria → oferta →
postulación. Para varias filas del mismo tipo, ordenar sus claves y adquirir
todas antes de mutar. Los flujos ordinarios actualizan campos dentro de su
identidad original. Una corrección que reasigne una clave de oferta, área o
postulación requiere coordinar origen y destino y conservar los efectos de
borrado y alta. En particular el trigger de calificación elige una sola
postulación por evento de UPDATE. Las escrituras directas por mantenimiento e
importaciones deben seguir el mismo protocolo. La fase deja previsto y prueba
ese protocolo en persistencia. Los controladores académicos posteriores lo
consumen cuando se implementen.

Acotar la espera con timeout de bloqueo en la transacción y usar reintentos
limitados de la transacción completa para deadlocks `40P01` o errores
transitorios de serialización `40001`. Registrar timeout o agotamiento con
contexto operativo limpio de secretos. Un rechazo de integridad se procesa
tras rollback. Mantener operaciones externas fuera del tramo reintentable
y pruebas contra dos conexiones independientes con un tiempo límite.

### Seeders y recursos

Usar `DatabaseSeeder` y `ConvocatoriaDemoSeeder` con bloques por dependencia:
roles → 9 menús y pivote → 5 usuarios → planes de pago y normativa → cargos
y convocatorias → ofertas y áreas. Usar `upsert` o `firstOrCreate` según
corresponda, con claves naturales o compuestas, y poblar la matriz exacta de
la spec. Crear contraseñas demo con hash y evitar rotarlas al repetir la
semilla. Poblar `PLAN-CONTADO` y `PLAN-2-CUOTAS`. Cargar al menos 20 cargos.
`CONV-01-2026-DOC` usa cinco plazas en cada uno de INF513, INF312, INF220 y
MAT302 con pesos 60/40. Sala y laboratorio conservan las plazas, áreas,
estados, tipos y costo del fixture en RB-05. Ejecutar cargas de oferta y áreas
respetando los bloqueos cuando se repitan sobre una base montada.

Para los tres códigos normativos de RB-05, preparar cada PDF en una ruta
temporal del mismo disco, verificar formato y SHA-256 y publicarlo en una
ruta estable por contenido antes de confirmar sus metadatos. Reutilizar
el archivo si su contenido coincide. Un fallo conserva la referencia previa
y limpia archivos temporales, y una nueva ejecución reconcilia los metadatos.
Usar los archivos de `docs/normativa/` cuando existan o fixtures PDF válidos.

## 4. Contratos frontend/backend

Aplicar Form Requests a todo POST y PATCH, incluido logout sin campos.
Campos de registro según RB-03 y límites de columna. CI string de dígitos
hasta 20, correo válido hasta 160, nombres y apellidos requeridos con sus
longitudes SQL, registro y teléfono texto con nullabilidad canónica y
contraseña hash. En actualización de preferencias validar el enum y el
booleano JSON y persistir únicamente campos presentes. Normalizar errores
Laravel bajo `/api` al formato aprobado en RB-06.

| Método y ruta | Permiso, entrada y resultado |
| --- | --- |
| POST `/api/auth/login` | Público. Correo y contraseña. Éxito con `data: {token, usuario, menu}`. Devuelve 422 para formato inválido, 401 «Credenciales incorrectas.» si falla la comprobación y 403 «La cuenta está inactiva.» tras credenciales válidas. |
| POST `/api/auth/register` | Público. CI, registro, nombres, apellidos, correo, contraseña y teléfono. Asignar POSTULANTE en servidor. Devuelve token, usuario y menú. Duplicados de correo, CI o registro devuelven 422 con el campo en `errors`. |
| POST `/api/auth/logout` | `auth:sanctum`. Revoca el token actual y devuelve confirmación. |
| GET `/api/auth/me` | `auth:sanctum`. Devuelve perfil y preferencias del titular con serialización pública. |
| PATCH `/api/auth/preferencias` | `auth:sanctum`. `tema_preferido` de `ninos\|jovenes\|adultos` y `modo_oscuro` booleano. Devuelve preferencias guardadas o 422. |
| GET `/api/menu` | `auth:sanctum`. Devuelve ítems activos, legibles para el rol vigente, ordenados por `orden ASC` y con `cod_menu` como desempate estable. Lista vacía cuando corresponda. |

Las rutas protegidas sin token válido devuelven 401 con mensaje en español.
`CheckRoleMenu` toma código y `read` o `write` de la ruta y verifica
el permiso correspondiente en `rol_menu`. La denegación entrega 403,
registra `ACCESO_DENEGADO` y detiene la solicitud. El futuro consumidor es la
SPA. La visibilidad de un menú y la autorización de una ruta se prueban por
separado. [Emisión y revocación de tokens Sanctum](https://laravel.com/docs/11.x/sanctum).

## 5. Flujos y estados

- Login valida, comprueba credenciales y luego estado. Cuando falla, escribe
  `LOGIN_FAIL` con IP y correo aplicable. En éxito, emite el token y
  persiste `LOGIN_OK` en la misma transacción. Devuelve el token en claro
  solo en la respuesta de emisión.
- Registro persiste usuario y token en una transacción. Ante
  `23505`, distinguir la restricción de CI, correo o registro después del
  rollback y convertirla en error por campo. Otros fallos siguen el manejo
  general de errores. El menú devuelto se obtiene con el rol asignado.
- Logout revoca solo el token actual en una transacción con `LOGOUT`.
  Una consulta posterior con ese token recibe 401 y otros tokens continúan
  según su vigencia. Preferencias se aplican al usuario autenticado.
- Las rutas protegidas se autentican antes del RBAC y de la mutación. El
  middleware `auditoria` cubre POST, PUT, PATCH y DELETE protegidos, con
  acción, ruta, IP y CI. Usar un registro explícito para LOGOUT y evitar una
  segunda fila por el mismo evento. Registrar auditoría de mutación exitosa
  en coordinación con su transacción y conservar denegaciones fuera de una
  transacción de negocio revertida. Usar una lista permitida para `detalle`
  y confiar encabezados de proxy solo si el proxy está configurado.

## 6. Diseño visual e interacción

No aplica. La Fase 1 entrega API JSON y persistencia. La interfaz, su
accesibilidad y el consumidor React corresponden a la Fase 4.

## 7. Cortes verticales

| Corte | Entrega verificable |
| --- | --- |
| 1. Arranque e identidad | API inicia en local, migraciones RBAC y tokens, seeds de rol/menú/usuario, sesión Bearer y bitácora de login. Incluye la migración de auditoría antes de probar el flujo respetando el orden canónico de dominio. |
| 2. Catálogo y reglas PostgreSQL | Instalación completa, normativa, planes, cargos, ofertas, áreas y convocatorias demo. Operaciones de prueba verifican relaciones, agregados, notas, versión y rollback. |
| 3. Acceso y continuidad de sesión | Registro, perfil, preferencias, logout, menú vigente, RBAC, auditoría de mutaciones, CORS y acceso a almacenamiento verificados por HTTP. |

## 8. Verificación

Desde `backend/`, una vez creado, ejecutar `composer validate`,
`php artisan migrate:fresh --seed`, `php artisan db:seed`, y
`php artisan test` con PostgreSQL desechable. Para rollback, ejecutar
`php artisan migrate:rollback` y `php artisan migrate --seed` en la base de
prueba. Inspeccionar `pg_catalog` para cotejar columnas, restricciones,
`pg_get_indexdef`, `pg_get_triggerdef` y funciones contra una instancia del
SQL. Contar aparte objetos internos del framework y el índice de Sanctum.

Ejecutar SC-01.2.2 con dos conexiones y barreras por operación. Hacer A
bloquear y consumir el último cupo, peso o lugar de postulación, iniciar B,
confirmar A y comprobar que B observa el resultado actualizado y se rechaza.
Repetir revirtiendo A para comprobar recuperación. Para SC-01.2.3, competir
entre una escritura de mérito y una de examen de la misma postulación y
comprobar que los puntajes finales incluyen ambas y la versión avanza dos
veces. Cubrir ponderación, promedio, edición, borrado y agregado vacío.
Pruebas HTTP con los usuarios demo y tokens reales, duplicados concurrentes,
un menú de nueve entradas para Decano y uno de seis para Postulante. Probar
rotación de estado de sesión, CORS, 401/403/422 y exclusiones de auditoría.
Las verificaciones de aplicación están en `NOT_RUN` hasta implementar.

Desde la raíz, vincular el plan revisado con las entradas aprobadas:

```powershell
python .sdd/tools/sdd_validate.py bind docs/specs/01-base-de-datos-y-modelos --artifact plan
```

Cuando exista `tasks.md`, vincular tareas y ejecutar el chequeo del módulo:

```powershell
python .sdd/tools/sdd_validate.py bind docs/specs/01-base-de-datos-y-modelos --artifact tasks
python .sdd/tools/sdd_validate.py check docs/specs/01-base-de-datos-y-modelos
```

## 9. Trazabilidad y riesgos

| Diseño | Reglas y requisitos | Escenarios |
| --- | --- | --- |
| PLAN-01, PLAN-02, PLAN-03 | RB-01, RB-02, RB-03, RB-04, RF-01.1, RF-01.2 | SC-01.1.1, SC-01.1.2, SC-01.2.1 |
| PLAN-04 | RB-04, RF-01.2 | SC-01.2.2, SC-01.2.3 |
| PLAN-05 | RB-05, RF-02.1 | SC-02.1.1 |
| PLAN-06 | RB-03, RB-05, RB-06, RF-03.1, RF-03.2 | SC-03.1.1, SC-03.1.2, SC-03.1.3, SC-03.2.1, SC-03.2.2 |
| PLAN-07 | RB-05, RB-06, RB-07, RF-04.1, RF-04.2 | SC-04.1.1, SC-04.2.1 |

El bloqueo por convocatoria aumenta la espera en convocatorias activas.
Medir la latencia de transacción y los conflictos de bloqueo en pruebas y
mantener la sección crítica sin E/S externa. Para migraciones de una base
con datos, respaldar y comprobar restauración en un entorno aislado.
Los conflictos de DDL se evalúan antes de desplegar y los rollback de tablas
con datos requieren restauración o una migración correctiva. Revisar las
pruebas críticas de permisos, auditoría y concurrencia antes del cierre
de la fase. La aprobación es documental y toma como contrato los requisitos
confirmados de la spec.
