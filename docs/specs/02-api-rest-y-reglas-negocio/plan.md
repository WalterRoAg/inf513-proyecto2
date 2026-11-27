# Plan técnico de Fase 2 — API REST y reglas de negocio

Status: APPROVED
Version: 1
Spec-SHA256: e6b46c593203c2f7f24231847aebe00ea39c43e95fc8198decb3688616d79c6f
Constitution-SHA256: 08c2fda401a771bb4bf831f93540ca32a6577c9502e55d75ba14d259577801d2

## 1. Arquitectura y decisiones

Revisión documental del 2026-11-26. Entradas [spec v2](spec.md),
[Fase 2](../../sdd/02_API_REST_Y_REGLAS_NEGOCIO.md),
[SQL canónico](../../../database/schema_completo.sql),
[AGENTS.md](../../../AGENTS.md), [constitución v1](../../constitution.md)
y [evidencia de Fase 1](../01-base-de-datos-y-modelos/tasks.md).

| ID | Decisión |
| --- | --- |
| PLAN-01 | Extender el enrutamiento Laravel y los contratos de sesión, RBAC y auditoría existentes. Autorización por rol y recurso en servidor, con proyecciones explícitas según actor. |
| PLAN-02 | Reutilizar modelos, claves y restricciones de PostgreSQL. Añadir vigencia bajo bloqueo, cambios de catálogos y traducción de conflictos a los servicios de escritura existentes. |
| PLAN-03 | Validar bytes, tamaño, formato y SHA-256 de PDF. Expedientes en disco privado. Normativa activa publicada por su ruta REST, con verificación del estado antes de servir bytes. |
| PLAN-04 | Mantener el recálculo canónico por trigger. Coordinar requisitos, habilitación, notas, desempates y adjudicación con el mismo bloqueo de oferta. |
| PLAN-05 | Compartir la selección de elegibles y la detección del corte entre consulta y escritura del ranking. Comparar puntajes con precisión decimal. |
| PLAN-06 | Buscar con filtros vinculados y aplicar alcance antes de limitar resultados. Agregar estadísticas en PostgreSQL a partir de postulaciones únicas y proyecciones por rol. |
| PLAN-07 | Exponer únicamente las operaciones anónimas aprobadas de la Fase 2, además de conservar login/registro de Fase 1. Contador por ruta con incremento atómico. |

Se mantienen Sanctum, Eloquent y la estructura Laravel de Fase 1. Las reglas
de Fase 2 requieren extender la validación de vigencia y el tratamiento de
errores existentes. El SQL canónico aporta las restricciones de persistencia.
Las reglas de acceso y el corte requieren coordinación en la aplicación.

## 2. Alcance físico de cambios

| Operación | Ruta y responsabilidad |
| --- | --- |
| MODIFY | `backend/routes/api.php` y `backend/bootstrap/app.php` para grupos público, Bearer opcional y protegido, registro de middleware y respuestas. |
| CREATE | `backend/app/Http/Controllers/`: `UsuarioController`, `ConvocatoriaController`, `CargoController`, `DocumentoNormativoController`, `PostulacionController`, `EvaluacionController`, `RankingController`, `BusquedaController`, `DashboardController`, `VisitaController`. Ofertas y áreas son acciones de convocatorias. Adjuntos y descargas privadas son acciones de postulaciones. |
| CREATE | `backend/app/Http/Requests/`: validaciones por mutación y validadores de filtros cuando aplique. `backend/app/Policies/`: alcance de postulaciones y expedientes, evaluación, normativa y reglas de rol explícitas. |
| MODIFY | `backend/app/Services/EscriturasAcademicas.php`, autenticación y bitácora existentes para compartir los límites transaccionales y el manejo de cuenta inactiva. |
| CREATE | `backend/app/Services/RankingService.php`, lógica de persistencia de PDF y consultas de dashboard/búsqueda según tamaño del controlador. Recursos JSON o proyecciones explícitas para datos por rol. |
| MODIFY | `backend/config/filesystems.php` y configuración de publicación de archivos para retirar el acceso estático que eluda el estado de la normativa. |
| CREATE / MODIFY | `backend/tests/Feature/`, `backend/tests/Support/` y pruebas de regresión de Fase 1 afectadas por la entrega de normativa mediante API. |

