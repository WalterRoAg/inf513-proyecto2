# Especificación de la Fase 3 — Pagos, auditoría, estadísticas y visitas

Status: APPROVED
Version: 2
Risk: crítico

## 1. Objetivo, contexto y alcance

Entregar CU9 para pagar inscripciones al contado o en cuotas, CU7 para
consultar la bitácora y CU8 para ampliar el dashboard con datos financieros
y de acceso. Conservar el contador público persistente que ya opera en
Fase 2. La SPA de Fase 4 consumirá los contratos, incluido el comprobante
JSON para impresión. Los cobros de producción, reembolsos y gestión de
disputas quedan fuera del alcance definido para esta fase.

Fuentes [Fase 3 §§1–5](../../sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md),
[reglas globales](../../../AGENTS.md), [constitución v1](../../constitution.md),
[SQL canónico](../../../database/schema_completo.sql), [Fase 1 verificada](../01-base-de-datos-y-modelos/tasks.md)
y [Fase 2 verificada](../02-api-rest-y-reglas-negocio/tasks.md).

El backend ya tiene Sanctum, control de cuenta activa, RBAC, entidades de
pago, planes demo, registro de auditoría, dashboard académico y visitas
atómicas. El estado inicial de una postulación con costo es `PENDIENTE_PAGO`.
La fase añade contratos de pago y consulta de bitácora a las rutas existentes.
[Rutas](../../../backend/routes/api.php),
[dashboard](../../../backend/app/Http/Controllers/DashboardController.php),
[contador](../../../backend/app/Http/Controllers/VisitaController.php).

| Objetivo | Resultado |
| --- | --- |
| OBJ-01 | Métodos propios y planes administrados con permisos efectivos. |
| OBJ-02 | Una sola inscripción cobrada y una sola liquidación por cuota, incluso con reintentos. |
| OBJ-03 | Historial, comprobantes y auditoría consultables sin exposición indebida de datos. |
| OBJ-04 | Agregados reales por rol e incremento persistente de visitas. |

## 2. Actores y permisos

| Actor | Alcance |
| --- | --- |
| POSTULANTE | Gestiona métodos propios. Paga inscripciones y cuotas autorizadas. Consulta solo su historial y comprobantes. Lee su dashboard. |
| ADMIN, DECANO, VICEDECANO | Gestionan planes y consultan transacciones y auditoría. Pueden iniciar el pago de inscripción con un método propio conforme a la fuente. La inscripción queda a nombre del postulante y se audita al operador. Para cuotas aplica exclusivamente la titularidad de la transacción. |
| EVALUADOR | Consulta su dashboard de asignaciones. Carece de acceso a pagos y auditoría en la matriz vigente. |
| Visitante | Conserva consulta e incremento de visitas según Fase 2. |

Pagos requieren Sanctum, cuenta activa y `MENU_PAGOS,read|write`.
Auditoría requiere autoridad y `MENU_AUDITORIA,read`. Dashboard requiere
`MENU_DASHBOARD,read`. Verificar pertenencia por recurso antes de consultar
o cobrar. El listado de métodos siempre está acotado al usuario autenticado,
también cuando es autoridad.

## 3. Datos funcionales e invariantes

- **RB-01 · Contrato común.** Éxito JSON 200/201 con `{ok:true,mensaje,data}`.
  Los errores llevan `{ok:false,mensaje}`. Validación o duplicidad única usa
  422 con `mensaje:"Errores de validación"` y `errors` por campo. Usar 401
  para token ausente o inválido, 403 para cuenta inactiva o falta de permiso
  o pertenencia, 404 para recurso inexistente y 409 para conflicto de estado,
  incluido un cobro distinto sobre una inscripción o cuota ya pagada. Toda
  mutación POST/PUT/PATCH usa FormRequest y mensajes en español. El rechazo
  definitivo del proveedor devuelve 402. Un resultado incierto devuelve
  409 con mensaje de pago pendiente de conciliación. Un intento distinto
  sobre la misma obligación no confirmada también devuelve 409.
