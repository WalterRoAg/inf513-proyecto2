# Especificación de la Fase 4 — SPA, integración y entrega

Status: APPROVED
Version: 2
Risk: crítico

## 1. Objetivo, contexto y alcance

Entregar la SPA en `frontend/`, con los recorridos completos de CU1–CU9,
normativa pública, temas, accesibilidad, navegación por rol, búsqueda y
contador por vista. La entrega incluye el build, la configuración para
TecnoWeb, la documentación, el árbol preparado para GitHub y el tarball.
La publicación y verificación en el destino remoto dependen del acceso.
El diseño visual detallado corresponde al plan técnico.

Fuentes [Fase 4](../../sdd/04_FRONTEND_REACT_TEMAS_UI.md),
[AGENTS.md](../../../AGENTS.md), [constitución v1](../../constitution.md),
[Fase 1](../01-base-de-datos-y-modelos/tasks.md),
[Fase 2](../02-api-rest-y-reglas-negocio/spec.md),
[Fase 3](../03-pagos-stripe-y-auditoria/spec.md) y
[rutas implementadas](../../../backend/routes/api.php),
[rutas de pagos y auditoría](../../../backend/routes/pagos.php).

La integración consume las 22 tablas de dominio canónicas a través de Laravel,
más la tabla aditiva de intentos de cobro de Fase 3 y los objetos internos
de autenticación y migraciones. La SPA consume funciones REST y no establece
conexiones con PostgreSQL. En la revisión aún no existe `frontend/`.

| Objetivo | Resultado |
| --- | --- |
| OBJ-01 | Navegación con sesión, permisos, búsqueda, pie de página y accesibilidad. |
| OBJ-02 | Expediente y recorrido académico completos desde convocatoria hasta plaza. |
| OBJ-03 | Pago verificable, historial y consulta de auditoría y estadísticas por rol. |
| OBJ-04 | Build, instalación y entrega reproducibles con evidencia de integración. |

## 2. Actores y permisos

| Actor | Recorrido visible |
| --- | --- |
| Visitante | Login y registro, convocatorias/ofertas vigentes, normativa activa, preferencias locales y contador público. |
| POSTULANTE | Menú de seis entradas con semillas vigentes. Postula y consulta sus datos y expedientes, paga inscripción y cuotas propias, descarga normativa y consulta su ámbito de ranking y dashboard. |
| EVALUADOR | Accede a su bandeja por `/evaluacion`, postulaciones asignadas, expedientes autorizados y operaciones del tipo asignado. Consulta ranking y dashboard acotados. |
| DECANO, VICEDECANO, ADMIN | Menú de nueve entradas con semillas vigentes. Ejecutan las operaciones de administración y supervisión autorizadas y consultan auditoría y métricas institucionales. |

Construir el menú desde `GET /api/menu` y mostrar operaciones según
`puede_escribir`, rol y estado del recurso. Una URL directa debe respetar
autenticación y rol. El backend sigue comprobando acceso, titularidad,
asignación y precondiciones de cada operación.

## 3. Datos funcionales e invariantes

- **RB-01 · Arquitectura y entorno.** React, Vite, Tailwind y Axios con
  React Router, Lucide y Recharts. Dependencias compiladas localmente
  conforme a Fase 4 §1 y recursos críticos sin CDN. Usar `VITE_API_URL`
  como base de Axios, `VITE_BASE_PATH` para activos y router, y
  `VITE_STRIPE_PUBLIC_KEY` únicamente como configuración pública.
  Entorno local `/` y `http://127.0.0.1:8000/api`. TecnoWeb
  `/inf513/grupo09sa/proyecto2/` y API en la misma subcarpeta bajo `/api`.
