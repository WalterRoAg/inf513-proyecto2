# Especificación de la Fase 2 — API REST y reglas de negocio

Status: APPROVED
Version: 2
Risk: crítico

## 1. Objetivo, contexto y alcance

Entregar contratos verificables bajo `/api` para CU1–CU6, los documentos
normativos, la búsqueda global, la lectura académica del dashboard y el contador público
de visitas. El recorrido va de configurar una oferta a postular, revisar
requisitos, calificar y adjudicar plazas. El consumidor será la SPA de la Fase 4.
CU9 conserva el cobro y su efecto sobre la postulación. Las métricas de pagos,
tráfico y accesos del dashboard conservan su contrato de Fase 3.

Fuentes [Fase 2](../../sdd/02_API_REST_Y_REGLAS_NEGOCIO.md),
[AGENTS.md](../../../AGENTS.md), [constitución v1](../../constitution.md),
[Fase 1 verificada](../01-base-de-datos-y-modelos/tasks.md),
[SQL canónico](../../../database/schema_completo.sql) y
[contratos CU8 y contador de visitas](../../sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md).

La Fase 1 ya provee autenticación Sanctum Bearer, menú activo por rol,
middleware `role.menu`, bitácora, claves naturales, constraints y triggers
de PostgreSQL. El control concurrente en `EscriturasAcademicas` y la separación
de almacenamiento son puntos de integración existentes. Las rutas actuales
registradas corresponden a sesión, preferencias y menú.
[Rutas](../../../backend/routes/api.php),
[escrituras académicas](../../../backend/app/Services/EscriturasAcademicas.php),
[discos](../../../backend/config/filesystems.php).

| Objetivo | Resultado |
| --- | --- |
| OBJ-01 | Administrar usuarios, catálogos, ofertas y normativa con permisos efectivos. |
| OBJ-02 | Registrar postulaciones y descargar sus PDF con integridad y privacidad. |
| OBJ-03 | Evaluar y adjudicar según requisitos, puntajes, desempates y cupos. |
| OBJ-04 | Consultar resultados de búsqueda y estadísticas reales según el rol. |

## 2. Actores y permisos

| Actor | Acciones de la fase |
| --- | --- |
| ADMIN, DECANO, VICEDECANO | Autoridades de los flujos de convocatorias, normativa, postulaciones, evaluación y ranking. CU1 usa `MENU_USUARIOS` de lectura/escritura conforme a la matriz vigente. |
| EVALUADOR | Consulta la lista, detalle y expedientes de sus postulaciones asignadas. Evalúa solo en el tipo autorizado. |
| POSTULANTE | Crea y consulta postulaciones propias, adjunta y descarga sus PDF, y puede leer la normativa. |
| Visitante | Consulta convocatorias y ofertas vigentes, normativa activa y contador de visitas. Puede registrar visitas. |

Aplicar `auth:sanctum` a los contratos protegidos y el permiso de menú donde
corresponda. Aplicar en servidor además los permisos de rol, titularidad y
asignación de cada operación. Para los GET de postulaciones y expedientes,
el evaluador usa `MENU_EVALUACION,read` y el filtro por
`asignacion_evaluador.evaluador_ci` igual al CI autenticado. Las autoridades
con lectura de postulaciones ven todas y el postulante con ese permiso solo
las propias. Una postulación se cuenta una vez aunque tenga varias asignaciones.
La visibilidad del menú carece de efecto
autorizante por sí sola. Las descargas privadas validan el recurso y el actor.

## 3. Datos funcionales e invariantes

- **RB-01 · Contrato común.** Éxito JSON 200 o 201 con
  `{ok:true,mensaje,data}`. Los cuerpos de validación 422 usan
  `{ok:false,mensaje:"Errores de validación",errors:{campo:[mensaje]}}`,
  siguiendo AGENTS.md y Fase 1. Toda mutación POST, PUT o PATCH usa FormRequest
  y mensajes en español. Errores de negocio y acceso con `{ok:false,mensaje}`,
  incluidos 401 sin sesión, 403 por permiso y 404 por recurso inexistente.
  Las descargas exitosas entregan PDF con nombre legible. Los errores de
  descarga siguen el contrato JSON. Usar CI y claves de catálogo de tipo
  texto sin conversión numérica. Los errores de integridad se presentan
  en español sin detalles internos. Aplicar este mapa a toda la Fase 2:

  | HTTP | Resultado |
  | --- | --- |
  | 401 | Credenciales o token inválidos o ausentes en una ruta protegida. |
  | 403 | Falta de permiso, titularidad o asignación, o cuenta inactiva con identidad autenticada. |
  | 404 | Recurso inexistente o fuera del catálogo público. |
  | 409 | Conflicto de negocio, estado o concurrencia, incluidos vigencia, cupo, máximo de postulaciones, edición incompatible con el estado y empate sin resolver. |
  | 422 | Campos inválidos, término de búsqueda menor a dos caracteres o duplicidad de clave única, incluso si se detecta durante la escritura concurrente. |