- **RB-02 · Métodos.** Admitir `TARJETA_STRIPE`, `QR` y `TRANSFERENCIA`.
  En tarjeta exigir marca de hasta 30 y cuatro dígitos finales como texto.
  Referencia Stripe opcional de hasta 120 caracteres, con `pm_sim_` y 16
  caracteres generados si falta en el modo simulado. `predeterminado` es
  booleano. Crear o marcar predeterminado desmarca los demás del mismo
  usuario de forma atómica. El borrado es propio, preserva historial y
  conserva referencias históricas aunque se desvincule el método. Nunca
  recibir o guardar PAN completo ni CVV. QR y transferencia pueden
  registrarse. Stripe Test exige un método de tarjeta compatible, y la
  simulación aplica la regla de RB-05 al método autorizado. El cliente
  puede seleccionar otro método propio para cuotas pendientes.
- **RB-03 · Planes.** Consultar activos. Crear con `cod_plan` único en
  mayúsculas, nombre, número entero de cuotas ≥1 y descripción. Editar
  nombre, descripción o activo. El calendario y los montos ya confirmados
  conservan sus valores aunque el catálogo cambie.
- **RB-04 · Importe y calendario.** Tomar el costo de la convocatoria,
  sin aceptar importe del cliente. Calculado en centavos, una cuota
  equivale al total. Si hay N cuotas, redondear costo/N a dos decimales para
  las primeras N−1 y ajustar todo residuo en la última. Exigir cuotas
  positivas y suma exacta igual al total. Usar la fecha local de creación
  del pago, según `fecha_pago` en `America/La_Paz`, como base fija:
  `fecha_vencimiento = fecha base + (numero_cuota - 1) × 30 días calendario`.
  La cuota 1 vence en esa fecha y se paga en el alta al confirmar el
  primer abono. Al consultar o procesar, persistir `VENCIDA` para toda
  cuota del ámbito consultado que siga `PENDIENTE` con vencimiento anterior
  a hoy. Una cuota que vence hoy conserva `PENDIENTE`. El cambio condicional
  preserva una cuota pagada concurrentemente.
- **RB-05 · Modos del proveedor.** Usar Stripe Test cuando se configure
  el modo y exista clave de prueba. Sin clave o con modo simulado, usar la
  pasarela simulada. En simulación, terminación `0002` produce rechazo con
  «Tarjeta rechazada por fondos insuficientes (simulación Stripe).» y las
  aprobaciones generan referencia `pi_sim_` más 20 caracteres alfanuméricos.
  Reflejar modo y referencia en resultados aplicables. Un fallo en modo
  Test no se convierte en aprobación simulada. Enviar a Stripe unidades
  menores enteras y confirmar éxito solo cuando el proveedor confirme
  el cobro. PostgreSQL registra `pago_transaccion.moneda = 'BOB'`; las
  cuotas heredan esa moneda. Stripe Test usa `STRIPE_CURRENCY` (`bob` por
  defecto); si BOB es incompatible con la cuenta, usar `usd` en prueba
  u otra moneda compatible configurada. Si la moneda difiere de BOB,
  usar una tasa de prueba explícita y verificable, sin asumir paridad.
  Fijar antes del envío la cotización, moneda y unidades menores exactas
  por intento, conservarlas para conciliación y compararlas con el
  proveedor antes de confirmar, sin cambiar el importe contable BOB.
  Sin cotización válida, rechazar la configuración de ese cobro sin invocar
  al proveedor. Un fallback posterior al envío exige certeza de que el
  primer intento no cobró. No cambiar moneda de un intento incierto.
- **RB-06 · Inscripción.** Exigir postulación `PENDIENTE_PAGO`, acceso
  autorizado, plan activo y método válido del actor. Registrar siempre
  `pago_transaccion.usuario_ci = postulacion.postulante_ci`; si interviene
  una autoridad, su CI queda como actor de auditoría. Si se confirma un
  contado, guardar transacción `PAGADO` y una cuota `PAGADA`. Si se
  confirma el primer abono de un plan múltiple, guardar transacción
  `PENDIENTE`, cuota 1 `PAGADA` y restantes `PENDIENTE`. En ambos casos
  la postulación pasa atómicamente a `REGISTRADA` con el primer cobro.
  Rechazo definitivo inicial deja transacción `FALLIDO`, sin cuotas ni
  cambio de postulación. Si el resultado es incierto, la transacción
  queda `PENDIENTE`, sin cuotas confirmadas y sin transición académica.
  Registrar el PaymentIntent cuando el proveedor haya entregado su ID.