- **RB-02 · Sesión.** Login y registro consumen `/auth/login` y
  `/auth/register`. Persistir `token`, `usuario` y `menu` en
  `localStorage` según Fase 4 §2.
  En recarga restaurar sesión con `GET /auth/me` y `GET /menu` en paralelo,
  y usar las respuestas vigentes. Axios envía `Accept: application/json`
  y Bearer en operaciones con sesión. Cuando un recurso protegido devuelva
  401 limpiar datos de sesión y navegar a login dentro de la base de la
  SPA. En un login rechazado, mostrar la causa en el formulario. Cerrar
  sesión usa `POST /auth/logout`. Un 403 muestra una denegación, sin
  tratarla como expiración de sesión. Evitar exposición del token en URL,
  mensajes y registros del cliente.
- **RB-03 · Temas y conformidad básica.** Niños, Jóvenes y Adultos,
  por defecto Adultos. Respetar dirección cromática, tipográfica, bordes
  y tokens de Fase 4 §3.2. Día/Noche manual y Auto con hora local del
  navegador, día desde 06:00 hasta 17:59. Tamaño 85–130 %, con 100 % inicial,
  ajuste de 10 puntos hasta los límites y reset. Alto contraste sobrescribe
  el tema en fondo negro, texto blanco, acentos y bordes amarillos de
  acuerdo con §3.2, con contraste de texto clave superior a 7:1.
  Propagar los cambios al documento sin refrescar. Persistir preferencias
  localmente y sincronizar `tema_preferido` y `modo_oscuro` mediante
  `PATCH /auth/preferencias`. Auto, escala y contraste conservan su estado
  local porque el contrato de perfil solo admite tema y booleano oscuro.
  Garantizar foco visible, uso por teclado, etiquetas y lectura de errores y
  estados sin depender exclusivamente del color.
- **RB-04 · Navegación y búsqueda.** Layout protegido con sidebar dinámico
  colapsable en móvil, cabecera, contenido y pie institucional. Mostrar
  iconos mapeados de la API, resaltar ruta actual y presentar nombre, rol
  y cierre de sesión. Buscar desde el header protegido a partir de dos
  caracteres con debounce de 300 ms y cuatro categorías. Ignorar respuestas
  de consultas reemplazadas. Navegar a la ruta y seleccionar el resultado
  mediante su identidad cuando corresponda. El ámbito depende de la API.
- **RB-05 · Visitas.** Mostrar la identificación institucional y los
  contadores de página/sitio en todas las vistas, incluidas login, registro
  y páginas públicas. Registrar una vez por entrada a un pathname, usando
  pathname lógico de SPA con barra inicial, sin base de despliegue ni
  query, y el título de vista. Renderizar valores confirmados por
  `POST /visitas/registrar`. Al reintentar la lectura tras un timeout de
  escritura, usar GET para consultar sin sumar otra visita por error.
  Mostrar carga o indisponibilidad cuando la API no entregue el contador.
- **RB-06 · Formularios y datos.** Etiquetas, estados, errores y acciones en
  español. Validar requeridos, CI textual, decimales, formatos y límites
  de archivos antes del envío. Mostrar errores 422 junto al campo o en
  un resumen accesible. Mostrar 409 como conflicto y recargar datos
  cuando hayan cambiado cupo, notas, empate o estado del pago. Usar datos
  de API como fuente y diferenciar carga, vacío, error y éxito. Evitar
  envíos duplicados mientras la primera petición está en curso.
- **RB-07 · Archivos.** Descargar normativa activa desde su endpoint
  público y expedientes como blob autenticado desde el endpoint privado
  que verifica SHA-256. No mostrar rutas físicas. Usar multipart para
  subir normativa hasta 15360 KiB y expedientes PDF hasta 5120 KiB.
  Presentar un error JSON en español aunque la descarga se solicite
  como blob. Los tres códigos normativos base son RES-021-2023,
  CONV-01-2026 y CONV-02-2026. Identificar los PDF de demostración si son
  los disponibles y reflejar archivo y versión vigentes.
