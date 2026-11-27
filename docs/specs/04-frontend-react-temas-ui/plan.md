# Plan técnico de Fase 4 — SPA, integración y entrega

Status: APPROVED
Version: 1
Spec-SHA256: 4668a6100746f66db56e0f7aa2afe4aeafd65a52a95ed11efc40a31da4437411
Constitution-SHA256: 08c2fda401a771bb4bf831f93540ca32a6577c9502e55d75ba14d259577801d2

## 1. Arquitectura y decisiones

Revisión documental del 2026-11-26. Entradas [spec v2](spec.md),
[documento de Fase 4](../../sdd/04_FRONTEND_REACT_TEMAS_UI.md),
[reglas globales](../../../AGENTS.md), [constitución v1](../../constitution.md),
[API académica](../../../backend/routes/api.php) y
[API de pagos y auditoría](../../../backend/routes/pagos.php).
El backend Laravel/Sanctum consume PostgreSQL. Las [Fases 1](../01-base-de-datos-y-modelos/tasks.md),
[2](../02-api-rest-y-reglas-negocio/tasks.md) y
[3](../03-pagos-stripe-y-auditoria/tasks.md) tienen evidencia de ejecución.
La copia aún carece de `frontend/`, assets gráficos de la SPA y metadatos Git.

| ID | Decisión |
| --- | --- |
| PLAN-01 | React con TypeScript, Vite, Tailwind, React Router, Axios, Lucide y Recharts según el stack aprobado. TypeScript tipa contratos y errores sin cambiar el comportamiento de API. Usar lockfile y dependencias locales, con npm para scripts reproducibles. |
| PLAN-02 | Layout público/protegido, contexto de sesión y catálogo estático de rutas conocidas. Las entradas visibles y permisos de escritura llegan de `/menu`; el catálogo solo resuelve componentes y guardas. |
| PLAN-03 | Reutilizar el cliente HTTP, validación y tratamiento de blob para los recorridos académicos, administrativos y normativos. Confirmar contra la API antes de cambiar estado de UI. |
| PLAN-04 | Persistir una reserva de cliente de pago por ambiente, actor y obligación. Reanudar con la misma carga y clave hasta un resultado confirmado, con idempotencia exigida por Laravel. |
| PLAN-05 | Usar tres temas y tokens semánticos con modo Día/Noche/Auto y controles de accesibilidad. El modo, escala y contraste se aplican de inmediato y se sincronizan solo en los campos de perfil soportados. |
| PLAN-06 | Unificar la configuración de ruta base de assets y router. Verificar frontend y backend reales mediante Playwright, más build y extracción del paquete de entrega. |

## 2. Alcance físico de cambios

| Operación | Ruta prevista |
| --- | --- |
| CREATE | `frontend/package.json`, lockfile, `vite.config.ts`, `tsconfig*.json`, configuración Tailwind/PostCSS y `.env.example`. |
| CREATE | `frontend/src/app/` para router y providers, `src/api/` para Axios y DTO, `src/layout/` para shell, cabecera, sidebar y pie; `src/features/` para las vistas y `src/styles/` para tokens. |
| CREATE | `frontend/playwright.config.ts` y `frontend/tests/e2e/` con fixtures reproducibles y scripts npm de build, typecheck y E2E. |
| CREATE / MODIFY | Configuración documentada de despliegue, `README.md`, `docs/DOCUMENTACION_TECNICA.md` y `docs/operations-guide.md` para recorridos y recuperación. Crear el tarball en el cierre. |
| REUSE | Rutas, middleware, seeds y pruebas de `backend/`. Revisar allí compatibilidad de base, CORS y entrega privada de PDF en el entorno de integración. |

Usar un contexto para sesión y uno para preferencias. Mantener estado
de formularios local a la vista y filtros/selección compartibles en query.
Separar adaptadores HTTP por dominio cuando agruparlos simplifique las
vistas. No se prevén cambios de esquema, de autenticación o de pagos para
construir la SPA.

## 3. Persistencia e integraciones

### Sesión y estado del cliente

Configurar una instancia Axios por origen API confiable. Leer
`VITE_API_URL`, incluir `Accept: application/json` y adjuntar Bearer solo a
esa API. Restaurar desde `localStorage` como estado provisional y solicitar
en paralelo `GET /auth/me` y `GET /menu`. Mientras se comprueba, cargar el
shell sin controles protegidos. Guardar la respuesta actual. Si hay fallo
de red mostrar reintento; un 401 protegido limpia valores de sesión y
navega a login con una sola transición. 403 conserva sesión y muestra
denegación. El 401 de login se muestra en el formulario. Aislar solicitudes
y caché por generación de sesión para ignorar respuestas de la cuenta
anterior tras logout o cambio de usuario. El retorno poslogin acepta solo
rutas internas autorizadas. `POST /auth/logout` revoca el token actual y
la limpieza local quita usuario/token/menú sin borrar la reserva de un
intento incierto que debe poder retomarse al volver a la misma cuenta.

