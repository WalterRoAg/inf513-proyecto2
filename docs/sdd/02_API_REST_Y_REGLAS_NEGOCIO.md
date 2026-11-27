# SDD Fase 2: API RESTful y Reglas de Negocio (CU1–CU6, Documentos PDF y Búsqueda Global)

**Prerrequisitos:** Haber completado y verificado `docs/sdd/01_BASE_DE_DATOS_Y_MODELOS.md` y respetar estrictamente `AGENTS.md`.

**Objetivo de la Fase 2:** Implementar todos los controladores, servicios, `FormRequest` (con mensajes 100% en español) y rutas RESTful del dominio académico: usuarios (CU1), convocatorias/cargos/ofertas/áreas (CU2), documentos normativos PDF, postulaciones y expedientes (CU3), requisitos/habilitación/evaluación (CU4–CU5), ranking/desempates/plazas (CU6) y búsqueda global.

---

## 1. Convenciones Generales de la API

1. **Prefijo:** Todas las rutas residen en `backend/routes/api.php` bajo `/api`.
2. **Formato de respuesta estándar (obligatorio en todos los controladores):**
   * Éxito (`200`, `201`):
     ```json
     { "ok": true, "mensaje": "Operación realizada correctamente.", "data": {} }
     ```
   * Error de validación (`422`): generado automáticamente por `FormRequest` o capturado en `bootstrap/app.php` con estructura:
     ```json
     { "ok": false, "mensaje": "Existen errores en los datos enviados.", "errors": { "campo": ["Mensaje en español."] } }
     ```
   * Error de negocio / integridad PostgreSQL (`400` / `409`): capturar `QueryException` cuando un trigger de PostgreSQL lance `RAISE EXCEPTION` y devolver su mensaje limpio en español con código HTTP `422` o `400`.
3. **Resolución de modelos por PK natural:** Al usar route model binding o parámetros de ruta (`{ci}`, `{cod_convocatoria}`, `{sigla}`, `{cod_documento}`), buscar explícitamente con `findOrFail(...)` y devolver `404` con `{ "ok": false, "mensaje": "Recurso no encontrado." }`.

---

## 2. CU1: Gestión de Usuarios y Roles (`UsuarioController`)

**Middleware:** `auth:sanctum`, `role.menu:MENU_USUARIOS,read` (para GET) y `write` (para POST/PUT/PATCH).

| Método | Ruta | Descripción |
| :--- | :--- | :--- |
| `GET` | `/api/usuarios` | Lista usuarios con filtro opcional `?rol=`, `?activo=`, `?q=` (busca por `ci`, `registro`, `nombres`, `apellidos`, `correo`). Incluye relación `rol`. |
| `GET` | `/api/usuarios/{ci}` | Detalle de un usuario por su `ci`. |
| `POST` | `/api/usuarios` | Crea un nuevo usuario (`DECANO`, `VICEDECANO`, `EVALUADOR`, `POSTULANTE`, `ADMIN`). |
| `PUT` | `/api/usuarios/{ci}` | Actualiza datos personales, `cod_rol`, `activo` y opcionalmente `password`. |
| `PATCH` | `/api/usuarios/{ci}/estado` | Activa o desactiva la cuenta (`activo: boolean`). Impide que un usuario se desactive a sí mismo. |
| `GET` | `/api/roles` | Lista todos los roles disponibles en la tabla `rol` para llenar selectores en el frontend. |

**Validación `StoreUsuarioRequest` (mensajes en español):**
* `ci`: `required|regex:/^[0-9]+$/|max:20|unique:usuario,ci`
* `registro`: `nullable|string|max:20|unique:usuario,registro`
* `nombres`: `required|string|min:2|max:100`
* `apellidos`: `required|string|min:2|max:120`
* `correo`: `required|email|max:160|unique:usuario,correo`
* `password`: `required|string|min:8`
* `cod_rol`: `required|exists:rol,cod_rol`
* `telefono`: `nullable|string|max:30`

---

## 3. Gestión de Documentos Normativos — Los 3 PDFs (`DocumentoNormativoController`)

