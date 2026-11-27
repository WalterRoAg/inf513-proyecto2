# SDD Fase 1: Base de Datos, Modelos Eloquent, Seeders y Seguridad Base

**Prerrequisito:** Leer `AGENTS.md` antes de iniciar.  
**Objetivo de la Fase 1:** Dejar completamente operativo el proyecto `backend/` (Laravel 11+ conectado a PostgreSQL 15+), con las 22 tablas migradas, triggers activos, modelos Eloquent con llaves primarias naturales, datos semilla realistas (FICCT 2026), autenticación vía Sanctum, matriz RBAC de menú dinámico y middleware de auditoría.

---

## 1. Inicialización del Proyecto Laravel (`/backend`)

1. Crear el proyecto Laravel en `/backend` (PHP 8.2+ / 8.3, Composer 2).
2. Instalar Laravel Sanctum y habilitar el scaffolding de API (`php artisan install:api`).
3. Configurar `.env` y `.env.example` para PostgreSQL:
   ```env
   APP_NAME="Sistema Auxiliares FICCT"
   APP_LOCALE=es
   APP_FALLBACK_LOCALE=es
   APP_TIMEZONE=America/La_Paz

   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=db_grupo09sa
   DB_USERNAME=postgres
   DB_PASSWORD=

   STRIPE_KEY=
   STRIPE_SECRET=
   STRIPE_MODE=simulated
   ```
4. Configurar `config/cors.php` para permitir peticiones desde el frontend React (`http://localhost:5173`, `http://127.0.0.1:5173` y `https://www.tecnoweb.org.bo`) con `supports_credentials => true` y headers `Authorization`, `Content-Type`, `Accept`.
5. Ejecutar `php artisan storage:link` y asegurar los directorios:
   * `storage/app/public/normativa`
   * `storage/app/public/expedientes`

---

## 2. Migraciones de Base de Datos (PostgreSQL 15+)

### 2.1 Ajuste Crítico de Sanctum (`personal_access_tokens`)
Dado que la llave primaria de `usuario` es `ci` (`VARCHAR(20)`), **modificar obligatoriamente** la migración de `personal_access_tokens` generada por Sanctum para cambiar `$table->morphs('tokenable');` por:

```php
$table->string('tokenable_type');
$table->string('tokenable_id', 40);
$table->index(['tokenable_type', 'tokenable_id']);
```

Sin este cambio, PostgreSQL lanzará un error de tipo al generar tokens con `ci` como string.

### 2.2 Orden Obligatorio de Migraciones de Dominio (22 tablas)

Eliminar las migraciones por defecto de `users`, `password_reset_tokens` y `sessions` (no se usan; nuestra tabla es `usuario`) y crear las migraciones respetando estrictamente los nombres de tabla, columnas, llaves primarias, restricciones `CHECK` y claves foráneas de `database/schema_completo.sql`:

1. `0001_01_01_000010_create_rbac_tables.php`:
   * `rol` (`cod_rol` PK `VARCHAR(20)`)
   * `usuario` (`ci` PK `VARCHAR(20)`, `CHECK (ci ~ '^[0-9]+$')`, `registro` UNIQUE nullable, `nombres`, `apellidos`, `correo` UNIQUE, `password`, `telefono`, `cod_rol` FK -> `rol`, `activo` default true, `tema_preferido` default `'adultos'` CHECK `('ninos','jovenes','adultos')`, `modo_oscuro` default false, `creado_en` TIMESTAMPTZ default NOW())
   * `menu_item` (`cod_menu` PK `VARCHAR(40)`, `titulo`, `ruta_frontend`, `icono`, `orden`, `activo`)
   * `rol_menu` (PK compuesta `cod_rol`, `cod_menu`, `puede_leer`, `puede_escribir`)
2. `0001_01_01_000020_create_documento_normativo_table.php`:
   * `documento_normativo` (`cod_documento` PK `VARCHAR(30)`, `titulo`, `descripcion`, `nombre_archivo`, `ruta_archivo`, `version` default 1, `sha256` CHAR(64), `actualizado_por_ci` FK -> `usuario(ci)`, `actualizado_en` TIMESTAMPTZ, `activo`)