Usar una unión discriminada `ApiResult<T>` para éxito y errores, con
mapa de errores por campo. El estado de espera impide doble envío. Los
campos inválidos se mantienen para corregir. Volver a consultar los
recursos relacionados después de un cambio confirmado o un 409 que
indique datos obsoletos. Evitar reintentos automáticos de POST. Laravel
conserva las 22 tablas de dominio, la extensión durable de intentos y los
controles de concurrencia y auditoría. Usar los tipos de transporte reales
de la API, incluidos CI textual y decimales que puedan llegar como cadena.

### PDF, búsqueda y visitas

- PDF público mediante `GET /documentos/{codigo}/descargar`. Para expedientes,
  usar únicamente `GET /expedientes/{id}/descargar` con Bearer y blob.
  Comprobar estado y tipo de contenido, construir URL de objeto temporal
  con nombre de archivo saneado y revocarla al finalizar. Si el blob es
  JSON de error, leerlo y pasar 401/403/404/409 al manejo habitual. No
  conservar blobs de expedientes en caché persistente ni usar URL de disco.
  Validar PDF y tamaño (5 MiB expedientes, 15 MiB normativa) antes de
  `FormData`. El servidor sigue comprobando bytes, integridad y autorización.
- Búsqueda global autenticada con debounce de 300 ms y mínimo dos
  caracteres. Cancelar consultas superadas y comprobar que la respuesta
  coincide con término y sesión vigentes. Mapear ruta de API a destinos
  internos conocidos y conservar código/ID mediante query para abrir el
  registro. El resultado de postulación de EVALUADOR conduce a
  `/evaluacion` con selección asignada, de acuerdo con su menú vigente.
- Mantener el pie en el shell público y privado. Registrar una vez por
  entrada al pathname lógico, también en recarga y navegación de retorno.
  Deduplificar efectos repetidos en el mismo ciclo de navegación, sin
  contar cambios de query o montajes de layout. Ignorar respuestas de
  vistas abandonadas. Tras timeout de POST, consultar por GET y obtener
  el total del conjunto de contadores si el GET por ruta no lo entrega.
  Mostrar indisponibilidad si no hay valores confirmados.

### Intentos de pago

Persistir antes del POST un registro mínimo en `localStorage` con actor
(CI), ambiente API, tipo e ID de obligación, clave opaca UUID y payload
normalizado de IDs/código de plan. Nunca incluir token, PAN, CVV,
referencia privada del proveedor ni datos de formulario de tarjeta.
Si el almacenamiento falla antes de reservar, informar y detener el envío.
Mantener la carga fija aunque cambie el método predeterminado o el
usuario vuelva a abrir el modal. Cargar solo registros del actor y
ambiente activos. Bloquear dobles clics e informar solicitudes en
curso. Para concurrencia entre pestañas, coordinar el registro local
cuando la plataforma lo permita. Una carrera que alcance Laravel se
resuelve por los bloqueos e índices de la Fase 3.

| Resultado | Acción de UI |
| --- | --- |
| 200/201 confirmado | Mostrar referencia y actualizar historial, cuotas y postulación; cerrar la reserva local del intento. |
| 402 rechazo definitivo | Mostrar el mensaje, cerrar la reserva y permitir que el usuario inicie otro intento con una clave nueva. |
| Timeout, pérdida de conexión o 409 pendiente | Conservar la reserva y ofrecer «Reanudar pago» con el mismo POST y la misma clave. Mostrar pendiente de confirmación y consultar historial sin emitir otro cobro. |
| 409 de estado o de clave incompatible | Mostrar el conflicto y refrescar datos. Conservar la reserva mientras el resultado siga incierto. Evitar crear una segunda clave como recuperación automática. |
| 401 / 403 / 422 | Aplicar sesión, denegación o errores de campo. Evitar eliminar una reserva incierta por un error de acceso o validación. |

## 4. Contratos frontend/backend y guardas

La tabla contiene las **11 rutas de pantalla**. El router puede usar un
redirect inicial y una vista de no encontrado como infraestructura.
Rutas HTTP relativas a `VITE_API_URL` ya incluyen el prefijo por configuración.