Conservar las 22 tablas, siete índices y cinco triggers. El diseño usa las
claves y relaciones existentes y no requiere migraciones de dominio. El
catálogo de fixtures y las referencias de archivos previamente persistidas
siguen siendo válidos.

## 3. Persistencia e integraciones

### Bloqueos, transacciones y auditoría

En PostgreSQL `READ COMMITTED`, adquirir los bloqueos con una sentencia
independiente antes de releer estado, agregados o permisos dependientes de
datos. Usar `lockForUpdate()` sobre filas existentes y el orden
convocatoria → oferta → postulación. Si se necesitan varias filas del mismo
tipo, ordenarlas por su clave. Dentro de un flujo usar una conexión de
escritura y una transacción propietaria de principio a fin.

| Operación | Bloqueo y verificación bajo bloqueo |
| --- | --- |
| Editar convocatoria, cupos, oferta o crear postulación | Bloquear convocatoria antes de ofertar, modificar el tope, cambiar fechas/estado o contar postulaciones. Tomar el bloqueo de oferta al cambiar su cupo, eliminarla o consumirla para una postulación. Comprobar vigencia en La Paz, cupo de oferta, duplicidad y máximo. Comprobar duplicado antes del máximo para preservar 422 aun si el actor ya alcanzó el límite. No reducir cupo por debajo de adjudicaciones confirmadas. |
| Definir o borrar áreas | Bloquear la oferta por convocatoria y cargo. Revisar exámenes registrados y el conjunto de pesos. Examen y cambios de áreas comparten ese bloqueo. |
| Adjuntar, asignar evaluador, evaluar requisitos o habilitar | Bloquear oferta si la operación depende del corte o de sus áreas y postulación antes de releer estado, asignación y titularidad. Para habilitación, elegir el último registro por requisito mediante `fecha DESC, id DESC`. La futura transición CU9 tomará el bloqueo de postulación para serializarse con estos flujos. |
| Calificar, resolver empate o adjudicar | Bloquear oferta antes de leer elegibilidad, puntajes, desempates y ganadores. Bloquear las postulaciones afectadas por ID ascendente antes de escribir. Reutilizar el recálculo de Fase 1 y refrescar la proyección después del trigger. La resolución de empate es una escritura de todo el grupo. |
| Actualizar normativa | Bloquear fila por `cod_documento`, releer versión y derivar la nueva. Alta compite por PK y no puede publicar dos archivos para el mismo código y versión. El archivo nuevo debe existir antes de confirmar la referencia. |
| Incrementar visita | `INSERT ... ON CONFLICT (ruta) DO UPDATE SET contador = visita_pagina.contador + 1 ... RETURNING`. La consulta GET es lectura pura. |

La auditoría de mutación exitosa se escribe dentro de la transacción que
confirma el cambio. El middleware actual envuelve mutaciones en una
transacción. Para las rutas nuevas cuyos servicios controlen una
transacción, ajustar la integración para que use la misma frontera y una
sola fila de auditoría. El servicio puede reintentar desde el inicio tras
`40P01` o `40001` con tope, sin reintentar una transacción padre iniciada
por el middleware. Configurar espera acotada por bloqueo. Si se agotan
reintentos o espera, devolver 409 con mensaje de reintento. Las denegaciones
auditadas persisten fuera del rollback del cambio denegado.

### Archivos PDF y recuperación

Para cada subida, validar multipart, tamaño y PDF por contenido. Normalizar
el nombre visible y generar la ruta interna desde identificadores validados,
sin incorporar segmentos ni rutas suministradas por el cliente. Preparar y
hashear los bytes fuera de la espera de los locks. Usar archivos temporales
en el mismo disco, nombre de expediente generado por servidor y publicación
atómica del archivo completo. Verificar SHA-256 sobre los bytes que se
publicarán. Para normativa, determinar nombre versionado bajo bloqueo.
En alta de normativa, reservar primero el código mediante el INSERT
transaccional antes de materializar el nombre versionado.