**Regla de acceso:**
* **Lectura y descarga:** Disponible para **todos los usuarios autenticados** (y también accesible desde el catálogo público si se desea, pero obligatoriamente visible para todo estudiante/postulante al iniciar sesión).
* **Subida / Actualización / Creación:** Exclusivo para roles `DECANO`, `VICEDECANO` y `ADMIN` (`role.menu:MENU_DOCUMENTOS,write`).

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/documentos` | Auth (`read`) | Lista todos los documentos normativos activos ordenados por `cod_documento` (`RES-021-2023`, `CONV-01-2026`, `CONV-02-2026`, etc.), incluyendo `version`, `actualizado_en`, `actualizado_por` y URL de descarga. |
| `GET` | `/api/documentos/{cod_documento}/descargar` | Auth (`read`) | Descarga directa del PDF (`response()->download(...)`) con headers `Content-Type: application/pdf` y nombre de archivo legible. |
| `POST` | `/api/documentos` | `DECANO`/`VICEDECANO`/`ADMIN` | Crea un nuevo documento normativo subiendo un archivo PDF (`multipart/form-data`). |
| `POST` | `/api/documentos/{cod_documento}/actualizar` | `DECANO`/`VICEDECANO`/`ADMIN` | Actualiza título, descripción y/o reemplaza el archivo PDF cuando las resoluciones son modificadas. **Incrementa automáticamente `version = version + 1`**, recalcula `sha256`, actualiza `actualizado_por_ci` y `actualizado_en = now()`, y registra el cambio en `bitacora_auditoria`. |

**Validaciones de archivo PDF:**
* `archivo`: `required` (en creación) / `nullable` (en actualización), `file|mimes:pdf|max:15360` (hasta 15 MB para soportar reglamentos escaneados como la Res. 021/2023).
* Almacenamiento físico en `storage/app/public/normativa/{cod_documento}_v{version}.pdf`.

---

## 4. CU2: Gestión de Convocatorias, Cargos, Ofertas y Áreas (`ConvocatoriaController`)

**Acceso:**
* `GET` de convocatorias y cargos: Público o autenticado (`MENU_CONVOCATORIAS,read`).
* `POST`/`PUT`/`PATCH`/`DELETE`: Exclusivo `DECANO`, `VICEDECANO`, `ADMIN` (`role.menu:MENU_CONVOCATORIAS,write`).

### 4.1 Endpoints de Convocatorias
| Método | Ruta | Descripción |
| :--- | :--- | :--- |
| `GET` | `/api/convocatorias` | Lista convocatorias (filtros: `?estado=`, `?tipo_auxiliatura=`, `?gestion=`). Incluye conteo de ofertas y postulaciones. |
| `GET` | `/api/convocatorias/{cod_convocatoria}` | Detalle completo de la convocatoria con sus `ofertas`, `cargo` asociado y `areas_examen`. |
| `POST` | `/api/convocatorias` | Crea convocatoria. Validar `cod_convocatoria` único, `fecha_fin >= fecha_inicio`, `tipo_auxiliatura` válido, `plazas_totales >= 0`, `costo_inscripcion >= 0`. |
| `PUT` | `/api/convocatorias/{cod_convocatoria}` | Actualiza convocatoria y su estado (`BORRADOR`, `ABIERTA`, `CERRADA`, `CANCELADA`, `FINALIZADA`). |

### 4.2 Endpoints de Cargos (Materias / Laboratorios)
| Método | Ruta | Descripción |
| :--- | :--- | :--- |
| `GET` | `/api/cargos` | Lista catálogo de cargos/materias (filtros: `?tipo_cargo=`, `?carrera_area=`, `?activo=`). |
| `POST` | `/api/cargos` | Crea cargo con PK `sigla` (convertir a mayúsculas con `strtoupper(trim(...))`), `nombre`, `carrera_area`, `tipo_cargo`. |
| `PUT` | `/api/cargos/{sigla}` | Actualiza datos del cargo o su estado `activo`. |

### 4.3 Endpoints de Ofertas y Áreas de Examen
| Método | Ruta | Descripción |
| :--- | :--- | :--- |
| `POST` | `/api/convocatorias/{cod_convocatoria}/ofertas` | Asigna o actualiza `plazas` para una `sigla_cargo` en la convocatoria. El trigger `trg_validar_cupo_oferta` valida que la suma no exceda `plazas_totales`. |
| `DELETE` | `/api/convocatorias/{cod_convocatoria}/ofertas/{sigla}` | Elimina oferta solo si no tiene postulaciones registradas. |
| `POST` | `/api/convocatorias/{cod_convocatoria}/ofertas/{sigla}/areas` | Configura `area` (normalizada a minúsculas) y `peso` (`0.01` a `100.00`). Bloquear si ya existen registros en `examen` para esa oferta. El trigger `trg_validar_peso_areas` valida suma $\le 100$. |
| `DELETE` | `/api/convocatorias/{cod_convocatoria}/ofertas/{sigla}/areas/{area}` | Elimina área si aún no existen exámenes calificados en esa oferta. |

---

## 5. CU3: Gestión de Postulaciones y Expedientes PDF (`PostulacionController`)

**Middleware:** `auth:sanctum`, `role.menu:MENU_POSTULACIONES,read|write`.

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/postulaciones` | Auth | Si el rol es `POSTULANTE`, devuelve **únicamente sus propias postulaciones** (`postulante_ci = auth()->user()->ci`). Si es `DECANO`/`VICEDECANO`/`ADMIN`, devuelve todas (filtros: `?cod_convocatoria=`, `?sigla_cargo=`, `?estado=`). Si es `EVALUADOR`, devuelve las que tiene asignadas en `asignacion_evaluador`. |
| `GET` | `/api/postulaciones/{id}` | Auth | Detalle completo: convocatoria, cargo, postulante, expedientes, requisitos, méritos, exámenes, estado de pago y desempate. Validar propiedad si es `POSTULANTE`. |
| `POST` | `/api/postulaciones` | `POSTULANTE` | Registra una postulación con su expediente PDF inicial (`multipart/form-data`). |
| `POST` | `/api/postulaciones/{id}/expedientes` | `POSTULANTE` | Permite adjuntar documentos PDF adicionales (ej. Carta de solicitud, Formulario CPD, C.I., Histórico académico, Certificado de Autonomía) mientras el estado sea `PENDIENTE_PAGO` o `REGISTRADA`. |
| `GET` | `/api/expedientes/{id}/descargar` | Auth | Descarga el PDF del expediente. Solo accesible por el postulante dueño, el evaluador asignado o autoridades (`DECANO`/`VICEDECANO`/`ADMIN`). |