| Ruta SPA | Guarda y flujo API |
| --- | --- |
| `/login` | Pública. Correo y contraseña a `POST /auth/login`. Tarjeta discreta con las cinco cuentas demo identificadas en entorno de evaluación. Carga inicial de perfil y menú y redirección según permiso. |
| `/register` | Pública. `POST /auth/register` de postulante, CI textual, datos personales y confirmación validada en cliente. Mostrar errores 422 y establecer sesión al confirmar. |
| `/dashboard` | Sanctum + MENU_DASHBOARD. `GET /dashboard/estadisticas` entrega series académicas, financieras y de acceso según rol. Renderizar solo KPI/series presentes. |
| `/documentos` | Pública, lectura de normativa activa. Autoridad y MENU_DOCUMENTOS escritura crean/reemplazan por multipart. Volver a consultar versión, fecha y autor tras confirmar. |
| `/convocatorias` | Pública para catálogo vigente. Con menú ver filtros, detalle y, donde corresponda, `/cargos`. Autoridad y escritura crean/actualizan convocatoria, cargo, ofertas y áreas, y retiran oferta/área según las rutas existentes. Estado 409 conserva datos de formulario y refresca disponibilidad. |
| `/postulaciones` | Sanctum + MENU_POSTULACIONES. Tabla propia o de autoridad. POSTULANTE crea multipart, sube adjuntos en estados habilitados y abre checkout en PENDIENTE_PAGO. Mostrar detalle y blobs según titularidad. EVALUADOR usa su bandeja en `/evaluacion`. |
| `/evaluacion` | Sanctum + MENU_EVALUACION. Leer alcance con `GET /postulaciones`. Autoridad asigna desde `GET /usuarios?rol=EVALUADOR&activo=true`. Checklist, cambios de habilitación y notas según rol/asignación con `/evaluacion/*`. Refrescar puntajes y versión del backend. |
| `/ranking` | Sanctum + MENU_RANKING. `GET /ranking/{codigo}` por convocatoria y cargo. Autoridad escribe desempate y adjudicación/revocación. Calcular el grupo del corte usando plazas, posición y tupla igual en la respuesta; enviar IDs completos con justificación y volver a cargar ranking. |
| `/pagos` | Sanctum + MENU_PAGOS. Métodos propios, planes activos, historial filtrable para autoridad, pago de cuota por titular y comprobante JSON imprimible. Gestionar creación/actualización de planes mediante POST/PUT disponibles. |
| `/usuarios` | Sanctum + MENU_USUARIOS. Listado y filtros, catálogo de roles, alta, edición y estado mediante `/usuarios` y `/roles`. Validación por campo y protección de autodesactivación del backend. |
| `/auditoria` | Sanctum + MENU_AUDITORIA y rol autorizado. `GET /auditoria` paginado y `GET /auditoria/resumen`. Filtros y detalle saneado. |

La cabecera usa `GET /busqueda`, el pie `POST /visitas/registrar` y
`GET /visitas`, el panel `PATCH /auth/preferencias`. El checkout
consume `POST /pagos/procesar` y el historial
`POST /pagos/cuotas/{id}/pagar`. Conservar JSON español uniforme y las
capacidades de las Fases 1–3. Mostrar solo acciones aplicables según
`puede_escribir`, rol, propiedad/ámbito y estado visible; toda mutación
se autoriza y revalida en backend.

## 5. Flujos y estados

1. **Postulante.** Login → menú → convocatoria vigente → oferta y PDF
   inicial → postulación → checkout. Con primer abono confirmado,
   refrescar estado a REGISTRADA y abrir historial o volver al detalle.
   Pagos inciertos retoman la clave al volver. Cuota vencida sigue
   pagable por su titular. Una descarga rechazada no produce archivo.
2. **Autoridad académica.** Configurar convocatoria, cargos, cupos
   y áreas. Actualizar normativa. Elegir postulación, asignar y revisar
   requisitos, habilitar y calificar. El ranking distingue corte
   pendiente, resuelto y ganador con texto. Resolver el grupo completo,
   adjudicar o revocar y refrescar estado. Con cupo lleno o empate
   pendiente se bloquea asignar, pero se mantiene la revocación aplicable.
3. **Evaluador.** Acceder al detalle de asignadas desde evaluación o
   búsqueda. Consultar expedientes permitidos, registrar requisitos,
   méritos o examen según tipo y mostrar el resultado de backend.
   Ocultar identidades anónimas según DTO de ranking.
4. **Seguimiento institucional.** Filtrar usuarios y auditoría,
   consultar dashboard y acceder a resultados relevantes con navegación
   interna. Los gráficos consumen KPI/series reales y el resumen conserva
   filtros/selección al consultar detalles.