- **RB-07 · Cuotas.** Cobrar el monto persistido de una cuota `PENDIENTE`
  o `VENCIDA` únicamente cuando el actor coincide con
  `pago_transaccion.usuario_ci`, incluida cualquier autoridad que
  consulte transacciones institucionales. Aceptar `metodo_pago_id` opcional
  de un método propio; al omitirlo usar el predeterminado propio. Un
  método ajeno devuelve 403 y la falta de predeterminado devuelve 422
  por campo, sin iniciar el cobro. Al confirmar, registrar
  `PAGADA`, timestamp y referencia del cobro de esa cuota. El total pasa
  a `PAGADO` solo si todas las cuotas están `PAGADA`. Un rechazo
  definitivo registra el intento `FALLIDO` y el evento de fallo, dejando
  la cuota elegible para un nuevo intento sin modificar cuotas ya pagadas
  ni el estado de la postulación. Un resultado incierto conserva la
  transacción `PENDIENTE`, el intento de cuota pendiente de conciliación
  y su PaymentIntent cuando se conozca.
- **RB-08 · Idempotencia y recuperación.** Una única inscripción exitosa
  por postulación y un único cobro confirmado por cuota. Identificar de
  forma durable cada intento lógico, su monto, moneda y alcance antes de
  iniciar el cobro. Un reenvío equivalente reutiliza el resultado o
  continúa el mismo intento. Si otro intento ocupa el recurso o una clave
  se reutiliza con parámetros diferentes, responder con conflicto. Un
  timeout, estado intermedio o commit incierto exige consultar al proveedor
  y reconciliar el mismo intento antes de autorizar un cobro nuevo.
  Si la respuesta se perdió antes de conocer el PaymentIntent, conservar
  la clave durable original para recuperarlo, sin inventar una referencia.
  Las acciones adicionales del proveedor se mantienen sin confirmación
  hasta obtener un estado verificable. Confirmar en forma atómica
  transacción, cuotas, estado académico y auditoría y conservar la
  coordinación con evaluación de Fase 2. Los reenvíos no duplican eventos
  de negocio de un intento. Los modelos actuales no prueban por sí solos
  esa unicidad ni conservan una referencia por cuota. El plan debe definir
  la evidencia durable y las garantías del proveedor.
- **RB-09 · Historial y comprobante.** Exponer transacción, moneda, importe,
  fecha, estado, referencia del proveedor y cuotas con montos, fechas y
  estados. Incluir plan, método resumido y postulación cuando corresponda.
  En comprobante incluir identificación permitida del postulante,
  convocatoria y cargo. El acceso se comprueba también por ID directo.
  Eliminar el método o desactivar el plan no borra el comprobante. Un
  comprobante de plan parcial distingue lo cobrado de lo pendiente.
- **RB-10 · Auditoría.** Conservar logins, IP, recurso y eventos vigentes de
  Fases 1–2, incluidos méritos y exámenes. Añadir `PAGO_EXITOSO`,
  `PAGO_FALLIDO` y `PAGO_CUOTA`, con actor, entidad, ID y metadatos
  permitidos. El listado histórico combina filtros, pagina a 20 por defecto
  y ordena por fecha descendente con desempate por ID. Buscar texto en
  correo de intento, recurso, acción o ID. Filtrar rango de fechas con
  límites del día local. El resumen devuelve conteos de logins exitosos,
  fallidos y denegaciones, recursos más frecuentes e IP con intentos
  fallidos recientes. Preservar acciones históricas y asociar entidad a
  nuevos eventos de calificación. Agregar conteos por acción, incluido
  `LOGIN_OK`, `LOGIN_FAIL` y acciones de postulación, pago y calificación
  registradas en la bitácora. Conservar el nombre almacenado para distinguir
  los eventos existentes, como `PAGO_EXITOSO` y `MERITO_CALIFICADO`.
  `top_recursos` se basa en la bitácora registrada. Las IP fallidas recientes
  usan los últimos siete días locales, incluido hoy. El top de rutas por
  visitas se calcula aparte sobre `visita_pagina`.