### Reglas de Negocio de `POST /api/postulaciones`
1. **Convocatoria abierta:** La convocatoria debe estar en estado `ABIERTA` y la fecha actual dentro de `[fecha_inicio, fecha_fin]` (permitir margen flexible en modo demo si la fecha del sistema está fuera de rango o validar solo `estado === 'ABIERTA'`, dejando aviso claro). **Decisión SDD:** Validar estrictamente `estado === 'ABIERTA'` y que exista la oferta `(cod_convocatoria, sigla_cargo)` con `plazas > 0`.
2. **Unicidad y límite:** Un postulante no puede postular dos veces al mismo `(cod_convocatoria, sigla_cargo)` ni superar `convocatoria.max_postulaciones` (validado también por el trigger `trg_validar_max_postulaciones`).
3. **Estado inicial y enlace con Pagos (CU9):**
   * Si `convocatoria.costo_inscripcion > 0`, la postulación nace con `estado = 'PENDIENTE_PAGO'`. Una vez completado el pago en CU9, pasará automáticamente a `estado = 'REGISTRADA'`.
   * Si `convocatoria.costo_inscripcion == 0`, nace directamente como `estado = 'REGISTRADA'`.
4. **Transacción atómica:** Crear `postulacion` + guardar archivo PDF en `storage/app/public/expedientes/` + calcular `hash_file('sha256', ...)` + insertar registro en `expediente` dentro de `DB::transaction(...)`.
5. **Validación de archivo (`StorePostulacionRequest`):**
   * `cod_convocatoria`: `required|exists:convocatoria,cod_convocatoria`
   * `sigla_cargo`: `required|exists:cargo,sigla`
   * `modalidad`: `required|in:PRESENCIAL,VIRTUAL,AMBAS`
   * `descripcion_expediente`: `required|string|max:200`
   * `archivo`: `required|file|mimes:pdf|max:5120` (máx. 5 MB)

---

## 6. CU4 y CU5: Requisitos, Habilitación, Evaluadores, Méritos y Examen (`EvaluacionController`)

**Middleware:** `auth:sanctum`, `role.menu:MENU_EVALUACION,read|write`.