Cada vista tiene carga, vacío, fallo con recuperación y confirmación.
Los formularios distinguen error local de 422 en campo, preservan valor
al corregir y avisan antes de descartar el borrador cuando hay cambios.
Los modales gestionan ciclo de foco, Escape y retorno al control
disparador. Un 409 que modifica cupo/estado vuelve a leer la vista.

## 6. Diseño visual e interacción

Aplicar la guía `extended` con dirección institucional FICCT/UAGRM.
Priorizar la convocatoria y el estado académico en las primeras líneas
de cada vista. Adultos usa azul marino y rojo institucional sobre
superficies neutras. Jóvenes usa índigo y cian con tarjetas más redondeadas.
Niños usa naranja y esmeralda, controles amplios y bordes suaves.
Conservar los colores, radio y fondos día/noche de Fase 4 §3.2 como
referencia. Usar Inter local o `system-ui` para adultos y una familia
redondeada local o del sistema para niños. Evitar dependencias críticas
de fuentes o imágenes remotas.

Usar títulos jerárquicos, espacio regular de 4/8/16/24/32 px, superficies
neutras y estados semánticos legibles. En escritorio sidebar con nombre de
módulo y navegación activa, cabecera con búsqueda prominente y contenido
central. En móvil sidebar como panel desplegable, cabecera compacta,
filtros plegables y listas o tablas con región accesible de desplazamiento.
El pie mantiene visibles los dos contadores. Sin assets institucionales
autorizados, usar identidad textual  FICCT–UAGRM e iconos Lucide.

Usar tokens `--bg-app`, `--bg-surface`, `--text-primary`,
`--text-secondary`, `--accent`, `--accent-hover` y `--border-color`
con radios y familia por tema. Aplicar `data-theme`, `data-mode`,
`data-contrast` y escala raíz. Alto contraste sustituye superficie,
texto, acento y borde por negro/blanco/amarillo conforme a RB-03.
Verificar foco visible, distinción sin depender del color, etiquetas
explícitas, enlace de salto al contenido, regiones de estado y contraste.

Persistir tema/escala/contraste y Día/Noche/Auto localmente. Auto cambia
en 06:00 y 18:00 y se reevalúa al volver a una pestaña. Escala 85–130 %
con pasos de 10, límite y reset. Con sesión, sincronizar tema y booleano
oscuro de forma ordenada vía PATCH y aplicar el perfil restaurado sin
perder Auto si ya era la opción local. Las opciones exclusivas del
navegador permanecen locales.

| Vista | Composición y estados a revisar |
| --- | --- |
| Login y registro | Formularios de una columna. Credenciales demo discretas y errores de campo anunciados. |
| Catálogos y normativa | Tarjetas para selección inicial, detalle más amplio para ofertas y áreas, filtros visibles en tablas operativas y estados de descarga. |
| Postulación y evaluación | Formulario con selección dependiente; panel o vista dividida para expedientes, requisitos y notas, apilada en móvil. |
| Ranking y pagos | Datos por oferta y cuotas expandibles. Formularios breves de confirmación y desembolso; estado persistente para conciliación incierta. |
| Dashboard, auditoría y usuarios | KPI legibles, Recharts adaptativo con resumen textual o tabular, filtros y paginación sin esconder acciones de teclado. |

## 7. Cortes verticales

| Corte | Demostración integrada |
| --- | --- |
| 1. Acceso y navegación | Build inicial, sesión, menú, guardas, perfil, temas, búsqueda y pie. |
| 2. Catálogo y expediente | Normativa, convocatorias, cargos, ofertas y áreas, alta y descarga de expediente. |
| 3. Gestión y resultado académico | Usuarios, evaluaciones, requisitos, notas, ranking, desempate y adjudicación. |
| 4. Pagos y seguimiento | Checkout, métodos, planes, cuotas, reanudación, comprobante, dashboard y bitácora. |
| 5. Entrega | Build con base de TecnoWeb, recorridos automatizados, documentación y tarball verificado. |

## 8. Verificación