- **RB-02 · Usuarios.** CI numérico de hasta 20 caracteres, único y con ceros
  conservados. Registro nullable único de hasta 20 caracteres. Nombres y
  apellidos de 2 a 100 y 2 a 120 caracteres respectivamente. Correo válido
  único de hasta 160. Contraseña requerida al crear, de al menos ocho
  caracteres, y opcional al actualizar. Rol existente y teléfono nullable
  de hasta 30 caracteres. La contraseña se almacena como hash y queda fuera
  de respuestas y auditoría. Impedir la autodesactivación por cualquier ruta.
- **RB-03 · Catálogos.** La convocatoria conserva su código único, tipo del
  catálogo SQL, fecha fin igual o posterior a inicio, plazas y costo no
  negativos y máximo de postulaciones mayor o igual a uno. Estados permitidos
  `BORRADOR`, `ABIERTA`, `CERRADA`, `CANCELADA` y `FINALIZADA`. El cargo
  conserva sigla normalizada con trim y mayúsculas, nombre, carrera/área, tipo
  y estado activo. La oferta es única por convocatoria y cargo. Sus plazas
  agregadas no exceden `plazas_totales` y solo se borra sin postulaciones.
  Las áreas se normalizan con trim y minúsculas. Cada peso es 0.01–100.00 y
  su suma no supera 100.00. Con exámenes registrados, bloquear cambios y bajas
  de áreas de esa oferta. La lectura pública de convocatorias y ofertas se
  limita a convocatorias `ABIERTA` dentro de `[fecha_inicio, fecha_fin]`, con
  fecha local de La Paz y extremos incluidos. Los conteos de postulaciones quedan
  para la vista autenticada. El detalle público incluye sus ofertas, cargo
  asociado y áreas. El catálogo independiente de cargos requiere Sanctum.
- **RB-04 · Postular.** Exigir convocatoria vigente según RB-03 y oferta
  del cargo con plazas positivas. Una convocatoria cerrada o fuera de su
  intervalo devuelve 409. La comprobación de fechas amplía la regla de la
  Fase 1, que comprobaba el estado. La identidad del
  postulante sale de su sesión. Una sola postulación por postulante y oferta,
  y como máximo `max_postulaciones` en la convocatoria. Modalidades
  `PRESENCIAL`, `VIRTUAL` o `AMBAS`. Nace `PENDIENTE_PAGO` con costo
  positivo y `REGISTRADA` con costo cero. El primer cobro exitoso en CU9
  habilita la transición a `REGISTRADA` aun en cuotas.
- **RB-05 · Expediente.** La creación recibe un PDF inicial obligatorio y
  `descripcion_expediente` de hasta 200 caracteres. El titular puede añadir
  PDF adicionales mientras el estado sea `PENDIENTE_PAGO` o `REGISTRADA`.
  Validar archivo PDF y límite de 5120 KiB. Guardar descripción, nombre,
  tipo, referencia interna y SHA-256 de los bytes almacenados. El archivo
  queda en almacenamiento privado de Fase 1. Solo el titular, el evaluador
  asignado a esa postulación o una autoridad pueden descargarlo. No revelar
  rutas internas ni dejar archivos accesibles por enlace público. Ante fallo
  de escritura o BD, el alta inicial no deja una postulación sin expediente.
- **RB-06 · Normativa.** Listar documentos activos por código. Incluir los
  tres documentos base de Fase 1 con versión, fecha, autor y enlace de
  descarga. Alta multipart con PDF requerido de hasta 15360 KiB. Actualización
  multipart de título, descripción y/o PDF opcional. Incrementar la versión,
  calcular SHA-256 sobre el PDF vigente, registrar autor y fecha y auditar.
  Los PDF nuevos o reemplazados usan el nombre versionado
  `{cod_documento}_v{version}.pdf` en el disco público. Conservar la descarga
  de los documentos activos sembrados con rutas de Fase 1. Los documentos
  inactivos quedan fuera del catálogo y de la descarga pública, incluidos
  sus accesos directos al almacenamiento. Una actualización fallida
  conserva la versión y el archivo vigentes.