Para la postulación inicial, insertar postulación y metadatos del expediente
en la misma transacción. Si falla el archivo o la BD, revertir filas y
limpiar el archivo destinado a esa operación. Para un reemplazo, mantener
los bytes vigentes hasta que la nueva referencia se confirme. Solo borrar
archivos propios del intento y comprobar que ninguna referencia confirmada
los use. Un fallo abrupto se recupera por reconciliación de temporales,
huérfanos y referencias comprobados contra PostgreSQL. Tratar un resultado
de commit incierto mediante consulta de la referencia antes de limpiar o
volver a ejecutar. La descarga no expone los nombres de rutas internas.

- **Expedientes.** Disco `local` de Fase 1, dentro de `app/private/expedientes`.
  Autorizar titular, autoridad o evaluador asignado antes de abrir. Validar
  que la referencia pertenezca al disco previsto. Leer en un buffer acotado
  por el tamaño aceptado de 5 MiB, calcular y comparar SHA-256 con el
  guardado y enviar exactamente esos bytes tras verificar. Un archivo
  ausente devuelve 404 y un checksum ausente o divergente devuelve 409
  sin emitir el PDF, con registro operativo que omite contenido. Cabeceras
  `application/pdf`, `Content-Disposition: attachment` y `Cache-Control: private, no-store`.
- **Normativa.** Conservar los archivos de `app/public/normativa`, los hashes
  y las rutas relativas de Fase 1. Publicar por el endpoint que exige
  `activo=true`. Retirar el enlace estático amplio del despliegue o excluir
  todo acceso web directo a esa carpeta, incluidos enlaces existentes.
  En la configuración estándar retirar el enlace de normativa a la web
  y servir desde Laravel. El rollback conserva los archivos y sus rutas
  en disco. La verificación debe demostrar que un PDF inactivo o sustituido
  no se puede recuperar mediante una URL estática.

## 4. Contratos frontend/backend