- **RB-11 · Dashboard.** Mantener el contrato académico vigente. Autoridad
  recibe `recaudacion_total_bob`, `total_visitas_sitio`, `pagos_por_estado`
  con estado/cantidad/monto, `paginas_mas_visitadas` con ruta/título/contador
  y `actividad_accesos_7_dias` con fecha/exitosos/fallidos. Los siete días
  locales incluyen hoy y días sin eventos con cero. El postulante agrega
  `mis_pagos_pendientes` y total de visitas a sus indicadores. El evaluador
  recibe total de visitas además de sus asignaciones. Importes y contadores
  se serializan como números. Mantener cero o listas vacías sin movimiento
  y el mismo ámbito e instantánea de las series existentes. Calcular en
  PostgreSQL la recaudación como el total de transacciones `PAGADO` más
  cuotas `PAGADA` de transacciones aún `PENDIENTE`. El total y sus cuotas
  liquidadas representan el mismo ingreso y se cuentan una vez. El pendiente
  por cobrar suma cuotas `PENDIENTE` o `VENCIDA` de transacciones vigentes.
  Exponer cantidad de transacciones agrupada por estado y plan, además de
  la serie por estado. Distinguir monto nominal de monto recaudado. Para
  postulantes, calcular los indicadores financieros sobre sus transacciones
  y contar en `mis_pagos_pendientes` las que tienen cuotas con saldo.
  Evaluadores no reciben agregados financieros ni bitácora institucional.
  El ranking de rutas en `visita_pagina` ordena por contador descendente
  y ruta ascendente, se entrega a autoridades y deja a los demás roles el
  total público de visitas. El contador no identifica a visitantes por rol.
- **RB-12 · Visitas.** Conservar las rutas públicas existentes y persistencia
  por ruta local normalizada sin query, máximo 150 caracteres y título
  opcional de hasta 100. POST incrementa uno por solicitud válida y devuelve
  el contador y el total. GET por ruta o listado no incrementa. Las
  escrituras concurrentes conservan todos los incrementos.

## 4. Flujos, estados y comportamiento observable

| Método y ruta | Entrada, permiso y resultado |
| --- | --- |
| GET `/api/pagos/metodos` | Auth y lectura. Lista métodos del actor, vacía cuando no tiene. |
| POST `/api/pagos/metodos` | Auth y escritura. Tipo, marca, dígitos finales, referencia y predeterminado según RB-02. |
| PATCH `/api/pagos/metodos/{id}/predeterminado` | Escritura y titularidad. Activa ese método y desmarca los restantes. |
| DELETE `/api/pagos/metodos/{id}` | Escritura y titularidad. Elimina el método sin eliminar las transacciones. |
| GET `/api/pagos/planes` | Auth y lectura. Lista planes activos. |
| POST `/api/pagos/planes` | Autoridad con escritura. Código, nombre, número de cuotas y descripción. |
| PUT `/api/pagos/planes/{cod_plan}` | Autoridad con escritura. Nombre, descripción o activo. |
| GET `/api/pagos/transacciones` | Lectura. Historial acotado. Autoridad admite filtros `estado`, `usuario_ci` y `cod_convocatoria`. |
| POST `/api/pagos/procesar` | Escritura y alcance. `postulacion_id`, `cod_plan`, `metodo_pago_id`. Devuelve resultado del intento y, si confirma, transacción, cuotas y nuevo estado de postulación. |
| POST `/api/pagos/cuotas/{id}/pagar` | Titular con escritura. `metodo_pago_id` opcional, con predeterminado propio por defecto. Devuelve cuota y estado de transacción confirmados. |
| GET `/api/pagos/transacciones/{id}/comprobante` | Lectura y alcance según RB-09. Devuelve JSON para la vista imprimible de Fase 4. |
| GET `/api/auditoria` | Autoridad con lectura. Filtros `accion`, `usuario_ci`, `ip_origen`, `entidad`, `fecha_desde`, `fecha_hasta`, `q`, `page` y `per_page`. Fecha YYYY-MM-DD. Devuelve filas y metadatos de paginación. |
| GET `/api/auditoria/resumen` | Autoridad con lectura. `logins_exitosos`, `logins_fallidos`, `accesos_denegados`, conteos por acción, `top_recursos` e `ips_fallidas_recientes`. |
| GET `/api/dashboard/estadisticas` | Auth y lectura. Agrega datos financieros y de acceso según rol sin sustituir las series académicas. |
| POST `/api/visitas/registrar` | Público. `ruta`, `titulo` opcional. Devuelve ruta, título, contador y `total_sitio`. |
| GET `/api/visitas` | Público. Lista o consulta `?ruta=` sin mutación. |