3. `0001_01_01_000030_create_convocatorias_tables.php`:
   * `convocatoria` (`cod_convocatoria` PK `VARCHAR(30)`, `titulo`, `gestion`, `tipo_auxiliatura`, `fecha_inicio`, `fecha_fin`, `fecha_examen`, `fecha_resultados`, `estado`, `plazas_totales`, `max_postulaciones`, `costo_inscripcion`, `creado_en`)
   * `cargo` (`sigla` PK `VARCHAR(25)`, `nombre`, `carrera_area`, `tipo_cargo`, `activo`)
   * `oferta` (PK compuesta `cod_convocatoria`, `sigla_cargo`, `plazas`)
   * `area_examen` (PK compuesta `cod_convocatoria`, `sigla_cargo`, `area`, `peso`)
4. `0001_01_01_000040_create_postulacion_evaluacion_tables.php`:
   * `postulacion` (`id` BIGSERIAL PK, `cod_convocatoria`, `sigla_cargo`, `postulante_ci` FK -> `usuario(ci)`, `modalidad`, `estado` default `'PENDIENTE_PAGO'`, `observacion`, `puntaje_meritos`, `puntaje_examen`, `puntaje_final`, `plaza_asignada`, `evaluacion_version`, `creado_en`, UNIQUE `(cod_convocatoria, postulante_ci, sigla_cargo)`, FK compuesta `(cod_convocatoria, sigla_cargo)` -> `oferta`)
   * `expediente` (`id` BIGSERIAL PK, `postulacion_id` FK, `descripcion`, `nombre_archivo`, `ruta_archivo`, `tipo_mime`, `sha256`, `creado_en`)
   * `asignacion_evaluador` (`id` BIGSERIAL PK, `postulacion_id` FK, `evaluador_ci` FK -> `usuario(ci)`, `tipo`, UNIQUE `(postulacion_id, evaluador_ci, tipo)`)
   * `evaluacion_requisito` (`id` BIGSERIAL PK, `postulacion_id` FK, `requisito`, `cumple`, `observacion`, `evaluador_ci` FK, `fecha`)
   * `merito` (`id` BIGSERIAL PK, `postulacion_id` FK, `criterio`, `puntaje`, `observacion`, `evaluador_ci` FK, `fecha`)
   * `examen` (`id` BIGSERIAL PK, `postulacion_id` FK, `area`, `puntaje`, `observacion`, `evaluador_ci` FK, `fecha`)
   * `desempate` (`postulacion_id` PK FK -> `postulacion(id)`, `evaluacion_version`, `puntaje`, `prioridad`, `justificacion`, `resuelto_por_ci` FK -> `usuario(ci)`, `fecha`)
5. `0001_01_01_000050_create_pagos_tables.php`:
   * `metodo_pago` (`id` BIGSERIAL PK, `usuario_ci` FK, `tipo`, `marca`, `ultimos_digitos`, `stripe_payment_method_id`, `predeterminado`, `creado_en`)
   * `plan_pago` (`cod_plan` PK `VARCHAR(30)`, `nombre`, `numero_cuotas`, `descripcion`, `activo`)
   * `pago_transaccion` (`id` BIGSERIAL PK, `usuario_ci` FK, `postulacion_id` FK nullable, `cod_plan` FK, `metodo_pago_id` FK nullable, `monto_total`, `moneda`, `estado`, `stripe_payment_intent_id`, `fecha_pago`)
   * `cuota_pago` (`id` BIGSERIAL PK, `transaccion_id` FK, `numero_cuota`, `monto`, `fecha_vencimiento`, `estado`, `pagado_en`)
6. `0001_01_01_000060_create_auditoria_visitas_tables.php`:
   * `bitacora_auditoria` (`id` BIGSERIAL PK, `fecha`, `usuario_ci` FK nullable, `correo_intento`, `ip_origen`, `accion`, `recurso`, `entidad`, `entidad_id`, `detalle` JSONB)
   * `visita_pagina` (`ruta` PK `VARCHAR(150)`, `titulo`, `contador` BIGINT default 0, `ultima_visita` TIMESTAMPTZ)