- **RB-07 · Requisitos.** La autoridad asigna evaluador activo con rol
  EVALUADOR y tipo `REQUISITOS`, `MERITOS`, `EXAMEN`, `MERITOS_Y_EXAMEN` o
  área de la oferta. Evaluar requisitos exige asignación `REQUISITOS` o rol
  de autoridad. Mientras exista `PENDIENTE_PAGO`, rechazar evaluación de
  requisitos y habilitación con 409 y «El postulante aún no ha completado el
  pago de inscripción.». La autoridad puede marcar `HABILITADO` o
  `INHABILITADO` con observación. Para habilitar debe existir al menos un
  requisito evaluado y el registro más reciente de cada requisito debe
  cumplir. Una postulación `GANADOR` queda fuera de esa transición.
- **RB-08 · Calificación.** Solo calificar postulaciones `HABILITADO` en una
  oferta sin plazas adjudicadas. El evaluador necesita asignación `MERITOS`
  o `MERITOS_Y_EXAMEN` para mérito, y `EXAMEN`, `MERITOS_Y_EXAMEN` o el área
  exacta para examen. Las autoridades pueden calificar directamente. Puntajes
  0–100. Con áreas configuradas exigir pesos que sumen 100.00 y, para examen,
  un área configurada. Si faltan áreas, usar `general`. Tras el trigger,
  devolver postulación y puntajes actualizados. Méritos = promedio de filas.
  Examen = suma de `puntaje × peso / 100` por fila coincidente con área o
  promedio si no hay áreas. Los agregados vacíos son cero, se redondean a dos
  decimales y `puntaje_final = ROUND(0.40 × méritos + 0.60 × examen, 2)`.
  Cada recálculo incrementa `evaluacion_version` e invalida el desempate previo.
- **RB-09 · Ranking y desempate.** Agrupar por oferta. Solo entran
  `HABILITADO` o `GANADOR` con al menos un mérito y todas las áreas
  calificadas, o un examen general si no hay áreas. Orden por puntaje final
  descendente, luego puntaje de examen descendente y luego puntaje de méritos
  descendente. Solo si coinciden los tres puntajes se aplica prioridad vigente
  ascendente. El ID ascendente estabiliza el orden visual si persiste igualdad,
  sin resolver un corte disputado. Un grupo que cruza el corte con igualdad en
  los tres puntajes y sin resolución completa vigente marca `EMPATE_PENDIENTE`
  y bloquea la adjudicación. La autoridad envía una lista ordenada de IDs
  distintos de todo el grupo empatado de la misma oferta y una justificación
  de al menos diez caracteres tras recortar espacios. Persistir la prioridad
  desde uno, puntaje, versión vigente, autor y fecha. Si cambia la evaluación
  de un miembro y el grupo sigue empatado, exigir una nueva resolución del grupo.
  En la vista de postulante o evaluador, los demás candidatos se muestran con
  posición y puntajes sin nombres, CI ni IDs de postulación. El postulante
  identifica sus filas y el evaluador identifica las asignadas. La autoridad
  puede identificar a los candidatos.
- **RB-10 · Adjudicación.** Para asignar, verificar elegibilidad, capacidad y
  ausencia de empate pendiente vigente en el corte bajo la misma protección
  de concurrencia que las escrituras de la oferta. Confirmar
  `GANADOR` y `plaza_asignada=true` juntos. Revocar una plaza existente
  devuelve la postulación a `HABILITADO` y `plaza_asignada=false`.
  Una solicitud inválida o concurrente nunca excede cupo ni adjudica a una
  persona sin evaluación completa. En un grupo que cruza el corte, la prioridad
  vigente determina qué candidatos del grupo pueden ocupar las plazas en disputa.
  Se mantiene la selección por la autoridad entre los demás candidatos elegibles
  con cupo conforme a CU6. El SQL conserva `plaza_asignada = (estado = 'GANADOR')`.
- **RB-11 · Búsqueda.** Término mínimo de dos caracteres, coincidencia
  insensible a mayúsculas y hasta cinco resultados por cada categoría.
  Filtrar postulaciones antes de truncar resultados. POSTULANTE obtiene las
  propias, EVALUADOR las asignadas y las autoridades todas. Para las
  autoridades se permite buscar por CI, nombre o apellido del postulante.
  La respuesta contiene cuatro listas, incluso sin coincidencias.