Desde una postulación en espera de pago, el cliente elige un plan y método.
Con resultado confirmado puede volver al detalle académico o al historial.
Una operación parcial muestra cuotas restantes. Ante rechazo definitivo
puede iniciar un nuevo intento autorizado. Ante resultado incierto el
reenvío equivalente del POST provoca la consulta o recuperación del mismo
intento. El historial muestra el estado persistido. Mientras el proveedor
no confirme un resultado definitivo, la API conserva el estado pendiente
y devuelve 409. Los estados visuales y la
impresión corresponden a la SPA de Fase 4.

## 5. Requisitos EARS

| ID | Requisito | Trazabilidad |
| --- | --- | --- |
| RF-01.1 | Cuando un actor autorizado gestione métodos propios, el sistema debe validar sus metadatos y mantener como máximo un predeterminado por usuario. | OBJ-01, RB-01, RB-02 |
| RF-01.2 | Cuando una autoridad gestione planes, la API debe mantener un catálogo válido y preservar las cuotas ya confirmadas. | OBJ-01, RB-01, RB-03, RB-04 |
| RF-02.1 | Cuando se procese una inscripción, el sistema debe derivar el importe, confirmar el primer abono autorizado y persistir la transición académica y su auditoría. | OBJ-02, RB-01, RB-04, RB-05, RB-06, RB-10 |
| RF-02.2 | Cuando se confirme el pago de una cuota, el sistema debe liquidarla y cerrar la transacción solo si todas están pagadas. | OBJ-02, RB-01, RB-05, RB-07, RB-10 |
| RF-02.3 | Cuando haya reenvío, carrera o respuesta incierta del proveedor, el sistema debe preservar un único cobro por obligación y reconciliar antes de permitir otro. | OBJ-02, RB-06, RB-07, RB-08 |
| RF-03.1 | Cuando un usuario consulte historial o comprobante, la API debe devolver los datos confirmados dentro de su alcance. | OBJ-03, RB-01, RB-09 |
| RF-03.2 | Cuando una autoridad consulte la bitácora, la API debe ofrecer página filtrada y resumen sin exponer secretos. | OBJ-03, RB-01, RB-10 |
| RF-04.1 | Cuando se consulte el dashboard, la API debe agregar datos reales de acuerdo con el rol y conservar la compatibilidad académica. | OBJ-04, RB-01, RB-11 |
| RF-04.2 | Cuando se registre o consulte una visita, la API debe mantener el incremento atómico y las lecturas sin mutación. | OBJ-04, RB-01, RB-12 |

## 6. Criterios de aceptación y escenarios