7. `0001_01_01_000070_create_postgres_triggers_and_indexes.php`:
   * Ejecutar mediante `DB::unprepared(...)` los 5 triggers y 7 índices definidos en `database/schema_completo.sql`:
     * `trg_validar_cupo_oferta`
     * `trg_validar_peso_areas`
     * `trg_validar_max_postulaciones`
     * `trg_recalcular_merito`
     * `trg_recalcular_examen`

---

## 3. Especificación de Modelos Eloquent (`app/Models/`)

**Regla general de timestamps:** Ninguna tabla usa `created_at`/`updated_at` de Laravel. En todos los modelos declarar `public $timestamps = false;` y usar `casts` para fechas (`datetime` o `date`).

| Modelo | `$table` | `$primaryKey` | `$incrementing` | `$keyType` | Relaciones Clave |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `Rol` | `rol` | `cod_rol` | `false` | `string` | `usuarios()`, `menus()` (`belongsToMany` via `rol_menu` con `withPivot('puede_leer', 'puede_escribir')`) |
| `Usuario` | `usuario` | `ci` | `false` | `string` | Extiende `Authenticatable`, usa `HasApiTokens`. `$hidden = ['password']`. `rol()`, `postulaciones()`, `metodosPago()`, `pagos()` |
| `MenuItem` | `menu_item` | `cod_menu` | `false` | `string` | `roles()` (`belongsToMany` via `rol_menu`) |
| `DocumentoNormativo` | `documento_normativo` | `cod_documento` | `false` | `string` | `actualizadoPor()` (`belongsTo` `Usuario`, `actualizado_por_ci`, `ci`) |
| `Convocatoria` | `convocatoria` | `cod_convocatoria` | `false` | `string` | `ofertas()`, `postulaciones()` |
| `Cargo` | `cargo` | `sigla` | `false` | `string` | `ofertas()` |
| `Oferta` | `oferta` | `null` | `false` | `string` | `convocatoria()`, `cargo()`, `areasExamen()` |
| `AreaExamen` | `area_examen` | `null` | `false` | `string` | `convocatoria()`, `cargo()` |
| `Postulacion` | `postulacion` | `id` | `true` | `int` | `convocatoria()`, `cargo()`, `postulante()`, `expedientes()`, `requisitos()`, `meritos()`, `examenes()`, `evaluadores()`, `desempate()`, `pagos()` |
| `Expediente` | `expediente` | `id` | `true` | `int` | `postulacion()` |
| `AsignacionEvaluador` | `asignacion_evaluador` | `id` | `true` | `int` | `postulacion()`, `evaluador()` |
| `EvaluacionRequisito` | `evaluacion_requisito` | `id` | `true` | `int` | `postulacion()`, `evaluador()` |
| `Merito` | `merito` | `id` | `true` | `int` | `postulacion()`, `evaluador()` |
| `Examen` | `examen` | `id` | `true` | `int` | `postulacion()`, `evaluador()` |
| `Desempate` | `desempate` | `postulacion_id` | `false` | `int` | `postulacion()`, `resueltoPor()` |
| `MetodoPago` | `metodo_pago` | `id` | `true` | `int` | `usuario()` |
| `PlanPago` | `plan_pago` | `cod_plan` | `false` | `string` | `transacciones()` |
| `PagoTransaccion` | `pago_transaccion` | `id` | `true` | `int` | `usuario()`, `postulacion()`, `plan()`, `metodoPago()`, `cuotas()` |
| `CuotaPago` | `cuota_pago` | `id` | `true` | `int` | `transaccion()` |
| `BitacoraAuditoria` | `bitacora_auditoria` | `id` | `true` | `int` | `usuario()`. Cast `'detalle' => 'array'` |
| `VisitaPagina` | `visita_pagina` | `ruta` | `false` | `string` | Sin relaciones obligatorias |

**Configuración en `config/auth.php`:**
Asegurar que el provider `users` apunte a `App\Models\Usuario::class`.

---

## 4. Seeders Obligatorios (`database/seeders/`)

### 4.1 `DatabaseSeeder.php`
Debe ser idempotente (`updateOrInsert` / `firstOrCreate`) y poblar:

1. **Roles (5):** `ADMIN`, `DECANO`, `VICEDECANO`, `EVALUADOR`, `POSTULANTE`.
2. **Menú Dinámico (`menu_item`, 9 ítems):**
   * `MENU_DASHBOARD` (`/dashboard`), `MENU_CONVOCATORIAS` (`/convocatorias`), `MENU_DOCUMENTOS` (`/documentos`), `MENU_POSTULACIONES` (`/postulaciones`), `MENU_EVALUACION` (`/evaluacion`), `MENU_RANKING` (`/ranking`), `MENU_PAGOS` (`/pagos`), `MENU_USUARIOS` (`/usuarios`), `MENU_AUDITORIA` (`/auditoria`).
3. **Matriz `rol_menu` (Control de Acceso):**
   * `ADMIN`: Todos los 9 menús (`puede_leer = true`, `puede_escribir = true`).
   * `DECANO` y `VICEDECANO`: Todos los 9 menús (`puede_leer = true`, `puede_escribir = true`).
   * `EVALUADOR`: `MENU_DASHBOARD` (L), `MENU_CONVOCATORIAS` (L), `MENU_DOCUMENTOS` (L), `MENU_EVALUACION` (L/E), `MENU_RANKING` (L).
   * `POSTULANTE`: `MENU_DASHBOARD` (L), `MENU_CONVOCATORIAS` (L), `MENU_DOCUMENTOS` (L), `MENU_POSTULACIONES` (L/E), `MENU_PAGOS` (L/E), `MENU_RANKING` (L).
4. **Usuarios Demo (contraseña común: `Password123!`):**
   * `ci: "1000001"`, `cod_rol: "ADMIN"`, `correo: "admin@ficct.uagrm.edu.bo"`, `nombres: "Administrador"`, `apellidos: "Sistema FICCT"`
   * `ci: "2000001"`, `cod_rol: "DECANO"`, `correo: "decano@ficct.uagrm.edu.bo"`, `nombres: "Carlos"`, `apellidos: "Mendoza Decano"`
   * `ci: "2000002"`, `cod_rol: "VICEDECANO"`, `correo: "vicedecano@ficct.uagrm.edu.bo"`, `nombres: "Elena"`, `apellidos: "Vargas Vicedecana"`
   * `ci: "3000001"`, `cod_rol: "EVALUADOR"`, `correo: "evaluador@ficct.uagrm.edu.bo"`, `nombres: "Marcos"`, `apellidos: "Rojas Evaluador"`
   * `ci: "4000001"`, `registro: "223045888"`, `cod_rol: "POSTULANTE"`, `correo: "postulante@ficct.uagrm.edu.bo"`, `nombres: "Ana"`, `apellidos: "Flores Postulante"`
5. **Planes de Pago (`plan_pago`):**
   * `PLAN-CONTADO` (1 cuota, "Pago Único de Inscripción")
   * `PLAN-2-CUOTAS` (2 cuotas, "Plan en 2 Cuotas")
6. **Los 3 Documentos Normativos (`documento_normativo`):**
   Copiar (o generar placeholder PDF válido si no están presentes en `docs/normativa/`) los 3 archivos en `storage/app/public/normativa/`:
   * `RES-021-2023`: "Resolución Vicerrectoral N° 021/2023 - Reglamento de Auxiliares de Docencia y Laboratorio"
   * `CONV-01-2026`: "Primera Convocatoria Auxiliares FICCT N° 01/2026"
   * `CONV-02-2026`: "Segunda Convocatoria Auxiliares FICCT N° 02/2026"
7. **Catálogo Real de Cargos/Materias FICCT (`cargo`):**
   Incluir al menos 20 cargos reales de los PDFs (ej. `INF110`, `INF120`, `INF210`, `INF220`, `INF310`, `INF312`, `INF322`, `INF323`, `INF413`, `INF433`, `INF513`, `MAT101`, `MAT102`, `MAT103`, `MAT202`, `MAT302`, `FIS100`, `LAB-COMP`, `LAB-REDES`, `LAB-SOFT`, `LAB-ELEC`, `LAB-SERV`).