| Método | Ruta | Rol permitido | Descripción |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/evaluacion/asignar` | `DECANO`/`VICEDECANO`/`ADMIN` | Asigna un `evaluador_ci` (debe tener `cod_rol = 'EVALUADOR'` y `activo = true`) a una `postulacion_id` con `tipo` (`REQUISITOS`, `MERITOS`, `EXAMEN`, `MERITOS_Y_EXAMEN` o nombre de área). |
| `GET` | `/api/evaluacion/asignaciones/{postulacion_id}` | Autoridad / Evaluador | Lista evaluadores asignados a una postulación. |
| `POST` | `/api/evaluacion/requisitos` | `EVALUADOR` asignado / Autoridad | Registra verificación de un requisito (`postulacion_id`, `requisito`, `cumple: boolean`, `observacion`). |
| `PATCH` | `/api/evaluacion/postulaciones/{id}/habilitar` | `DECANO`/`VICEDECANO`/`ADMIN` | Cambia estado a `HABILITADO` o `INHABILITADO` con `observacion`. |
| `POST` | `/api/evaluacion/meritos` | `EVALUADOR` asignado / Autoridad | Registra puntaje de mérito (`postulacion_id`, `criterio`, `puntaje` 0–100, `observacion`). |
| `POST` | `/api/evaluacion/examenes` | `EVALUADOR` asignado / Autoridad | Registra nota de examen (`postulacion_id`, `area`, `puntaje` 0–100, `observacion`). |

### Reglas de Negocio Críticas (CU4–CU5)
1. **Pago previo obligatorio:** No se puede evaluar requisitos ni habilitar una postulación cuyo estado sea `PENDIENTE_PAGO`. Responder `422`: *"El postulante aún no ha completado el pago de inscripción."*
2. **Habilitación (CU4):**
   * Solo se permite pasar a `HABILITADO` si existe al menos un requisito evaluado y **todos los requisitos más recientes** de esa postulación tienen `cumple = true`.
   * No se puede cambiar la habilitación si la postulación ya es `GANADOR`.
3. **Permisos del Evaluador:**
   * Si el usuario autenticado tiene `cod_rol === 'EVALUADOR'`, validar que existe una fila en `asignacion_evaluador` para esa `postulacion_id` y el tipo correspondiente (ej. `REQUISITOS` para requisitos; `MERITOS` o `MERITOS_Y_EXAMEN` para méritos; `EXAMEN`, `MERITOS_Y_EXAMEN` o el nombre exacto del `area` para exámenes).
   * `DECANO`, `VICEDECANO` y `ADMIN` pueden registrar evaluaciones directamente o supervisarlas.
4. **Calificación de Méritos y Examen (CU5):**
   * La postulación **debe** estar en estado `HABILITADO`.
   * No se permiten cambios si ya existen plazas asignadas (`plaza_asignada = true`) en esa oferta.
   * Si la oferta tiene áreas configuradas en `area_examen`:
     * Verificar que la suma de pesos de `area_examen` sea exactamente `100.00` antes de aceptar calificaciones.
     * El campo `area` enviado debe existir en `area_examen` para esa oferta.
   * Si la oferta **no** tiene áreas configuradas, `area` debe ser `'general'`.
   * Al insertar en `merito` o `examen`, los triggers `trg_recalcular_merito` y `trg_recalcular_examen` recalculan automáticamente `puntaje_meritos`, `puntaje_examen`, `puntaje_final` ($0.40 \times \text{méritos} + 0.60 \times \text{examen}$) e incrementan `evaluacion_version`. Devolver en la respuesta la `postulacion` actualizada con los nuevos puntajes.

---

## 7. CU6: Ranking, Resolución de Empates y Adjudicación (`RankingController` + `RankingService`)

**Middleware:** `auth:sanctum`, `role.menu:MENU_RANKING,read|write`.

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/ranking/{cod_convocatoria}` | Auth (`read`) | Genera el ranking agrupado por `sigla_cargo` (filtro opcional `?sigla_cargo=`). |
| `POST` | `/api/ranking/desempate` | `DECANO`/`VICEDECANO`/`ADMIN` | Registra la resolución de empate para un grupo de postulaciones con igual `puntaje_final`. |
| `POST` | `/api/ranking/adjudicar` | `DECANO`/`VICEDECANO`/`ADMIN` | Asigna o revoca plaza (`postulacion_id`, `asignar: boolean`). |

### Lógica de `RankingService`
1. **Candidatos elegibles:** Postulaciones de la convocatoria con `estado IN ('HABILITADO', 'GANADOR')` y que tengan evaluación completa (al menos 1 mérito registrado y, si hay áreas configuradas, todas las áreas calificadas; si no, al menos 1 examen general).
2. **Ordenamiento por cargo:**
   1. `puntaje_final DESC`
   2. `desempate.prioridad ASC` (solo si el registro de `desempate` coincide con `postulacion.evaluacion_version` actual; si se modificó una nota después, el desempate queda obsoleto)
   3. `postulacion.id ASC`