- **RB-12 · Dashboard.** Consultar PostgreSQL con `MENU_DASHBOARD,read`.
  Entregar a autoridades `kpis`, `convocatorias_por_estado` (estado y total),
  `postulaciones_por_estado` (estado y total) y
  `postulaciones_por_convocatoria_y_cargo` (convocatoria, cargo, estado y total).
  Incluir `habilitacion` con conteos separados de `HABILITADO` e `INHABILITADO`,
  `plazas_por_convocatoria` (código, plazas totales, ofertadas, cubiertas y
  vacantes de la oferta) y `resumen_evaluaciones` (postulaciones con requisitos,
  méritos y exámenes registrados, y promedios de puntajes parciales y finales).
  Los indicadores de postulaciones cuentan IDs distintos. Los promedios parciales
  consideran postulaciones con un registro del tipo correspondiente y el
  promedio final las evaluaciones completas bajo el criterio de RB-09.
  Contar cubiertas por `plaza_asignada` y obtener vacantes como ofertadas menos
  cubiertas. Los KPI de `POSTULANTE` incluyen `mis_postulaciones`,
  `mis_habilitadas` y `convocatorias_abiertas`; los del `EVALUADOR` incluyen
  `asignadas_total`, `pendientes_evaluar` y `evaluadas`. Para estos roles, los
  conteos y resúmenes de postulaciones usan únicamente filas propias o asignadas.
  Para el evaluador, una postulación se considera evaluada cuando ha registrado
  cada tipo de evaluación que tiene asignado, con todas las áreas a su cargo
  cuando corresponda. Los agregados institucionales de plazas quedan para la
  autoridad. Devolver ceros para conteos sin movimiento, listas vacías para
  agrupaciones sin datos y `null` en promedios sin muestra. Los agregados de
  pagos, visitas de sitio y accesos de CU8 se incorporan en Fase 3.
- **RB-13 · Visitas.** Contador público independiente por ruta normalizada,
  con barra inicial y sin query string, máximo 150 caracteres. Título
  opcional de hasta 100 caracteres. Registrar suma uno de manera atómica y
  actualiza la última visita. En la primera visita crea el registro con uno.
  Una consulta no incrementa y, para una ruta sin registros, devuelve cero.
  Los incrementos simultáneos se contabilizan sin pérdida.

## 4. Flujos, estados y comportamiento observable

Las rutas siguientes se expresan con prefijo `/api`. Únicamente las marcadas
como públicas pueden usarse de forma anónima en esta fase. La emisión de
credenciales en login y registro conserva los contratos de Fase 1. Los GET de lista
representan el vacío con listas vacías y los identificadores válidos sin
recurso devuelven 404. Los filtros opcionales se combinan con el ámbito de
permisos del actor. Los rechazos implican ausencia de efectos de negocio.