8. **Convocatorias Demo (`ConvocatoriaDemoSeeder.php`):**
   * `CONV-01-2026-DOC` (`DOCENCIA_ASIGNATURA`, `ABIERTA`, 20 plazas, costo 50.00 BOB, ofertas para `INF513`, `INF312`, `INF220`, `MAT302`, áreas: `escrito` 60%, `practico` 40%).
   * `CONV-01-2026-SALA` (`DOCENCIA_SALA_COMPUTO`, `ABIERTA`, 32 plazas, costo 50.00 BOB, oferta `LAB-COMP` 20 plazas con áreas `soporte_tecnico` 50%, `redes` 25%, `software` 25%; `LAB-REDES` 3 plazas; `LAB-SOFT` 6 plazas; `LAB-ELEC` 3 plazas).
   * `CONV-01-2026-LAB` (`LABORATORIO_SERVICIO`, `ABIERTA`, 2 plazas, costo 50.00 BOB, oferta `LAB-SERV` 2 plazas con áreas `practico` 60%, `teorico` 40%).

---

## 5. Autenticación, Menú Dinámico y Middlewares

### 5.1 Endpoints de Seguridad (`AuthController` y `MenuController`)

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/auth/login` | Público | Valida `correo` y `password`. Verifica `activo = true`. Genera token Sanctum. Registra `LOGIN_OK` o `LOGIN_FAIL` en `bitacora_auditoria` con IP. Retorna `{ ok, mensaje, data: { token, usuario, menu } }`. |
| `POST` | `/api/auth/register` | Público | Auto-registro exclusivamente para `POSTULANTE` (`ci`, `registro`, `nombres`, `apellidos`, `correo`, `password`, `telefono`). Retorna token + usuario + menú. |
| `POST` | `/api/auth/logout` | Auth | Revoca token actual y registra `LOGOUT` en bitácora. |
| `GET` | `/api/auth/me` | Auth | Retorna perfil del usuario autenticado y sus preferencias de tema. |
| `PATCH` | `/api/auth/preferencias` | Auth | Actualiza `tema_preferido` (`ninos`, `jovenes`, `adultos`) y `modo_oscuro` (`boolean`). |
| `GET` | `/api/menu` | Auth | Consulta `menu_item` unido con `rol_menu` filtrado por `auth()->user()->cod_rol` y `activo = true`, ordenado por `orden ASC`. |

### 5.2 Middleware `CheckRoleMenu` (`role.menu`)
* Firma de uso en rutas: `->middleware('role.menu:MENU_CONVOCATORIAS,write')` o `->middleware('role.menu:MENU_EVALUACION,read')`.
* Comprueba en `rol_menu` si el `cod_rol` del usuario autenticado tiene `puede_leer` (para `read`) o `puede_escribir` (para `write`) sobre el `cod_menu` solicitado.
* Si no tiene permiso, registra intento denegado en `bitacora_auditoria` (`ACCESO_DENEGADO`) y responde HTTP `403` con `{ "ok": false, "mensaje": "No tiene permisos para acceder a este recurso." }`.

### 5.3 Middleware `RegistrarAuditoria` (`auditoria`)
* Aplicado al grupo de rutas protegidas para operaciones de mutación (`POST`, `PUT`, `PATCH`, `DELETE`).
* Guarda en `bitacora_auditoria`: `usuario_ci`, `ip_origen`, `accion`, `recurso` (ruta HTTP), y `detalle` en JSON (excluyendo siempre campos sensibles como `password` o números de tarjeta).

---

## 6. Criterios de Verificación de la Fase 1

Antes de pasar a la Fase 2, el asistente debe ejecutar y confirmar:
1. `php artisan migrate:fresh --seed` finaliza sin errores en PostgreSQL.
2. Verificar que existen exactamente 22 tablas de dominio + `personal_access_tokens`.
3. Probar `POST /api/auth/login` con `decano@ficct.uagrm.edu.bo` / `Password123!` y confirmar que devuelve token + 9 ítems de menú.
4. Probar `POST /api/auth/login` con contraseña incorrecta y confirmar que se inserta un registro `LOGIN_FAIL` en `bitacora_auditoria`.
5. Probar `GET /api/menu` con el token de `postulante@ficct.uagrm.edu.bo` y confirmar que solo devuelve los 6 ítems permitidos para `POSTULANTE`.