Las rutas completas, filtros, cargas y campos de salida quedan definidos en
[spec §4](spec.md#4-flujos-estados-y-comportamiento-observable).
Estos grupos asignan responsables, validaciones y permisos. Toda mutación
POST, PUT o PATCH usa FormRequest con mensajes en español.

| Controlador y rutas bajo `/api` | Requests, política y entrega |
| --- | --- |
| Usuario, `/usuarios`, `/usuarios/{ci}`, `/usuarios/{ci}/estado`, `/roles` | `StoreUsuarioRequest`, `UpdateUsuarioRequest`, `CambiarEstadoUsuarioRequest`. `MENU_USUARIOS` lectura/escritura según método. CI textual inmutable, unicidad de CI/correo/registro y validación de rol. Evitar autodesactivación también en PUT. Devolver perfil sin contraseña. |
| Convocatoria y Cargo, `/convocatorias`, detalle, ofertas, áreas y `/cargos` | Requests de alta/actualización de convocatoria y cargo, `GuardarOfertaRequest` y `GuardarAreaRequest`. Escrituras de autoridad más `MENU_CONVOCATORIAS,write`. Catálogo independiente de cargos protegido. GET de convocatorias usa resolución opcional de Bearer y proyección pública vigente. |
| DocumentoNormativo, `/documentos`, descarga y actualización | `StoreDocumentoRequest` y `ActualizarDocumentoRequest`. Mutaciones multipart con autoridad más `MENU_DOCUMENTOS,write`. GET público filtra activos. La actualización devuelve versión, autor y checksum confirmados. |
| Postulacion, lista, detalle, adjuntos y descarga | `StorePostulacionRequest` y `AdjuntarExpedienteRequest`. Los recursos se cargan por ID y se aplican las políticas de alcance. Autoridad y titular con permiso de postulaciones, evaluador con lectura de evaluación más asignación. Solo POSTULANTE con escritura crea o adjunta sobre su propia postulación. El detalle devuelve estado de pago y metadatos públicos del expediente. |
| Evaluacion, asignaciones, requisitos, habilitación, méritos y exámenes | Requests `AsignarEvaluador`, `RegistrarRequisito`, `CambiarHabilitacion`, `RegistrarMerito` y `RegistrarExamen`. Validar booleanos, estado solicitado, tipo/área y notas 0–100. `MENU_EVALUACION` más autoridad o asignación exacta, según acción. Devolver resultados persistidos y sus puntajes tras recálculo. |
| Ranking, consulta, `/ranking/desempate`, `/ranking/adjudicar` | `ResolverDesempateRequest` valida IDs distintos y justificación recortada de al menos 10 caracteres. `AdjudicarPlazaRequest` valida ID y booleano. `MENU_RANKING` según método, autoridad para escritura. Proyectar filas de terceros sin identidad al evaluador/postulante. |
| Busqueda y Dashboard, `/busqueda`, `/dashboard/estadisticas` | `BusquedaRequest` valida `q` recortada de al menos dos caracteres. Bearer activo. Dashboard exige adicionalmente `MENU_DASHBOARD,read`. Devolver listas por categoría y agregados por rol respectivamente. |
| Visita, `/visitas`, `/visitas/registrar` | `RegistrarVisitaRequest` y validación del filtro de ruta. Operación pública. Normalizar la ruta a un path local sin consulta antes de validar su límite. POST devuelve el contador confirmado y el total del sitio. GET por ruta ausente en la tabla devuelve cero. |

En rutas protegidas, resolver token Sanctum, verificar cuenta activa y luego
RBAC y política. En GET opcional, distinguir sin credencial de una
credencial inválida. Sin credencial usar catálogo vigente, con credencial
inválida responder 401 y con token válido pero cuenta inactiva responder
403. Los permisos de escritura se vuelven a comprobar en servidor.
Usar el formato de Fase 1 para éxito y errores, más el mapa de Fase 2:

| HTTP | Origen y traducción |
| --- | --- |
| 401 | Ausencia de token en ruta protegida o token no válido. Conservar el contrato de credenciales en login. |
| 403 | Cuenta inactiva autenticada, permiso RBAC ausente, titularidad o asignación ajena. Auditar denegaciones aplicables. |
| 404 | Identidad inexistente, archivo ausente o recurso fuera del catálogo público. |
| 409 | Excepción de negocio tipada por vigencia, incompatibilidad de estado, pago pendiente, cupo, empate o espera agotada. Traducir `P0001` de los triggers de límites mediante el contexto de la operación. |
| 422 | Validación de campos y duplicidad SQLSTATE `23505` de restricciones conocidas, con el campo aplicable en `errors`. |

Después del rollback, traducir solo errores identificados y devolver
mensajes estables en español sin SQL, rutas de archivo ni credenciales.
Las respuestas 200/201 usan `{ok,mensaje,data}`. Los errores usan
`{ok:false,mensaje}` y los 422 agregan `errors`. Una descarga exitosa
entrega binario, las descargas fallidas usan JSON. La SPA consumirá estos
contratos en Fase 4.

## 5. Flujos y estados

### Evaluación, ranking y adjudicación

La habilitación revisa pago y últimos requisitos. Notas requieren
`HABILITADO`, permiso por tipo, ninguna adjudicación vigente en la oferta y,
si hay áreas, suma 100.00 y área de examen válida. En ausencia de áreas
usar `general`. El trigger recalcula mérito, examen, final 40/60 y versión.

1. Seleccionar `HABILITADO` o `GANADOR` con un mérito y examen general o
   cobertura de todas las áreas configuradas. Usar `EXISTS` o preagregación
   para contar una vez cada postulación. Agrupar por oferta.
2. Ordenar por la tupla decimal almacenada `(final, examen, méritos)` en
   descendente. Dentro de una tupla idéntica, aplicar prioridad de
   desempate válida y usar ID ascendente como orden visual residual.
3. Para `N > 0`, un grupo idéntico cruza el corte si empieza en una posición
   ≤ N y termina en una posición > N. Con menos candidatos que plazas,
   corte fuera del grupo o cero plazas, no hay empate pendiente de corte.
   Una resolución completa tiene los IDs exactos del grupo, prioridades
   únicas consecutivas desde 1, versión vigente de cada miembro y puntaje
   correspondiente. Una fila ausente u obsoleta deja el corte pendiente.
4. En desempate, recomputar el grupo bajo bloqueo, validar igualdad de los
   tres puntajes, miembros del payload y justificación y guardar prioridades
   de todos en la misma transacción. Si cambió el conjunto elegible o su
   versión antes del commit, las comprobaciones dentro del bloqueo
   determinan el resultado con los datos vigentes.
5. Para asignar, volver a calcular corte bajo bloqueo, contar
   `plaza_asignada=true` y verificar elegibilidad y cupo. Si el candidato
   pertenece al grupo del corte, solo se admite una prioridad dentro de
   las posiciones disponibles de ese grupo. Para los demás se conserva
   la selección de autoridad de RB-10. Cambiar estado y bandera en una
   única escritura. Revocar exige plaza existente y devuelve `HABILITADO`.
   Probar repetir o competir por la última plaza, incluido el 409.

La consulta del ranking obtiene una proyección consistente (una consulta o
lecturas en la misma instantánea) e informa corte, posición y puntajes.
Para autoridad se incluyen identificadores, para postulante solo identifica
sus postulaciones y para evaluador solo las asignadas. El resto de filas
tiene posición y puntajes sin identificadores de persona o postulación.

### Búsqueda, dashboard y visitas

En búsqueda, usar `ILIKE` con parámetros vinculados, escapar comodines
del término literal y ordenar de manera determinista por clave dentro
de cada categoría. Filtrar normativa activa y filtrar postulaciones
con la misma condición de alcance usada en su lista. Para evaluadores,
`EXISTS` en asignaciones evita repetir filas. Solo autoridades consultan
campos personales del postulante. Aplicar `LIMIT 5` por categoría después
del filtro. Entregar las cuatro listas y sus rutas de navegación.

Para `/dashboard/estadisticas`, formar conjuntos de postulaciones por actor
primero y obtener agregados con SQL. Usar una instantánea común para que
KPI y series correspondan al mismo estado durante escrituras concurrentes.

| Serie o indicador | Consulta |
| --- | --- |
| Convocatorias por estado | `GROUP BY convocatoria.estado` para autoridades. KPI de abiertas del postulante según catálogo vigente. |
| Postulaciones y habilitación | `GROUP BY estado` y `GROUP BY cod_convocatoria,sigla_cargo,estado`; conteos de `HABILITADO` e `INHABILITADO` sobre el ámbito. |
| Plazas | Preagregar ofertas y ganadores por convocatoria por separado. `ofertadas = SUM(oferta.plazas)`, `cubiertas = COUNT(plaza_asignada=true)`, `vacantes = ofertadas - cubiertas`. Agregar `plazas_totales` de la convocatoria y restringir series institucionales a autoridades. |
| Evaluaciones y puntajes | Preagregar existencia de requisito, mérito y examen por postulación. Promediar parciales con muestra y finales solo para evaluación completa. Cero para conteos y `null` para promedios sin muestra. |
| Actividad de EVALUADOR | Usar asignaciones del CI autenticado y registros propios por tipo/área. Una postulación queda evaluada si cumple todas sus asignaciones aplicables. Contar distintas y derivar pendientes de asignadas menos evaluadas. |

Visitas se incrementan por solicitud POST válida, incluidas las
simultáneas. El GET devuelve contador por ruta o lista, sin mutación.
Las series CU8 de recaudación, visitas y accesos se integrarán en Fase 3.

## 6. Diseño visual e interacción

No aplica al backend de esta fase. La SPA de Fase 4 presentará estados
de carga, vacío y error, consumirá PDF autenticado como binario y actualizará
listas y ranking a partir de las respuestas confirmadas.

## 7. Cortes verticales

| Corte | Resultado verificable |
| --- | --- |
| 1. Catálogo y acceso | Validación y errores compartidos, administración de usuarios, catálogo anónimo y autenticado, catálogo de cargos, ofertas/áreas y auditoría. |
| 2. Normativa y expedientes | Consulta pública de normativa activa y versionado autorizado, postulación con PDF inicial, adjuntos, detalle por actor y descarga privada con SHA-256. |
| 3. Evaluación y plazas | Asignación, requisitos, habilitación, notas, ranking, desempate de corte y adjudicación/revocación asociados por oferta. |
| 4. Consulta y actividad | Búsqueda y dashboard por actor y contador público con incremento concurrente. |

## 8. Verificación

Ejecutar desde `backend/` con PostgreSQL desechable y
`FASE1_DB_DESECHABLE=1`. Usar los fixtures demo y crear casos adicionales
con cuentas activas/inactivas, ofertas vigentes y vencidas, límites al borde,
áreas ponderadas, empates, PDFs privados y archivos normativos sembrados.

- Ejecutar `php artisan route:list --path=api` para cotejar métodos y
  middleware, luego `php artisan test` y regresiones de Fase 1. Verificar la
  respuesta 409 distinta de 422 y 401 distinta de 403, con JSON en español.
- Cubrir SC-01.1.1–SC-04.3.1 de §6 de la spec. Verificar normativas
  válidas e inactivas tanto por API como por URL directa. En expedientes,
  probar acceso ajeno, archivo ausente, bytes alterados y checksum faltante,
  y comparar el hash de la descarga autorizada.
- Reusar el enfoque de dos conexiones de Fase 1 con fixtures confirmados,
  barreras, tiempo máximo y limpieza. Competir por cupo, área, postulación,
  versión normativa, empate/nota y última plaza. Afirmar espera cuando
  corresponda y estado después de commit y rollback. Ejecutar contador con
  incrementos paralelos y verificar que se observaron todos.
- Comparar dashboard contra puntajes y conteos calculados a mano, con
  varias asignaciones por postulación. Verificar búsqueda por rol y que el
  límite se aplique después del alcance.

Vincular desde la raíz tras revisar el plan:

```powershell
python .sdd/tools/sdd_validate.py bind docs/specs/02-api-rest-y-reglas-negocio --artifact plan
```

El chequeo de Fase 2 se ejecutará cuando exista `tasks.md`.

```powershell
python .sdd/tools/sdd_validate.py check docs/specs/02-api-rest-y-reglas-negocio
```

La evidencia funcional de Fase 2 queda en `NOT_RUN` hasta implementación.

## 9. Trazabilidad y riesgos

| Diseño | Reglas y requisitos | Escenarios |
| --- | --- | --- |
| PLAN-01 | RB-01, RB-02, RF-01.1, RF-02.2 | SC-01.1.1, SC-01.1.2, SC-02.2.1 |
| PLAN-02 | RB-03, RB-04, RF-01.2, RF-02.1 | SC-01.2.1, SC-01.2.2, SC-01.2.3, SC-02.1.1, SC-02.1.2, SC-02.1.3 |
| PLAN-03 | RB-05, RB-06, RF-01.3, RF-02.1, RF-02.2 | SC-01.3.1, SC-01.3.2, SC-01.3.3, SC-02.1.1, SC-02.1.2, SC-02.2.1, SC-02.2.2 |
| PLAN-04 | RB-07, RB-08, RF-03.1, RF-03.2 | SC-03.1.1, SC-03.1.2, SC-03.2.1 |
| PLAN-05 | RB-09, RB-10, RF-03.3, RF-03.4 | SC-03.3.1, SC-03.4.1 |
| PLAN-06 | RB-11, RB-12, RF-04.1, RF-04.2 | SC-04.1.1, SC-04.2.1 |
| PLAN-07 | RB-03, RB-06, RB-13, RF-01.2, RF-01.3, RF-04.3 | SC-01.2.3, SC-01.3.3, SC-04.3.1 |

Revisar con evidencia los permisos por objeto, exposición estática, casos
de archivo ausente y efecto de bloqueo en la última plaza. Observar tiempos
de espera, conflictos y fallos de hash sin registrar documentos ni datos
sensibles. La aprobación documental cubre las decisiones ya confirmadas en
la spec. El cierre de ejecución requiere revisión de dichas pruebas críticas.