3. **Detección de empate en el corte:**
   * Para cada cargo con `plazas = N`, si hay 2 o más candidatos con el mismo `puntaje_final` disputando el puesto `N` (y no tienen `desempate` vigente), marcar `empate_estado = 'EMPATE_PENDIENTE'` y `bloquea_adjudicacion = true`.
4. **Resolución de empate (`POST /api/ranking/desempate`):**
   * Payload:
     ```json
     {
       "cod_convocatoria": "CONV-01-2026-DOC",
       "sigla_cargo": "INF513",
       "postulaciones_ordenadas": [12, 8],
       "justificacion": "Se aplicó examen de desempate según Art. 18 Res. 021/2023, obteniendo mayor nota práctica el postulante #12."
     }
     ```
   * Validaciones: `justificacion` mínimo 10 caracteres; todas las postulaciones deben pertenecer a la misma oferta y tener el mismo `puntaje_final`.
   * Inserta/actualiza en `desempate` asignando `prioridad = 1, 2, ...`, `evaluacion_version` vigente y `resuelto_por_ci = auth()->user()->ci`.
5. **Adjudicación de plaza (`POST /api/ranking/adjudicar`):**
   * Si `asignar = true`:
     * Verificar que no exista `EMPATE_PENDIENTE` en el corte de esa oferta.
     * Verificar que la cantidad actual de `GANADOR` en esa oferta sea `< oferta.plazas`.
     * Actualizar `estado = 'GANADOR'`, `plaza_asignada = true`.
   * Si `asignar = false`:
     * Actualizar `estado = 'HABILITADO'`, `plaza_asignada = false`.

---

## 8. Búsqueda Global (`BusquedaController`)

Requisito obligatorio del docente para el Header de la aplicación.

| Método | Ruta | Acceso | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/busqueda?q={termino}` | Auth | Búsqueda predictiva (mínimo 2 caracteres) insensible a mayúsculas (`ILIKE` en PostgreSQL). |

**Estructura de respuesta JSON:**
```json
{
  "ok": true,
  "mensaje": "Resultados de búsqueda.",
  "data": {
    "convocatorias": [
      { "cod_convocatoria": "CONV-01-2026-DOC", "titulo": "...", "estado": "ABIERTA", "ruta": "/convocatorias" }
    ],
    "cargos": [
      { "sigla": "INF513", "nombre": "TECNOLOGÍA WEB", "carrera_area": "AREA COMUN", "ruta": "/convocatorias" }
    ],
    "documentos": [
      { "cod_documento": "RES-021-2023", "titulo": "Resolución Vicerrectoral...", "ruta": "/documentos" }
    ],
    "postulaciones": [
      { "id": 1, "cod_convocatoria": "CONV-01-2026-DOC", "sigla_cargo": "INF513", "estado": "HABILITADO", "ruta": "/postulaciones" }
    ]
  }
}
```
* **Filtro de privacidad en `postulaciones`:** Si el usuario es `POSTULANTE`, buscar solo en sus propias postulaciones. Si es `EVALUADOR`, solo en las asignadas. Si es `DECANO`/`VICEDECANO`/`ADMIN`, buscar en todas (incluyendo búsqueda por `postulante_ci`, nombre o apellido del postulante). Limitar cada categoría a máximo 5 resultados.

---

## 9. Criterios de Verificación de la Fase 2

Antes de pasar a la Fase 3, el asistente debe crear y ejecutar pruebas (`php artisan test`) que validen:
1. **CU1:** Creación de usuario con `ci` numérico, rechazo de `ci` duplicado o no numérico con mensaje en español (`422`).
2. **Documentos PDF:** Descarga exitosa de `RES-021-2023` como `POSTULANTE`; actualización de versión (`v1 -> v2`) como `DECANO`; rechazo `403` si un `POSTULANTE` intenta actualizar un documento normativo.
3. **CU2:** Creación de oferta y rechazo automático del trigger PostgreSQL al intentar superar `plazas_totales` o suma de pesos $> 100$.
4. **CU3:** Postulación con PDF adjunto que genera `sha256` y nace en `PENDIENTE_PAGO`; rechazo al intentar postular una 5ta materia cuando `max_postulaciones = 4`.
5. **CU4–CU6:** Flujo completo (habilitación -> mérito 80 + examen 90 -> `puntaje_final = 86.00` calculado por trigger -> generación de ranking -> resolución de empate -> adjudicación de plaza `GANADOR`).
6. **Búsqueda Global:** `GET /api/busqueda?q=INF513` devuelve coincidencias estructuradas en las categorías correspondientes.