<!-- sdd:instructions:start -->
## SDD

El proyecto implementará el Sistema Web Integral de Selección de Auxiliares de
la FICCT–UAGRM. La copia de trabajo contiene las especificaciones por fase y las
herramientas SDD. Aún faltan README y código de la aplicación.

### Autoridad y autonomía

Las reglas globales de este archivo fijan los requisitos del proyecto. Al ejecutar
SDD, leer el [núcleo](.sdd/core.md) y solo el workflow activo en
`.sdd/workflows/`. La [constitución](docs/constitution.md) fija los invariantes. La
especificación define el comportamiento, el plan define el diseño y las tareas
organizan su implementación y verificación.

| Clasificación | Acción |
| --- | --- |
| HECHO | Aplicar lo comprobado o acordado y citar su fuente. |
| DERIVADO | Documentar la consecuencia necesaria y el requisito de origen. |
| TÉCNICO | Resolver decisiones reversibles dentro del alcance y registrar las que afecten integración, pruebas o mantenimiento. |
| PROPUESTA | Pedir aceptación explícita antes de incorporar requisitos o políticas de negocio. |
| BLOQUEO | Consultar la decisión material pendiente y avanzar con el trabajo independiente. |

### Mapa del proyecto

| Fase | Ubicación prevista y fuente de verdad |
| --- | --- |
| 1 | `backend/database/`, `backend/app/Models/` y capa de persistencia `database/`. [Esquema, modelos, seeders y seguridad base](docs/sdd/01_BASE_DE_DATOS_Y_MODELOS.md). |
| 2 | `backend/routes/` y `backend/app/`. [Contratos REST, casos CU1–CU6, documentos y búsqueda](docs/sdd/02_API_REST_Y_REGLAS_NEGOCIO.md). |
| 3 | `backend/app/`. [Stripe, auditoría, estadísticas y tráfico](docs/sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md). |
| 4 | `frontend/`. [SPA, temas, accesibilidad, integración y despliegue](docs/sdd/04_FRONTEND_REACT_TEMAS_UI.md). |

Leer el documento de la fase activa y las secciones previas de las que dependa
el cambio. Ejecutar las verificaciones de cada fase antes de pasar a la siguiente.

### Comandos y evidencia

| Actividad | Estado o comando |
| --- | --- |
| Desarrollo local | No configurado. |
| Prueba individual | No configurado. |
| Suite | No configurado. Las fases 2 y 3 prevén `php artisan test` desde `backend/`. |
| Lint | No configurado. |
| Verificación de tipos | No configurado. |
| Build | No configurado. La fase 4 prevé `npm run build` desde `frontend/`. |
| Migraciones y seeders | No configurado. La fase 1 prevé `php artisan migrate:fresh --seed` desde `backend/` con una base PostgreSQL desechable. |

Aún no existe un `tasks.md`. Usar la ruta que defina el workflow de tareas para
cada módulo. Desde la raíz, actualizar el progreso tras cada transición con
`python .sdd/tools/sdd_validate.py progress RUTA/tasks.md` y verificar el módulo
antes de ejecutarlo o cerrarlo con `python .sdd/tools/sdd_validate.py check RUTA`.
En esta copia de Windows se usa `python`. Registrar como pendientes las
verificaciones de aplicación hasta que existan sus componentes y scripts.

### Alcance y publicación

Limitar cada cambio a la fase y los artefactos acordados. Versionar solo
`.env.example` como plantilla de entorno y mantener las claves reales fuera de
GitHub. La fase 4 documenta la entrega en GitHub y el despliegue en TecnoWeb según
la sección 6 de este archivo.
<!-- sdd:instructions:end -->