Preparar scripts `npm run typecheck`, `npm run build` y
`npm run test:e2e`. Fijar dependencias y usar `npm ci`. Build de local con
`VITE_BASE_PATH=/` y build de entrega con
`VITE_BASE_PATH=/inf513/grupo09sa/proyecto2/` y
`VITE_API_URL=https://www.tecnoweb.org.bo/inf513/grupo09sa/proyecto2/api`.
Vite reescribe activos y React Router usa el mismo `basename`.
Configurar servidor para enrutar primero `/api` a `backend/public` con
preservación de Bearer y después activos SPA y fallback a `index.html`
para navegación. Documentar la versión PHP compatible, límites multipart,
configuración `DB_SCHEMA=grupo09sa`, rutas, secretos por entorno y
bloqueo del almacenamiento privado. El rollback recupera build y
configuración anterior conservando PostgreSQL y los intentos de cobro.
[Base pública de Vite](https://vite.dev/guide/build),
[BrowserRouter](https://reactrouter.com/api/declarative-routers/BrowserRouter).

En local ejecutar un montaje equivalente de subcarpeta. Para pruebas con
backend local en modo producción usar la base de rutas de TecnoWeb y una
URL API local o un proxy de prueba. Verificar también las URLs generadas
por la build final con la configuración real de entrega. Probar recarga
directa, fallo 404 de API, assets, CORS, blobs y un 401 sin perder el
prefijo. El acceso remoto pendiente se registra como tal.

Playwright inicia frontend/build servido y Laravel con PostgreSQL
desechable, datos demo autorizados y fixtures de convocatoria vigente,
requisitos y un empate en el corte. Usar contextos independientes por rol
y pruebas de mutación serializadas o bases de prueba aisladas. Registrar
PDF y modo Stripe usados. Para timeout, usar el flujo real en simulación,
capturar y ocultar la primera respuesta tras procesarla y reanudar desde
el navegador después de recarga. Afirmar clave y carga idénticas y un
solo cobro/estado en la API. Complementar con pruebas API, sin usar mocks
como evidencia de un recorrido integrado. [Servidores de prueba de Playwright](https://playwright.dev/docs/test-webserver).

| Evidencia | Comprobación |
| --- | --- |
| Postulante | Login de seis ítems, búsqueda INF513, tres PDF normativos, PDF privado, contado y dos cuotas, rechazo, reanudación, comprobante y pie. |
| Decano | Login de nueve ítems, versión normativa, catálogo, requisitos y notas, empate en el corte, adjudicación/revocación, auditoría con LOGIN_FAIL y gráficos. |
| Accesibilidad | Revisar a 390×844 y 1440×900. Comprobar lectura de campos/errores, foco y teclado, escala y contraste, bordes del modo Auto, menú móvil y overflow. Guardar capturas o trazas saneadas. |
| Regresión API | Desde backend, `php artisan test` en PostgreSQL desechable con `FASE1_DB_DESECHABLE=1`. Confirmar cuarentena de credenciales y PDF de prueba y aislamiento por rol. |
| Artefactos | Ejecutar `git status --short` y cotejar remoto/historia cuando existan metadatos, sin imprimir credenciales en URLs. Revisar árbol publicable, README y documentación. Extraer tarball a directorio aislado, cotejar inventario/hash, exclusiones y plantillas. Registrar la fecha efectiva local de La Paz con offset al cierre formal. |

La preparación de GitHub no publica por sí sola. Documentar cuando
falten el remoto, acceso a TecnoWeb, PDF oficiales o cuenta de Stripe
Test externa, y conservar evidencia local distinguible. Verificar los
entregables y los cinco controles de cierre de la spec de acuerdo con
los recursos disponibles. Ejecución funcional de Fase 4 `NOT_RUN`.

Vincular desde la raíz:

```powershell
python .sdd/tools/sdd_validate.py bind docs/specs/04-frontend-react-temas-ui --artifact plan
```

Ejecutar `check` sobre el módulo tras crear y vincular `tasks.md`.

## 9. Trazabilidad y riesgos

| Diseño | Reglas y requisitos | Escenarios |
| --- | --- | --- |
| PLAN-01, PLAN-02 | RB-01, RB-02, RB-04, RB-05, RF-01.1, RF-01.3 | SC-01.1.1, SC-01.1.2, SC-01.3.1, SC-01.3.2 |
| PLAN-05 | RB-03, RF-01.2 | SC-01.2.1 |
| PLAN-03 | RB-06, RB-07, RB-08, RB-10, RF-02.1, RF-02.2, RF-02.3, RF-03.2, RF-03.3 | SC-02.1.1, SC-02.2.1, SC-02.3.1, SC-02.3.2, SC-02.3.3, SC-03.2.1, SC-03.3.1 |
| PLAN-04 | RB-09, RF-03.1 | SC-03.1.1, SC-03.1.2 |
| PLAN-06 | RB-01, RB-11, RF-04.1 | SC-04.1.1, SC-04.1.2, SC-04.1.3 |

Antes de cerrar, revisar en navegador permisos por URL, recursos
privados, uso de la misma clave tras timeout y exposición de secretos
en frontend compilado, trazas y tarball. Mantener observabilidad del
backend y del cierre sin registrar datos personales o claves. Las
pruebas remotas dependen del acceso acordado en spec v2.