- **RB-08 · Recorrido académico.** Conservar vigencia, cupo y máximo de
  postulaciones, permisos de asignación y evaluación, y bloqueo por pago
  o adjudicación. Mostrar el puntaje confirmado por PostgreSQL
  (40 % mérito y 60 % examen). En ranking respetar orden del backend por
  final, examen, méritos y prioridad. Con empate exacto pendiente en el
  corte, bloquear adjudicación y ordenar el grupo completo para resolver
  con justificación de al menos diez caracteres. La selección del grupo
  usa cupo, posiciones y la tupla de puntajes que ya retorna el backend.
  Revocar una plaza existente sigue RB-10 de Fase 2. Mostrar identidades
  únicamente donde la API las entregue.
- **RB-09 · Pagos.** Mostrar el costo de la convocatoria en BOB, planes
  activos, métodos propios y posibilidad de crear un método desde checkout.
  Mostrar 4242 y 0002 como casos de simulación de Fase 3. Usar metadatos
  de método y referencia Test cuando corresponda. Captura de PAN y CVV
  queda fuera del contrato. Enviar `Idempotency-Key` en inscripción y
  cuotas, conservarla al reanudar el mismo intento incluso tras recarga y
  emitir otra solo para un nuevo intento permitido. Un 402 permite
  recuperar el flujo tras rechazo definitivo. Un 409 pendiente conserva
  el intento para conciliación mediante el mismo POST. No presentar
  éxito hasta confirmación del backend. El historial indica pagado, saldo,
  vencimiento cada 30 días, referencia y titularidad por cuota. Solo el
  dueño puede pagar PENDIENTE/VENCIDA, con método propio o predeterminado.
- **RB-10 · Métricas y bitácora.** Recharts consume agregados por rol del
  dashboard, preservando las series académicas de Fase 2 y las métricas
  de Fase 3. La auditoría permite filtrar, paginar y ver contexto saneado.
  El backend registra acciones, IP y accesos aplicables. La SPA nunca crea
  eventos de auditoría ficticios ni duplica sus efectos.
- **RB-11 · Entrega.** Generar `frontend/dist/` con `npm run build` sin
  errores ni advertencias críticas. Dejar la build de producción y la
  configuración documentadas para SPA y API bajo
  `https://www.tecnoweb.org.bo/inf513/grupo09sa/proyecto2`. Verificar
  localmente el comportamiento con el prefijo de producción, incluidas la
  recarga directa de rutas SPA, los activos y el encaminamiento de la API
  a Laravel. Documentar PostgreSQL de TecnoWeb con esquema `grupo09sa`
  mediante parámetros de entorno. Si faltan acceso o credenciales de
  TecnoWeb, registrar publicación y comprobación remota como pendientes
  de entorno. El build y las pruebas locales conservan su criterio de cierre.
  Entregar `README.md` y `docs/DOCUMENTACION_TECNICA.md` con arquitectura
  de tres capas, diagrama o resumen de las 22 tablas y extensión aditiva,
  credenciales demo, instalación, configuración, prueba y despliegue.
  Dejar el árbol íntegro y listo para commit y push al remoto configurado
  del proyecto. Verificar el remoto e historial disponibles, conservar
  el historial por fases existente y registrar la falta de metadatos Git
  o remoto si la copia no los contiene. La preparación no realiza
  publicación por sí misma. Generar y verificar por extracción
  `2026-2_INF513-P2_grupo09sa.tar.gz`, excluyendo `node_modules`, `vendor`,
  `.git`, archivos `.env` reales, secretos y datos sensibles tanto del
  árbol previsto para publicación como del paquete. Conservar plantillas
  de configuración y material demo identificado. Al cierre formal registrar
  la fecha y hora efectivas de entrega en la documentación y las evidencias
  con zona `America/La_Paz`. Si hay una fecha oficial comunicada, conservar
  la referencia de las 20:00 establecida por la fuente.

## 4. Flujos, estados y comportamiento observable

En la tabla las rutas HTTP son relativas a `VITE_API_URL`, que ya incluye
`/api`. Cada pantalla muestra datos confirmados y habilita las acciones
según la decisión de servidor.