AGENTS.md — Reglas Globales de Desarrollo (INF513 - Proyecto 2)
Este documento define las reglas obligatorias e inquebrantables para el desarrollo del Sistema Web Integral de Selección de Auxiliares (FICCT - UAGRM). Todo asistente IA o desarrollador que trabaje en este repositorio debe leer y cumplir estrictamente estas directrices antes de escribir o modificar código.
---
1. Contexto y Arquitectura Obligatoria (3 Capas)
El sistema evoluciona un sistema previo por correo electrónico a una plataforma web completa bajo arquitectura de 3 capas:
Capa 1 — Presentación (`/frontend`): React (SPA con Vite) + Tailwind CSS + Axios.
Capa 2 — Lógica de Negocio (`/backend`): Laravel 11+ (API RESTful pura + Laravel Sanctum para autenticación por Bearer Token).
Capa 3 — Persistencia (`/database`): PostgreSQL 15+ (desplegado en `db.tecnoweb.org.bo`, esquema asignado al grupo `grupo09sa`).
Prohibiciones arquitectónicas:
NO mezclar vistas Blade con la SPA de React (excepto una ruta de bienvenida/redirección si es necesaria para el despliegue en subcarpeta). Toda la comunicación cliente-servidor es vía JSON sobre API RESTful (`/api/...`).
NO agregar dependencias innecesarias del sistema operativo (nada de ClamAV, servicios de Windows SCM, ni scripts Python/PowerShell obligatorios para operar la app).
NO usar CDN externos para estilos o scripts críticos; todo debe compilarse con Vite (`npm run build`).
---
2. Regla Crítica de Base de Datos y Llaves Primarias (PK)
En Laravel, por defecto Eloquent asume `id` autoincremental. En este proyecto está PROHIBIDO reemplazar las llaves primarias naturales por `id` en las tablas de identidad y catálogo.
Tabla de Llaves Primarias Obligatorias
Tabla	Llave Primaria (PK)	Tipo en Eloquent
`rol`	`cod_rol`	`string`, `incrementing = false`
`usuario`	`ci`	`string`, `incrementing = false`
`menu_item`	`cod_menu`	`string`, `incrementing = false`
`documento_normativo`	`cod_documento`	`string`, `incrementing = false`
`convocatoria`	`cod_convocatoria`	`string`, `incrementing = false`
`cargo`	`sigla`	`string`, `incrementing = false`
`plan_pago`	`cod_plan`	`string`, `incrementing = false`
`visita_pagina`	`ruta`	`string`, `incrementing = false`
`rol_menu`, `oferta`, `area_examen`	Compuestas	Manejo con claves foráneas explícitas
`postulacion`, `expediente`, `asignacion_evaluador`, `evaluacion_requisito`, `merito`, `examen`, `metodo_pago`, `pago_transaccion`, `cuota_pago`, `bitacora_auditoria`	`id`	`bigserial` (estándar)
`desempate`	`postulacion_id`	`integer`, `incrementing = false`
Regla en Modelos Eloquent:
Todo modelo con PK natural debe declarar explícitamente:
```php
protected $primaryKey = 'ci'; // o sigla, cod_rol, cod_convocatoria, etc.
public $incrementing = false;
protected $keyType = 'string';
```
Y en `Usuario.php`, asegurar compatibilidad total con Laravel Sanctum (`HasApiTokens`) usando `ci` como identificador del token (`tokenable_id` en `personal_access_tokens` debe ser `string` / `varchar(40)` en la migración de Sanctum para soportar `ci`).
---
3. Reglas de Idioma y Validación
Idioma de la interfaz y mensajes: 100% Español (etiquetas, botones, alertas, mensajes de error HTTP, validaciones de formularios y estados).
Validación dual obligatoria:
Servidor (Laravel): Todo endpoint `POST`, `PUT`, `PATCH` debe usar clases `FormRequest` con el método `messages()` redactado en español claro y orientado al usuario.
Cliente (React): Validación previa al envío en todos los formularios + renderizado de errores `422 Unprocessable Entity` devueltos por Laravel.
Formato uniforme de respuestas API:
Éxito: `{ "ok": true, "mensaje": "...", "data": ... }`
Error de validación (422): `{ "ok": false, "mensaje": "Errores de validación", "errors": { "campo": ["Mensaje en español"] } }`
Error de negocio/autorización (400/403/404): `{ "ok": false, "mensaje": "Descripción clara del error" }`
---
4. Requisitos Obligatorios del Docente (Checklist de Cumplimiento)
El sistema no se considera completo si falta cualquiera de estos puntos:
RBAC y Menú Dinámico: Al menos 2 roles de negocio además de `ADMIN` (tenemos: `ADMIN`, `DECANO`, `VICEDECANO`, `EVALUADOR`, `POSTULANTE`). El menú lateral en React debe renderizarse dinámicamente desde la base de datos (`GET /api/menu`).
Bitácora de Auditoría: Registrar en `bitacora_auditoria` inicios de sesión exitosos (`LOGIN_OK`), intentos fallidos (`LOGIN_FAIL`), IP de origen, recurso accedido y operaciones críticas de negocio.
Temas Dinámicos y Accesibilidad:
3 temas seleccionables: Niños, Jóvenes, Adultos.
Modo Día / Noche con conmutación manual y opción automática según horario local.
Controles de accesibilidad WCAG básicos: escalado de tamaño de fuente (`A-`, `A`, `A+`) y alternador de Alto Contraste.
Contador de Visitas Persistente: Visible obligatoriamente en el Footer de cada vista, consultando/incrementando `visita_pagina` por ruta actual.
Búsqueda Global: Barra de búsqueda prominente en el Header que consulte convocatorias, materias/cargos, documentos normativos y postulaciones.
Dashboard de Estadísticas: Gráficos reales (Recharts) con métricas de negocio (postulaciones por estado, plazas cubiertas, pagos) y tráfico del sitio (páginas más visitadas, logins).
Módulo de Pagos Electrónicos (CU9 - Stripe): Gestión de métodos de pago por usuario, procesamiento de pago único del formulario de inscripción vía Stripe (modo Test con fallback simulado si no hay clave configurada) y gestión de planes de pago en cuotas.
Gestión de Documentos Normativos (3 PDFs): Descarga libre para estudiantes/postulantes y actualización/versionado desde el perfil de `DECANO` y `VICEDECANO`.
---
5. Flujo de Trabajo por Fases (SDD)
El desarrollo se ejecutará estrictamente siguiendo los documentos en `docs/sdd/` en este orden:
`docs/sdd/01_BASE_DE_DATOS_Y_MODELOS.md`
`docs/sdd/02_API_REST_Y_REGLAS_NEGOCIO.md`
`docs/sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md`
`docs/sdd/04_FRONTEND_REACT_TEMAS_UI.md`
Criterio de avance: Al finalizar cada fase, el asistente debe ejecutar las verificaciones indicadas en el documento (migraciones, seeders, pruebas de endpoints o build de Vite) antes de iniciar la siguiente fase.
---
6. Consideraciones de Despliegue en TecnoWeb
URL de producción: `https://www.tecnoweb.org.bo/inf513/grupo09sa/proyecto2`
El frontend en `vite.config.js` debe leer `VITE_BASE_PATH` (por defecto `/` en local y `/inf513/grupo09sa/proyecto2/` en producción) y `VITE_API_URL` para las llamadas Axios.
Nunca subir archivos `.env` reales ni claves secretas de Stripe al repositorio GitHub; usar siempre `.env.example`.