| ID | RF | Dado / Cuando / Entonces |
| --- | --- | --- |
| SC-01.1.1 | RF-01.1 | Postulante activo / crea tarjeta 4242, la marca predeterminada y lista / conserva los cuatro dígitos y solo un predeterminado. Intentos ajenos reciben 403. |
| SC-01.1.2 | RF-01.1 | Dos métodos propios / se solicitan cambios concurrentes de predeterminado / queda como máximo uno y ningún otro usuario cambia. |
| SC-01.2.1 | RF-01.2 | Plan existente y cuotas confirmadas / una autoridad crea y desactiva un plan y un postulante intenta hacerlo / los planes activos se listan, las cuotas previas se conservan y el postulante recibe 403. |
| SC-02.1.1 | RF-02.1 | Inscripción con costo 50.00 en espera de pago / se confirma PLAN-CONTADO con tarjeta válida / transacción PAGADO, cuota 50.00 PAGADA, referencia registrada, postulación REGISTRADA y un PAGO_EXITOSO. |
| SC-02.1.2 | RF-02.1 | Plan de dos cuotas e inscripción pendiente / se confirma el primer abono / cuota 1 PAGADA, cuota 2 PENDIENTE con vencimiento a +30 días, transacción PENDIENTE y postulación REGISTRADA. Probar también costo 100.00 en tres cuotas de 33.33, 33.33 y 33.34 con fechas +0, +30 y +60. |
| SC-02.1.3 | RF-02.1 | Modo simulado y tarjeta 0002 / se cobra inscripción / devuelve 402 en español, conserva PENDIENTE_PAGO y registra FALLIDO y PAGO_FALLIDO sin cuotas. Un reenvío del intento no agrega otro fallo. |
| SC-02.1.4 | RF-02.1 | Stripe Test con BOB y con USD de prueba a tasa fijada / se envían ambos cobros en unidades menores y se confirma el resultado / la moneda e importe del proveedor coinciden con la cotización del intento y el principal y cuotas locales siguen en BOB. Sin tasa válida o con respuesta incompatible no se confirma un pago. |
| SC-02.1.5 | RF-02.1 | Autoridad con método propio y postulación de otro usuario / paga la inscripción / la transacción queda a nombre del postulante, el operador figura en auditoría y el resultado académico sigue RB-06. |
| SC-02.2.1 | RF-02.2 | Transacción de dos cuotas con la primera pagada / se paga la última pendiente o vencida / cuota PAGADA, transacción PAGADO y evento PAGO_CUOTA. Un intento fallido conserva saldo y estados previos. |
| SC-02.2.2 | RF-02.2 | Cuotas de ayer y de hoy y titular con método predeterminado / se consulta, una autoridad ajena intenta pagar y el dueño paga sin enviar método / solo la de ayer pasa a VENCIDA, la autoridad recibe 403 y el dueño usa su predeterminado. Un método ajeno recibe 403 y la ausencia de predeterminado recibe 422. |
| SC-02.3.1 | RF-02.3 | Dos solicitudes simultáneas y un reenvío sobre la misma inscripción o cuota / se confirma el intento ganador / existe un cobro, una transición y una auditoría de éxito. Verificar colisión de parámetros y conflictos. |
| SC-02.3.2 | RF-02.3 | Proveedor confirma, pero se pierde la respuesta o falla el commit local / se reenvía y se concilia / la transacción queda PENDIENTE hasta confirmar, conserva el ID si se conoce o la clave original si falta. Un intento distinto recibe 409 y la conciliación registra los efectos una sola vez, sin recurrir a simulación. |
| SC-03.1.1 | RF-03.1 | Hay transacciones de dos usuarios y un método desvinculado / se consulta historial y comprobante por rol / el titular ve sus operaciones, autoridad filtra todas y una consulta ajena devuelve 403. El histórico sigue disponible. |
| SC-03.2.1 | RF-03.2 | Hay LOGIN_FAIL, calificaciones y pagos / DECANO filtra y consulta resumen / obtiene registros paginados, entidades y agregados coherentes. Un POSTULANTE recibe 403. |
| SC-04.1.1 | RF-04.1 | Transacción PAGADO de 100 con sus cuotas pagadas, otra PENDIENTE con 25 pagados y 25 vencidos, y bitácora y visitas / se consultan dashboard y resumen / recaudado 125, saldo 25, agrupaciones por estado/plan y acción coherentes. El top de rutas queda en la vista de autoridad y los demás roles conservan su ámbito. |
| SC-04.2.1 | RF-04.2 | `/convocatorias` sin registro / dos POST públicos, incluidos concurrentes, y un GET / el contador persistido vale dos y el GET no incrementa. |

## 7. Integraciones, efectos y requisitos de calidad

- Mantener las configuraciones de Stripe en variables de entorno y aportar
  solo plantilla en el repositorio. Excluir secretos, CVV, PAN, tokens
  de sesión y contenidos sensibles de respuestas y bitácora.
- Compartir el protocolo de Fases 1–2 al actualizar la postulación. Proteger
  las decisiones por usuario, obligación, transacción o cuota. La espera
  de red requiere límites y recuperación durable. Evitar repetir llamadas
  externas como efecto de un reintento transaccional de PostgreSQL.