| Método y ruta | Entrada, permiso y resultado |
| --- | --- |
| GET `/api/usuarios` | `MENU_USUARIOS,read`. Filtros `rol`, `activo`, `q` por CI, registro, nombres, apellidos y correo. Devuelve usuarios con rol. |
| GET `/api/usuarios/{ci}` | Mismo permiso. Devuelve detalle por CI. |
| POST `/api/usuarios` | `MENU_USUARIOS,write`. Crea usuario con los campos de RB-02. |
| PUT `/api/usuarios/{ci}` | Mismo permiso. Actualiza datos personales, rol, activo y contraseña opcional, conservando CI. |
| PATCH `/api/usuarios/{ci}/estado` | Mismo permiso. `activo:boolean`, aplicando RB-02. |
| GET `/api/roles` | `MENU_USUARIOS,read`. Catálogo de roles para selectores. |
| GET `/api/documentos` | Público. Listado de documentos activos según RB-06. |
| GET `/api/documentos/{cod_documento}/descargar` | Público para normativa activa. Entrega PDF por código y nombre legible. |
| POST `/api/documentos` | Autoridad con `MENU_DOCUMENTOS,write`. Código, título, descripción y PDF. Crea versión inicial. |
| POST `/api/documentos/{cod_documento}/actualizar` | Mismo permiso. Actualiza datos o PDF y versión según RB-06. |
| GET `/api/convocatorias` | Filtros `estado`, `tipo_auxiliatura`, `gestion`. Público para vigentes con conteo de ofertas. Con Sanctum y `MENU_CONVOCATORIAS,read` incluye el conteo de postulaciones y aplica los filtros de gestión y estado. |
| GET `/api/convocatorias/{cod_convocatoria}` | Público para vigentes con ofertas, cargo y áreas. Las demás requieren Sanctum y `MENU_CONVOCATORIAS,read`. |
| POST `/api/convocatorias` | Autoridad con `MENU_CONVOCATORIAS,write`. Crea con campos y límites de RB-03. |
| PUT `/api/convocatorias/{cod_convocatoria}` | Mismo permiso. Actualiza datos y estado sin violar límites ya ocupados. |
| GET `/api/cargos` | Sanctum y `MENU_CONVOCATORIAS,read`. Filtros `tipo_cargo`, `carrera_area`, `activo`. |
| POST `/api/cargos` | Autoridad con `MENU_CONVOCATORIAS,write`. Crea por sigla normalizada. |
| PUT `/api/cargos/{sigla}` | Mismo permiso. Actualiza datos o estado activo. |
| POST `/api/convocatorias/{cod_convocatoria}/ofertas` | Mismo permiso. `sigla_cargo`, `plazas`. Crea o actualiza oferta. |
| DELETE `/api/convocatorias/{cod_convocatoria}/ofertas/{sigla}` | Mismo permiso. Borra oferta sin postulaciones. |
| POST `/api/convocatorias/{cod_convocatoria}/ofertas/{sigla}/areas` | Mismo permiso. `area`, `peso`. Configura según RB-03. |
| DELETE `/api/convocatorias/{cod_convocatoria}/ofertas/{sigla}/areas/{area}` | Mismo permiso. Retira el área si la oferta carece de exámenes calificados. |
| GET `/api/postulaciones` | Autoridad ve todas, postulante las suyas, evaluador las asignadas por su CI según §2. Filtros `cod_convocatoria`, `sigla_cargo`, `estado`. |
| GET `/api/postulaciones/{id}` | Mismo alcance de recurso. Incluye convocatoria, cargo, postulante, expedientes, requisitos, méritos, exámenes, estado de pago y desempate. |
| POST `/api/postulaciones` | POSTULANTE con permiso de escritura. Multipart con `cod_convocatoria`, `sigla_cargo`, `modalidad`, `descripcion_expediente`, `archivo`. Devuelve postulación y expediente. |
| POST `/api/postulaciones/{id}/expedientes` | Titular POSTULANTE con escritura. Adjunta descripción y PDF según RB-05. |
| GET `/api/expedientes/{id}/descargar` | Titular, evaluador asignado o autoridad. PDF privado autorizado con `Content-Type: application/pdf`. |
| POST `/api/evaluacion/asignar` | Autoridad con `MENU_EVALUACION,write`. `postulacion_id`, `evaluador_ci`, `tipo`. |
| GET `/api/evaluacion/asignaciones/{postulacion_id}` | Autoridad o evaluador asignado con lectura. Lista de asignaciones. |
| POST `/api/evaluacion/requisitos` | Evaluador asignado o autoridad con escritura. `postulacion_id`, `requisito`, `cumple:boolean`, `observacion`. |
| PATCH `/api/evaluacion/postulaciones/{id}/habilitar` | Autoridad con escritura. Estado solicitado y observación según RB-07. |
| POST `/api/evaluacion/meritos` | Evaluador asignado o autoridad con escritura. `postulacion_id`, `criterio`, `puntaje`, `observacion`. Devuelve postulación recalculada. |
| POST `/api/evaluacion/examenes` | Mismo permiso con asignación de examen aplicable. `postulacion_id`, `area`, `puntaje`, `observacion`. Devuelve postulación recalculada. |
| GET `/api/ranking/{cod_convocatoria}` | Auth y `MENU_RANKING,read`. Filtro opcional `sigla_cargo`. Devuelve ranking por oferta con elegibilidad, orden, corte y estado de empate. Expone campos conforme a RB-09. |
| POST `/api/ranking/desempate` | Autoridad con escritura. `cod_convocatoria`, `sigla_cargo`, `postulaciones_ordenadas`, `justificacion`. Aplica RB-09. |
| POST `/api/ranking/adjudicar` | Autoridad con escritura. `postulacion_id`, `asignar:boolean`. Aplica RB-10. |
| GET `/api/busqueda?q={termino}` | Auth. Aplica RB-11. Cada resultado incluye `ruta` para navegación. |
| GET `/api/dashboard/estadisticas` | Auth y `MENU_DASHBOARD,read`. Agregados por rol según RB-12. |
| POST `/api/visitas/registrar` | Público. `ruta` y `titulo` opcional. Incrementa y devuelve en `data` la ruta, título, contador actualizado y `total_sitio`. |
| GET `/api/visitas` | Público. `?ruta=` para un contador o listado sin ese filtro. Devuelve los contadores persistidos según RB-13. |

Forma de `data` para búsqueda:

| Lista | Campos de resultado | Ruta |
| --- | --- | --- |
| `convocatorias` | `cod_convocatoria`, `titulo`, `estado`, `ruta` | `/convocatorias` |
| `cargos` | `sigla`, `nombre`, `carrera_area`, `ruta` | `/convocatorias` |
| `documentos` | `cod_documento`, `titulo`, `ruta` | `/documentos` |
| `postulaciones` | `id`, `cod_convocatoria`, `sigla_cargo`, `estado`, `ruta` | `/postulaciones` |