| Vista | Recorrido verificable |
| --- | --- |
| `/login`, `/register` | Correo/contraseña y enlace de alta. Tarjeta discreta de cinco cuentas demo. Registro POSTULANTE con CI de dígitos, registro, nombres, apellidos, correo, teléfono, contraseña y confirmación cliente. Panel de accesibilidad y pie de página. |
| `/dashboard` · CU8 | `GET /dashboard/estadisticas`. Autoridad muestra KPI de abiertas, postulaciones, habilitados, plazas, recaudación y visitas, barras de estados, barras agrupadas plazas cubiertas/vacantes, gráfico de pagos por estado y series de rutas y logins. Los otros roles muestran sus KPI y series autorizadas. Contenedores adaptativos y valores legibles también sin depender del gráfico. |
| `/documentos` | `GET /documentos`, descargar los tres PDF activos y mostrar código, título, descripción, versión, fecha y autor. Alta `POST /documentos` o reemplazo `POST /documentos/{codigo}/actualizar` para autoridad con escritura. |
| `/convocatorias` · CU2 | Pestañas de convocatorias, cargos y configuración de ofertas/áreas. Listado por gestión, estado y tipo, detalle con plazas, materia y porcentajes. Consultar `/convocatorias`, detalle y catálogo protegido `/cargos`. Para autoridad, formularios de alta/edición, asignación y baja de oferta o área permitida. Visitante solo ve catálogo vigente. |
| `/postulaciones` · CU3 | Selección dependiente convocatoria/oferta, modalidad, descripción y PDF inicial. `GET/POST /postulaciones`, detalle, `POST /postulaciones/{id}/expedientes` en estados permitidos y `GET /expedientes/{id}/descargar`. Tabla propia con modalidad, estado y puntajes, acceso a checkout para PENDIENTE_PAGO. Autoridad filtra todas y descarga. Evaluador consulta asignadas por su flujo de evaluación. |
| `/evaluacion` · CU4–CU5 | Seleccionar convocatoria y postulación con `GET /postulaciones`. Excluir pendientes de pago de evaluación, con aviso. Consultar/crear asignaciones con `/evaluacion/asignaciones/{id}` y `/evaluacion/asignar`. La autoridad elige un evaluador activo del catálogo de usuarios. Checklist `/evaluacion/requisitos`, habilitar/inhabilitar solo autoridad, méritos y examen. Selector con áreas de la oferta o general y nota 0–100. Refrescar puntajes al guardar. |
| `/ranking` · CU6 | Selector y `GET /ranking/{codigo}`. Tabla por cargo, cupo, posiciones, puntajes y estado de corte. Autoridad con escritura resuelve el empate en un formulario de orden y justificación y asigna/revoca mediante `/ranking/desempate` y `/ranking/adjudicar`. Deshabilitar altas por cupo o empate y mantener revocación aplicable. |
| `/pagos` y checkout · CU9 | Métodos, planes, historial y cuotas expandibles. `/pagos/metodos` permite alta, predeterminado y borrado propios. `/pagos/planes` permite leer activos y a autoridad crear/actualizar según API. `POST /pagos/procesar` desde la postulación, `POST /pagos/cuotas/{id}/pagar` desde historial y `GET /pagos/transacciones/{id}/comprobante` para modal imprimible. Tras confirmación refrescar historial y estado académico. |
| `/usuarios` · CU1 | Buscar por CI, registro, nombres, apellidos o correo, filtrar por rol/activo y consultar `GET /usuarios`. Formulario de alta/edición, selector con `GET /roles` y switch PATCH de estado según permiso. |
| `/auditoria` · CU7 | Resumen con logins exitosos/fallidos, denegaciones y top recursos. Filtros acción, entidad, IP, fechas, CI y texto. Tabla paginada con fecha, actor o correo de intento, IP, acción y recurso. Abrir detalle JSON saneado. Endpoints `GET /auditoria` y `GET /auditoria/resumen`. |

## 5. Requisitos EARS