- Stripe API v1 puede eliminar claves de idempotencia tras su periodo de
  retención. La garantía de negocio requiere registro local durable y
  reconciliación, independientemente de esa ventana. `processing` y
  `requires_action` no autorizan a registrar un pago confirmado.
  [Idempotencia Stripe](https://docs.stripe.com/api/idempotent_requests),
  [estados de PaymentIntent](https://docs.stripe.com/payments/payment-intents/verifying-status).
- La cuenta y el método determinan si la moneda configurada puede
  cobrarse. Una moneda distinta requiere definir importe y moneda contable
  antes de invocar al proveedor. [Monedas Stripe](https://docs.stripe.com/currencies).
- Verificar con `php artisan test` y PostgreSQL desechable, fixtures por
  rol, dos conexiones y respuestas controladas de Stripe Test. Registrar
  por separado una ejecución contra Stripe Test si existe configuración
  autorizada. Evidencia de Fase 3 `NOT_RUN`.

## 8. Registro de inferencias y decisiones

| ID | Hallazgo | Clasificación | Origen | Acción |
| --- | --- | --- | --- | --- |
| INF-01 | Fase 2 ya entrega visitas y estadísticas académicas | HECHO | Backend y evidencia de Fase 2 | Extender el dashboard y ejecutar regresión de visitas. |
| INF-02 | El primer abono habilita la transición académica, aun en cuotas | HECHO | INV-BIZ-02 y Fase 3 §1.5 | Confirmar efectos juntos y conservar la barrera de CU4. |
| INF-03 | Dos peticiones pueden cobrar la misma obligación, o perder confirmación sin perder el cobro | DERIVADO | INV-CAL-05 | Aplicar RB-08 y comprobar recuperación después de fallos intermedios. |
| INF-04 | Desactivar el plan o borrar método también afecta operaciones en curso | DERIVADO | RB-02, RB-03, RB-09 y FK canónica | Conservar historia y verificar pertenencia antes de reintentar con método válido. |
| INF-05 | Contabilidad BOB y moneda opcional de prueba | HECHO | Aclaración 1 | Conciliar ambos importes con la cotización fijada por intento. |
| INF-06 | Titular académico y actor del pago pueden diferir en el alta | HECHO | Aclaración 2 y Fase 3 §1.5 | Atribuir la transacción al postulante y restringir cuotas al titular. |
| INF-07 | La fuente admite 402 o 422 para rechazo definitivo | TÉCNICO | Aclaración 3 y RB-01 | Usar 402 y reservar 422 para errores de campo. |
| INF-08 | El calendario de 30 días sustituye la regla mensual de la fuente | HECHO | Aclaración 4 | Usar fecha base fija y persistir vencimiento bajo condición. |
| INF-09 | Sumar una transacción pagada y sus cuotas pagadas duplicaría el ingreso | DERIVADO | Aclaración 5 y RB-06–07 | Contar el total liquidado o sus abonos parciales, según el estado. |

## 9. Trazabilidad y resultado de revisión

Las tablas de §§5–6 vinculan objetivos, reglas, requisitos y escenarios.
Los siete criterios de Fase 3 §5 corresponden a SC-01.1.1, SC-02.1.1,
SC-02.1.2 y SC-02.2.1, SC-02.1.3, SC-03.2.1, SC-04.1.1 y SC-04.2.1.

**2026-11-26 · Revisión funcional v2 · APPROVED.** La aclaración del
solicitante confirma las decisiones de moneda, acceso, estados, fechas y
métricas. Los escenarios nuevos hacen verificables sus efectos.

| ID | Resultado revisado |
| --- | --- |
| P-01 | BOB contable y moneda Test configurable, con conversión explícita, unidades menores y conciliación del importe real. |
| P-02 | Inscripción atribuida al postulante. Cuotas solo por el titular con método propio explícito o predeterminado. |
| P-03 | 402 para rechazo definitivo y 409 mientras se concilia un estado incierto o duplicado. |
| P-04 | Vencimientos cada 30 días calendario desde la creación y marcado VENCIDA al consultar o procesar. |
| P-05 | Agregados SQL en BOB sin doble conteo, saldo, agrupaciones por estado/plan, eventos por acción y top de rutas por ámbito. |

El plan debe concretar el registro durable de intentos y cotizaciones,
la referencia por cuota y la compatibilidad con las entidades canónicas.
La verificación de Fase 3 sigue en `NOT_RUN`. La revisión de cierre debe
comprobar en particular la conciliación con proveedor y el aislamiento por rol.