El contrato de fase termina en la respuesta y la persistencia. La SPA usará
el resultado confirmado para recargar formularios, listas y el ranking,
incluidos estados de carga, vacío y errores por campo.

## 5. Requisitos EARS

| ID | Requisito | Trazabilidad |
| --- | --- | --- |
| RF-01.1 | Cuando un usuario con permiso solicite alta, consulta o cambio de cuenta, la API debe aplicar validación, identidad, filtros y reglas de estado. | OBJ-01, RB-01, RB-02 |
| RF-01.2 | Cuando una autoridad configure convocatoria, cargo, oferta o área, la API debe persistir el cambio válido conservando los límites de la convocatoria y permitir consultar el catálogo. | OBJ-01, RB-01, RB-03 |
| RF-01.3 | Cuando un actor autorizado consulte o actualice normativa, la API debe entregar el PDF vigente o confirmar la versión auditada. | OBJ-01, RB-01, RB-06 |
| RF-02.1 | Cuando un postulante envíe una solicitud con PDF, la API debe validar oferta y titular, persistir postulación y expediente íntegros y devolver el estado inicial. | OBJ-02, RB-01, RB-04, RB-05 |
| RF-02.2 | Cuando se consuma una postulación o expediente, la API debe restringir la lectura y adjuntos al actor, alcance y estado autorizados. | OBJ-02, RB-01, RB-05 |
| RF-03.1 | Cuando se asigne, evalúe o habilite una postulación, la API debe verificar tipo de asignación, pago y requisitos aplicables. | OBJ-03, RB-01, RB-07 |
| RF-03.2 | Cuando se registre una nota válida, la API debe devolver los puntajes confirmados por PostgreSQL y la versión actual. | OBJ-03, RB-01, RB-08 |
| RF-03.3 | Cuando se consulte el ranking o registre un desempate, la API debe aplicar elegibilidad, orden, vigencia y bloqueo de corte. | OBJ-03, RB-01, RB-09 |
| RF-03.4 | Cuando una autoridad adjudique o revoque una plaza, la API debe revalidar la oferta y confirmar ambos campos del estado de forma atómica. | OBJ-03, RB-01, RB-09, RB-10 |
| RF-04.1 | Cuando se busque un término válido, la API debe devolver coincidencias estructuradas y acotadas dentro del ámbito del actor. | OBJ-04, RB-01, RB-11 |
| RF-04.2 | Cuando un actor autorizado consulte el dashboard, la API debe devolver agregados académicos reales dentro del ámbito de su rol. | OBJ-04, RB-01, RB-12 |
| RF-04.3 | Cuando un visitante registre o consulte una visita, la API debe actualizar atómicamente o devolver el contador solicitado sin requerir token. | OBJ-04, RB-01, RB-13 |

## 6. Criterios de aceptación y escenarios