| ID | Requisito | Trazabilidad |
| --- | --- | --- |
| RF-01.1 | Cuando un actor ingrese, renueve o cierre su sesión, la SPA debe representar el estado Sanctum y construir navegación y permisos vigentes. | OBJ-01, RB-01, RB-02, RB-04 |
| RF-01.2 | Cuando cambien las preferencias o la hora local, la SPA debe aplicar tema, modo, escala y contraste, persistiendo los valores soportados. | OBJ-01, RB-03 |
| RF-01.3 | Cuando un actor busque o navegue, la SPA debe entregar resultados autorizados y mostrar el contador de ruta/sitio confirmado. | OBJ-01, RB-04, RB-05 |
| RF-02.1 | Cuando se consulte o gestione el catálogo académico, la SPA debe renderizar ofertas/áreas y aplicar permisos y validación. | OBJ-02, RB-06, RB-08 |
| RF-02.2 | Cuando se consulte, descargue o actualice un PDF, la SPA debe aplicar el contrato de archivo público o privado y mostrar datos o errores confirmados. | OBJ-02, RB-06, RB-07 |
| RF-02.3 | Cuando un actor postule, evalúe o adjudique, la SPA debe guiar el flujo permitido y reflejar estados, puntajes y conflictos del servidor. | OBJ-02, RB-06, RB-07, RB-08 |
| RF-03.1 | Cuando un actor gestione o realice pagos, la SPA debe usar planes, métodos e intentos de API y distinguir rechazo, conciliación y confirmación. | OBJ-03, RB-06, RB-09 |
| RF-03.2 | Cuando un usuario autorizado consulte estadísticas o auditoría, la SPA debe mostrar datos reales por rol con filtros y representación accesible. | OBJ-03, RB-04, RB-10 |
| RF-03.3 | Cuando una autoridad gestione usuarios, la SPA debe enviar datos válidos y mostrar el resultado de las escrituras autorizadas. | OBJ-03, RB-02, RB-06 |
| RF-04.1 | Cuando se prepare y cierre la entrega, debe verificarse localmente el build y la integración en ambas bases, dejar artefactos reproducibles y distinguir evidencias locales de comprobaciones remotas condicionadas. | OBJ-04, RB-01, RB-11 |

## 6. Criterios de aceptación y escenarios