| ID | RF | Dado / Cuando / Entonces |
| --- | --- | --- |
| SC-01.1.1 | RF-01.1 | Autoridad con escritura / crea un usuario con CI numérico con cero inicial e intenta un CI repetido o con letras / conserva el CI exacto en el alta y devuelve 422 con mensaje por campo para los rechazos. |
| SC-01.1.2 | RF-01.1 | Usuario con permiso administrativo / intenta desactivarse por PUT y PATCH / se rechazan ambos intentos y su cuenta sigue activa. Un usuario sin escritura recibe 403. |
| SC-01.2.1 | RF-01.2 | Convocatoria y oferta cerca de sus límites / se crean ofertas y áreas válidas y se intentan superar cupo y 100 de peso, incluso con dos conexiones / el trigger rechaza el exceso, la API devuelve 409 y las filas confirmadas respetan ambos límites. |
| SC-01.2.2 | RF-01.2 | Oferta con postulación y examen registrado / se intenta borrar la oferta o cambiar/borrar un área / se rechazan los cambios y los datos siguen consultables. |
| SC-01.3.1 | RF-01.3 | Existe RES-021-2023 v1 / el postulante descarga y el decano reemplaza el PDF / la descarga es PDF y el cambio publica v2 con SHA-256, autor y bitácora. Una actualización de postulante devuelve 403. |
| SC-01.3.2 | RF-01.3 | Normativa con versión vigente / se interrumpe reemplazo o compiten dos autoridades / una operación fallida preserva la versión anterior y las operaciones confirmadas mantienen versión y archivo consistentes. |
| SC-02.1.1 | RF-02.1 | Oferta abierta con plazas y costo positivo / se envía un PDF válido / se confirma `PENDIENTE_PAGO` y se comprueba el SHA-256 de los bytes. Con costo cero queda `REGISTRADA`. |
| SC-02.1.2 | RF-02.1 | Cuatro postulaciones confirmadas para la misma convocatoria con máximo cuatro / se intenta la quinta o repetir una oferta / la quinta devuelve 409, la repetida devuelve 422 y ambas carecen de nuevo expediente. Un fallo de almacenamiento tampoco deja una postulación huérfana. |
| SC-02.2.1 | RF-02.2 | Hay un titular, un evaluador con dos tipos de asignación, una autoridad y usuarios ajenos / consultan lista y detalle o descargan el expediente / el evaluador ve una fila asignada, el postulante solo sus filas y las autoridades todo. La descarga autorizada coincide en SHA-256. El acceso ajeno devuelve 403, el anónimo 401 y la URL pública no entrega el archivo. |
| SC-02.2.2 | RF-02.2 | Postulación registrada / el titular adjunta un PDF, luego la postulación se habilita y se intenta otro adjunto / el primero se agrega y el segundo se rechaza. Un archivo inválido o mayor que el límite recibe 422. |
| SC-03.1.1 | RF-03.1 | Postulación en espera de pago y evaluador sin asignación pertinente / se verifica requisito y se intenta habilitar / el estado de pago pendiente bloquea con 409 para un actor autorizado y el evaluador fuera de alcance recibe 403. |
| SC-03.1.2 | RF-03.1 | Postulación registrada, múltiples evaluaciones del mismo requisito y otra ganadora / la autoridad intenta habilitar / solo habilita cuando cada requisito más reciente cumple y se conserva el estado de la ganadora. |
| SC-03.2.1 | RF-03.2 | Postulación habilitada con examen general / se ingresa mérito 80 y examen 90 / devuelve final 86.00 y versión incrementada. Probar también ponderación y rechazo por nota fuera de rango, área improcedente y oferta adjudicada. |
| SC-03.3.1 | RF-03.3 | Oferta con candidatos de final 86.00, algunos con parciales distintos y otros iguales en el corte, más una postulación incompleta / consultar, adjudicar antes de resolver, resolver y cambiar una versión / se excluye la incompleta, se ordena por examen y méritos antes de la prioridad, la igualdad en los tres puntajes bloquea con 409, y la resolución parcial u obsoleta no despeja ese empate. |
| SC-03.4.1 | RF-03.4 | Oferta con última plaza y empate resuelto / se intenta adjudicar en paralelo y luego revocar / se respeta el cupo, el ganador queda con bandera verdadera y al revocar ambos campos vuelven al estado habilitado sin plaza. |
| SC-04.1.1 | RF-04.1 | Catálogo demo y postulaciones de distintos titulares / se consulta `q=INF513` como autoridad, evaluador y postulante / hay cuatro listas, máximo cinco por categoría, rutas válidas y ninguna postulación fuera de ámbito. El término corto devuelve 422 y una búsqueda válida sin coincidencias devuelve cuatro listas vacías. |
| SC-04.2.1 | RF-04.2 | Convocatorias y postulaciones con estados conocidos, y evaluadores con asignaciones distintas / se consulta el dashboard por rol / los agregados por estado, convocatoria y cargo, habilitación, plazas y evaluaciones coinciden con PostgreSQL. Las asignaciones repetidas no duplican postulaciones y los usuarios acotados no ven cifras restringidas. Probar base sin movimiento. |
| SC-01.2.3 | RF-01.2 | Convocatorias vigentes, vencidas y futuras / visitante consulta catálogo, detalle y cargos / solo ve las convocatorias y ofertas vigentes, sin conteos de postulaciones, y cargos exige 401. |
| SC-01.3.3 | RF-01.3 | Un documento activo y uno inactivo / visitante lista y descarga / el activo se entrega sin token y el otro queda excluido y devuelve 404. |
| SC-02.1.3 | RF-02.1 | Convocatoria ABIERTA vencida y convocatoria vigente / el postulante intenta ambas con PDF válido / la vencida devuelve 409 sin expediente y la vigente permite postular. |
| SC-04.3.1 | RF-04.3 | Una ruta aún sin registro / dos visitantes incrementan simultáneamente y un tercero consulta / el contador vale dos, la lectura conserva ese valor y el total incluye ambos incrementos. Una ruta inválida devuelve 422. |

## 7. Integraciones, efectos y requisitos de calidad

- Reutilizar autenticación, menú, respuestas y auditoría de Fase 1. Aplicar
  auditoría en mutaciones y registrar actor, IP, recurso y acción. Omitir
  contraseña, tokens y contenido de PDF. El cliente recibe errores saneados
  y la operación confirmada solo se anuncia tras persistir los efectos.