| ID | RF | Dado / Cuando / Entonces |
| --- | --- | --- |
| SC-01.1.1 | RF-01.1 | Cinco cuentas demo / iniciar sesión y recargar / la SPA usa perfil y menú de API. POSTULANTE obtiene seis ítems y DECANO nueve. EVALUADOR navega a su bandeja autorizada. |
| SC-01.1.2 | RF-01.1 | Sesión perdida, token revocado, ruta ajena y login rechazado / abrir, recargar o cerrar sesión / 401 protegido limpia y lleva a login con base correcta, 403 conserva sesión y un login inválido muestra su error. Registrar un postulante nuevo con CI textual y confirmación de contraseña. |
| SC-01.2.1 | RF-01.2 | Vista pública y privada en móvil y escritorio / alternar tres temas, Día/Noche/Auto, escala y contraste / cambian tokens y atributos sin recarga, se mantienen foco y legibilidad y las opciones sobreviven al refresco. Probar 05:59, 06:00, 17:59 y 18:00 y límites 85–130 %. |
| SC-01.3.1 | RF-01.3 | Catálogo y resultados de dos búsquedas concurrentes / escribir INF513, cambiar término y elegir resultado / hay cuatro categorías, debounce, se ignora el resultado anterior y se abre el registro autorizado. Probar vacío, fallo y teclado. |
| SC-01.3.2 | RF-01.3 | Contador conocido / navegar desde login a otra vista y volver / cada entrada incrementa su ruta una vez y muestra el total. Una query distinta en la misma ruta no muta y un reintento de lectura tras timeout no incrementa. |
| SC-02.1.1 | RF-02.1 | Visitante y autoridad / abrir convocatorias, filtrar, inspeccionar ofertas y configurar cargo y área / público ve vigentes; autoridad crea/edita y recibe 409 ante exceso. |
| SC-02.2.1 | RF-02.2 | Normativa activa y expediente privado / visitante y postulante descargan normativa, autoridad reemplaza y un actor ajeno solicita expediente / los tres PDF activos se descargan, cambia la versión y el ajeno recibe error legible sin archivo. Probar archivos grandes y respuesta de integridad. |
| SC-02.3.1 | RF-02.3 | Oferta vigente y costo positivo / postulante elige cargo, sube PDF y luego intenta duplicar / se muestra PENDIENTE_PAGO, el expediente se descarga al titular y el segundo envío no crea otra postulación. |
| SC-02.3.2 | RF-02.3 | Postulación registrada y evaluadores por alcance / asignar, calificar requisito, habilitar y registrar 80 de mérito y 90 de examen / se muestran permisos correctos y puntaje 86.00 confirmado. Probar área ponderada, acceso ajeno y pago pendiente. |
| SC-02.3.3 | RF-02.3 | Empate exacto en el corte / intentar adjudicar, resolver con grupo completo, asignar y revocar / la SPA muestra bloqueo, respeta prioridad, actualiza estado GANADOR y luego HABILITADO. Un cambio concurrente recibe 409 y recarga el ranking. |
| SC-03.1.1 | RF-03.1 | Postulante pendiente con método 4242 / paga contado y un plan de dos cuotas en expedientes distintos / ve REGISTRADA tras primer abono, paga última cuota, observa historial y abre comprobante imprimible con referencia. |
| SC-03.1.2 | RF-03.1 | 0002 y un intento con confirmación incierta / sufre rechazo y luego reanuda tras recargar / 402 muestra rechazo y el estado no avanza. En la operación incierta se conserva la clave y no aparece otro cobro. Probar 409, cuota VENCIDA, método predeterminado y titularidad. |
| SC-03.2.1 | RF-03.2 | Métricas, visitas y un LOGIN_FAIL generado / decano consulta dashboard y auditoría / gráficos concuerdan con la API y filtro muestra la fila. Postulante y evaluador no ven datos institucionales restringidos. |
| SC-03.3.1 | RF-03.3 | Autoridad con permisos / filtra, crea usuario con CI de ceros iniciales, edita y cambia estado / conserva CI, carga roles reales, refleja persistencia y muestra 422 por duplicidad y 403 cuando corresponda. |
| SC-04.1.1 | RF-04.1 | Instalación limpia con recursos locales / compilar y validar las bases local y de producción / existe dist sin advertencias críticas, rutas directas y recursos cargan, API JSON y descargas llegan a Laravel y el navegador completa ambos recorridos demo. Si falta acceso a TecnoWeb, registrar la comprobación remota pendiente y el resultado local observado. |
| SC-04.1.2 | RF-04.1 | Cierre formal / revisar árbol, remoto e historial disponibles, README, documentación y extraer tarball / la entrega registra fecha y hora observadas, pasos reproducibles, esquema, cuentas demo, estado de publicación y artefacto sin dependencias instaladas ni secretos. Sin metadatos Git, registrar esa circunstancia y verificar el contenido local listo para integrar al remoto del proyecto. |
| SC-04.1.3 | RF-04.1 | Recursos locales de normativa y pago disponibles / ejecutar pruebas automatizadas de navegador y API / identificar los tres PDF y el modo usados, comprobar los resultados y registrar como condicionadas las verificaciones con originales o cuenta Stripe Test externa cuando falten. |

## 7. Integraciones, calidad y criterios de cierre

1. **Build.** Ejecutar `npm run build` desde `frontend/` y verificar
   `dist/`. Comprobar activos, navegación directa y API en la base local
   y en la subcarpeta de entrega. Probar CORS local y manejo de blob.
2. **Navegador y accesibilidad.** Verificar SC-01.2.1 en móvil y escritorio.
   Probar foco, teclado, lector de etiquetas/estados y contraste de texto
   clave. Registrar tamaños y evidencia visual en ejecución.
3. **Recorrido POSTULANTE.** Menú de seis ítems, tres descargas normativas,
   búsqueda y alta con PDF privado, contado y dos cuotas, comprobante y
   contador. Confirmar estados y montos contra PostgreSQL.
4. **Recorrido DECANO.** Menú de nueve ítems, nueva versión normativa,
   evaluación con puntajes, empate, adjudicación y revocación, LOGIN_FAIL,
   auditoría y dashboard. Probar permisos de EVALUADOR y acceso ajeno.
5. **Regresión y entrega.** Ejecutar `php artisan test` de Fases 1–3 en
   PostgreSQL desechable y pruebas automatizadas de navegador y API con
   los documentos normativos y el modo Stripe Test, simulado o controlado
   disponible localmente. Registrar archivos y modo usados. Si faltan
   originales o cuenta externa de Stripe Test, dichos controles quedan
   condicionados a su disponibilidad. Validar configuración TecnoWeb,
   árbol listo para commit/push, documentación y extracción del tarball
   conforme a RB-11. Registrar fecha efectiva al cerrar. El plan debe
   prever reversión del build/configuración conservando la bitácora y los
   intentos de cobro. Pruebas de Fase 4 en `NOT_RUN`.

## 8. Registro de inferencias y decisiones

| ID | Hallazgo | Clasificación | Origen | Acción |
| --- | --- | --- | --- | --- |
| INF-01 | El backend ya entrega endpoints y pruebas de los tres módulos | HECHO | Fases 1–3 verificadas | Integrar API y preservar sus permisos, datos y errores. |
| INF-02 | El perfil admite tema y booleano de oscuridad | HECHO | Fase 1 y endpoint de preferencias | Overlay local para Auto, escala y contraste. |
| INF-03 | Recargar en subcarpeta puede desalinear router, activos y visitas | DERIVADO | Fase 4 §§1, 4, 6 | Aplicar base de SPA y URI lógica coherentes. |
| INF-04 | Recarga o timeout puede provocar un segundo intento de pago | DERIVADO | INV-CAL-05 y Fase 3 | Conservar y reusar clave del intento y mostrar resultado incierto. |
| INF-05 | Un blob de error puede contener JSON y hay documentos privados | DERIVADO | Fases 2–3 | Recuperar mensaje de error e impedir enlaces estáticos a expedientes. |
| INF-06 | La fuente pide historia por fases y la copia no muestra metadatos Git | HECHO | Entorno revisado, Fase 4 §6 y aclaración 1 | Verificar árbol y paquete, y registrar historia y remoto solo cuando sean comprobables. |
| INF-07 | El cierre local se puede verificar aunque falten recursos externos | HECHO | Aclaraciones 2–4 | Registrar fecha efectiva, evidencia local y dependencias remotas o comprobaciones externas condicionadas. |

## 9. Trazabilidad y resultado de revisión

Los objetivos, reglas y requisitos enlazan con los escenarios de §6.
Los cinco controles de §7 cubren la verificación de build y recorridos de
Fase 4 §6 junto con regresión, despliegue y artefactos de entrega.

**2026-11-26 · Revisión funcional v2 · APPROVED.** Las cuatro aclaraciones
directas del solicitante cierran las dependencias de alcance del borrador.

| Decisión | Resultado revisado |
| --- | --- |
| 1. GitHub | Verificar el árbol, documentación y tarball y dejarlos listos para commit y push al remoto configurado cuando esté disponible. |
| 2. Fecha | Registrar la fecha efectiva al cierre formal con hora local de La Paz. La fecha de esta revisión identifica solo la revisión. |
| 3. TecnoWeb | Preparar y verificar localmente build y configuración de producción. Si faltan credenciales o acceso, consignar la publicación y prueba remotas como pendientes de entorno. |
| 4. Recursos externos | Verificar navegador y API con los PDF y el modo de pago disponibles. Originales definitivos o Stripe Test externo quedan condicionados a disponibilidad. |

Los contratos de sesión, RBAC, archivos privados y reanudación de intentos
se conservan. La evidencia de Fase 4 está en `NOT_RUN`. En el cierre, el
responsable revisará integridad del artefacto, confidencialidad de expedientes
y la prueba de reanudación de pagos. Las comprobaciones de publicación o
recursos externos se registran según lo observado.