- Preservar las claves y triggers de Fase 1. Compartir su orden de
  bloqueos convocatoria → oferta → postulación. El cálculo de corte,
  desempate y cupo revisa datos confirmados dentro de la sección que modifica
  la oferta o postulación. Probar commit, rollback, concurrencia entre notas
  y adjudicación y capacidad con la última plaza.
- Como BD y disco tienen fallos independientes, los efectos de PDF requieren
  compensación y limpieza. Publicar referencias solo cuando el archivo esté
  disponible y conservar el vigente en reemplazos fallidos. Una descarga
  comprueba autorización antes de abrir el archivo y un archivo ausente
  produce error JSON controlado.
- Las verificaciones de Fase 2 usarán `php artisan test` con PostgreSQL local
  desechable, datos por rol y el protocolo de Fase 1. Probar binarios con hash,
  restricciones con datos persistidos y tiempos de espera acotados en
  pruebas concurrentes. Evidencia de Fase 2 `NOT_RUN`.

## 8. Registro de inferencias y decisiones

| ID | Hallazgo | Clasificación | Origen | Acción |
| --- | --- | --- | --- | --- |
| INF-01 | Las reglas de cupo y recalificación ya existen | HECHO | Fase 1 verificada y SQL | Conservar restricciones y reutilizar el protocolo probado de escrituras. |
| INF-02 | El documento de Fase 2 sugiere un directorio público para expedientes | DERIVADO | INV-CAL-02 y disco privado existente | La descarga controlada requiere archivos fuera del enlace público. |
| INF-03 | Las subidas combinan almacenamiento y BD | DERIVADO | RB-05 y RB-06 | Exigir recuperación ante fallos parciales y consistencia en reintentos. |
| INF-04 | Dos operaciones pueden competir por la última plaza o por una versión de normativa | DERIVADO | RB-06, RB-09 y RB-10 | Verificar que los efectos confirmados respeten cupo, vigencia y referencia a archivo. |
| INF-05 | El evaluador necesita leer las postulaciones asignadas | HECHO | Aclaración 1 y matriz de Fase 1 | Usar permiso de lectura de evaluación y filtrar por CI sin cambiar el menú sembrado. |
| INF-06 | Lectura pública limitada y ranking con parciales antes de desempate | HECHO | Aclaraciones 2 y 3 | Aplicar RB-03, RB-06, RB-09 y RB-13. |
| INF-07 | El dashboard académico forma parte de Fase 2 | HECHO | Aclaración 4 y contrato CU8 | Aplicar los agregados de RB-12 por rol. |
| INF-08 | Contrato uniforme con conflictos 409 y errores de campo o duplicidad 422 | HECHO | Aclaración 5 y AGENTS.md | Aplicar RB-01, incluido pago pendiente como conflicto de estado. |
| INF-09 | Un grupo con resolución parcial puede conservar un corte indeterminado | DERIVADO | Prioridad vigente de RB-09 | Exigir resolución completa del grupo que cruza el corte y limitar identificación de terceros al alcance del rol. |

## 9. Trazabilidad y resultado de revisión

Las tablas de §§5–6 vinculan objetivos, reglas, requisitos y escenarios.
SC-01.1.1, SC-01.3.1, SC-01.2.1, SC-02.1.1/SC-02.1.2, SC-03.1.2–SC-03.4.1
y SC-04.1.1 cubren las seis comprobaciones de Fase 2 §9.

**2026-11-26 · Revisión funcional v2 · APPROVED.** La aclaración directa
del solicitante resuelve los cinco puntos de alcance y permisos del borrador.

| ID | Resultado revisado |
| --- | --- |
| P-01 | Ámbito por CI del evaluador para lista, detalle y expedientes, con pruebas de acceso de §6. |
| P-02 | Lectura pública de catálogo vigente, normativa activa y contador. Incremento público según RB-13. |
| P-03 | Orden por final, examen y méritos, seguido de prioridad vigente en empate de los tres puntajes. |
| P-04 | Agregados académicos de PostgreSQL bajo el alcance de cada rol. |
| P-05 | Contrato 401/403/409/422, incluido 409 para pago pendiente como conflicto de estado y 422 para duplicidad. |

El plan técnico debe trasladar al flujo de Fase 2 la vigencia por fechas bajo
el bloqueo existente de convocatoria y conservar las rutas de normativa activa
sembradas. Debe asegurar que las URLs directas de normativa inactiva queden
inaccesibles y probar que la prioridad vigente se respeta en el corte. La
evidencia de implementación de Fase 2 sigue en `NOT_RUN`.
