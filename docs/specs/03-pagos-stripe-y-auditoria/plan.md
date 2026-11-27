# Plan técnico de Fase 3 — Pagos, auditoría, estadísticas y visitas

Status: APPROVED
Version: 1
Spec-SHA256: 22156efdd72d72b8a5b9786da4a2c074c0ba6fec8e6c1c01d6aea0d6135f8cc9
Constitution-SHA256: 08c2fda401a771bb4bf831f93540ca32a6577c9502e55d75ba14d259577801d2

## 1. Arquitectura y decisiones

Revisión del 2026-11-26. Entradas [spec v2](spec.md),
[documento de Fase 3](../../sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md),
[SQL canónico](../../../database/schema_completo.sql),
[AGENTS.md](../../../AGENTS.md), [constitución v1](../../constitution.md),
[Fase 1](../01-base-de-datos-y-modelos/tasks.md) y
[Fase 2](../02-api-rest-y-reglas-negocio/tasks.md).

| ID | Decisión técnica |
| --- | --- |
| PLAN-01 | Reutilizar Sanctum, cuenta activa, RBAC y el contrato JSON de Laravel. Resolver permisos de titularidad en servidor antes de acceder a datos del proveedor. |
| PLAN-02 | Usar las entidades canónicas de pago y agregar un registro durable de intentos mediante migración aditiva. Mantener importes contables en BOB. |
| PLAN-03 | Separar reserva local, E/S al proveedor y finalización. Usar HTTP del framework para Stripe Test y un simulador que obedezca el mismo contrato de idempotencia y estado. |
| PLAN-04 | Calcular cuotas en unidades menores enteras. Fijar calendario y cotización en la reserva. Actualizar vencimientos con una condición que preserve pagos confirmados. |
| PLAN-05 | Entregar historial y comprobante estructurado con proyección de datos por rol y registros históricos estables. |
| PLAN-06 | Extender la auditoría y dashboard existentes con agregados PostgreSQL y una instantánea común, y conservar el contador público de Fase 2. |

El cliente consume la API Laravel y nunca envía PAN, CVV ni secretos Stripe.
Las vistas e impresión corresponden a Fase 4. El DDL base y las claves
canónicas de `metodo_pago`, `plan_pago`, `pago_transaccion` y `cuota_pago`
se conservan. El registro nuevo cubre los datos que el DDL base no representa:
intento por cuota, clave de reanudación y cotización del proveedor.

## 2. Alcance físico de cambios

| Operación | Rutas previstas |
| --- | --- |
| CREATE | `backend/app/Http/Controllers/PagoController.php` y `AuditoriaController.php`, Form Requests de método, plan, inscripción y cuota, y política de acceso a pagos. |
| CREATE | `backend/app/Services/StripeService.php` para las dos pasarelas y servicio de cobro para reserva, conciliación y liquidación. Modelo de intento y migración aditiva en `backend/database/migrations/`. |
| MODIFY | `backend/routes/api.php`, `backend/bootstrap/app.php`, `backend/config/cors.php`, `backend/.env.example` y configuración de Stripe. Incorporar `Idempotency-Key` a CORS sin ampliar los orígenes. |
| MODIFY | `backend/app/Support/Auditoria.php`, eventos de calificación cuando requieran entidad, y `backend/app/Http/Controllers/DashboardController.php`. Mantener los endpoints de `VisitaController`. |
| CREATE / MODIFY | `backend/tests/Feature/` y soporte de pruebas con dos conexiones. Adaptar el cotejo canónico para comparar el inventario de Fase 1 y comprobar la extensión por separado. |

El soporte de configuración contempla `STRIPE_MODE`, `STRIPE_KEY`,
`STRIPE_SECRET`, `STRIPE_CURRENCY` y tasa de prueba explícita cuando la
moneda de cobro sea distinta a BOB. No registrar los valores secretos.

## 3. Persistencia e integraciones

### Registro durable y restricciones

Agregar `intento_cobro` con UUID interno, tipo inscripción/cuota, estado
(`RESERVADO`, `PENDIENTE`, `CONFIRMADO`, `FALLIDO`), FK a transacción y,
según tipo, postulación o cuota. Mantener CI textual del actor y titular,
referencia interna de método, instantánea mínima del plan y calendario,
importe BOB entero en centavos, moneda y unidades menores del proveedor,
tasa decimal, origen de cotización, fecha de fijación, modo y referencia
PaymentIntent. Conservar clave de API cuando se proporcione, huella del
payload normalizado y claves distintas para crear, confirmar y cancelar
el PaymentIntent. Guardar estado público del resultado sin cuerpos Stripe
completos. Asociar las referencias de cada cuota a sus intentos. El
`stripe_payment_intent_id` canónico de la transacción conserva el del alta.

- CHECK de coherencia entre tipo y obligación y de importes positivos de
  cobro. Índice único parcial por postulación para inscripción y por cuota
  para pago de cuota, limitado a `RESERVADO`, `PENDIENTE` y `CONFIRMADO`.
  Un fallo definitivo libera el recurso y conserva el historial del intento.
- Unicidad de la clave del cliente dentro del actor y operación, de la
  clave de proveedor por operación y del PaymentIntent conocido dentro de
  modo/cuenta. Validar que cuota, transacción y titular correspondan al
  mismo agregado bajo bloqueo. Usar unicidad (transacción, número de cuota)
  y un índice parcial de método predeterminado por usuario.
- Validar datos anteriores antes de instalar índices únicos. Ante
  anomalías, reportar IDs para revisión y conservar historial. Una
  postulación ya registrada o una cuota ya pagada sigue protegida por
  sus estados canónicos aunque el pago sea anterior al registro nuevo.

### Concurrencia y fronteras

Usar `READ COMMITTED` y `SELECT ... FOR UPDATE` antes de releer cada agregado.
La reserva y la finalización usan transacciones cortas independientes de la
E/S. El middleware de auditoría no envuelve el cobro externo en una
transacción. Escribir el evento de éxito o fallo en la transacción de
finalización. Una denegación se audita fuera de la operación revertida.

| Operación | Bloqueo y verificación |
| --- | --- |
| Método propio, predeterminado o borrado | Bloquear fila `usuario` del titular antes de modificar/marcar y antes de seleccionar el método con el que se reserva. Desmarcar los demás y marcar el objetivo en la misma transacción. Un intento en curso retiene su referencia autorizada y el borrado no cambia cobros confirmados. |
| Inscripción | Bloquear convocatoria para fijar costo, postulación para revisar vigencia del estado académico y compartir la frontera de Fase 2, y luego transacción/intento cuando existan. Si se toma el bloqueo de usuario para fijar método, adquirirlo primero. Leer plan activo bajo bloqueo al reservar. Cualquier combinación con oferta conserva el orden convocatoria → oferta → postulación. |
| Cuota | Bloquear usuario al seleccionar método, luego transacción → cuota → intento. Revalidar titularidad, saldo y elegibilidad. Serializar el cálculo de si todas las cuotas quedaron pagadas con el bloqueo de transacción. |
| Vencimiento | En el ámbito autorizado, actualizar solo `estado = 'PENDIENTE'` y fecha anterior al día local. Para mutaciones de pago, seguir transacción → cuota. La consulta de pagos aplica el vencimiento en una transacción breve antes de leer, y el dashboard calcula el saldo con pendientes y vencidas en su instantánea. |

Usar tiempo de espera acotado. Reintentar la transacción local completa
cuando corresponda por deadlock/serialización y traducir agotamiento a
409. Las llamadas al proveedor quedan fuera de cualquier callback
reintentable. Una concesión temporal por intento con actualización
condicional coordina ejecutores. Al vencer, el próximo ejecutor primero
recupera o consulta el mismo intento. La concesión no libera la
obligación ni crea una nueva clave de cobro. Usar un token de generación
en cada concesión y comprobarlo al aplicar un resultado, de modo que una
respuesta tardía no sobrescriba una conciliación posterior.

### Cotización, calendario y proveedor

Parsear el costo de PostgreSQL como decimal exacto y convertirlo a
centavos BOB. Para N cuotas, redondear el cociente a centavos (mitad hacia
arriba), asignarlo a las primeras N−1 y obtener la última por diferencia.
Ante una cuota no positiva, rechazar antes de reservar. Guardar
`fecha_pago` de creación, y calcular vencimientos desde su fecha local
de La Paz más `30 × (i − 1)` días, cruzando meses y años sin sumar meses.
Tomar `pagado_en` al confirmar, aunque la conciliación sea posterior.

Para Stripe Test, seleccionar moneda compatible antes del envío. En BOB
usar tasa 1. En otra moneda, exigir una tasa de prueba configurada en
unidades destino por BOB, usar el exponente de unidades menores aplicable
y redondear una sola vez mediante aritmética decimal. Conservar monto y
moneda enviados, tasa y origen de configuración. El fallback a USD
requiere tasa explícita y una incompatibilidad validada antes de cobrar
o una confirmación de que el intento anterior no cobró. Un cambio de
moneda exige nueva huella y clave de proveedor. El libro local y el
calendario siguen en BOB. En Stripe, validar identidad del intento, modo,
estado final, moneda e importe recibido en unidades menores contra lo
fijado. En simulación, derivar la referencia `pi_sim_` de forma estable
por intento y tratar `0002` como rechazo definitivo. Nunca sustituir
un fallo o timeout de un intento Stripe Test por un cobro simulado.

## 4. Contratos frontend/backend

El catálogo completo se conserva en [spec §4](spec.md#4-flujos-estados-y-comportamiento-observable).
Toda mutación usa FormRequest, roles de Fase 1 y verificación del recurso.

| Ruta bajo /api | Entrada, permiso y resultado |
| --- | --- |
| GET/POST `/pagos/metodos`, PATCH `/pagos/metodos/{id}/predeterminado`, DELETE `/pagos/metodos/{id}` | Lectura/escritura de pagos y método propio. Validar tipo, marca, cuatro dígitos finales y referencia de método. Serializar metadatos sin credenciales. |
| GET/POST `/pagos/planes`, PUT `/pagos/planes/{cod_plan}` | GET lista activos. Autoridad con escritura crea clave normalizada, nombre, cuotas y descripción, y modifica campos permitidos conservando el calendario de operaciones previas. |
| POST `/pagos/procesar` | `postulacion_id`, `cod_plan`, `metodo_pago_id`. POSTULANTE titular o autoridad con escritura. Método del actor. Devuelve transacción, cuotas y estado académico confirmado. |
| POST `/pagos/cuotas/{id}/pagar` | Titular de la transacción con escritura. `metodo_pago_id` opcional. Resolver predeterminado solo al reservar, y reutilizar el método fijado al reanudar. Devuelve cuota y transacción actualizadas. |
| GET `/pagos/transacciones`, GET `/pagos/transacciones/{id}/comprobante` | Titular o autoridad con lectura. Filtros especificados para autoridades. El comprobante incluye titular académico, plan, importe en BOB, estados, fechas y referencia por cobro. Conservar acceso si se borró el método. |
| GET `/auditoria`, GET `/auditoria/resumen` | Autoridad con lectura. Filtros permitidos, página de 20 por defecto, orden fecha/ID, resumen de acciones, recursos e IP fallidas. |
| GET `/dashboard/estadisticas` | Cuenta activa y lectura de dashboard. Agrega series y KPI según rol a los ya existentes. |
| GET `/visitas`, POST `/visitas/registrar` | Públicos, conservan el GET sin mutación y el incremento atómico de Fase 2. |

En los POST de cobro, aceptar `Idempotency-Key` para correlacionar envíos
del cliente. La SPA conserva la clave de un intento hasta su finalización
y genera otra al iniciar un intento nuevo tras un rechazo. Para clientes
sin header, retomar el intento equivalente previo por actor, obligación y
carga normalizada. Un cambio autorizado de método tras rechazo definitivo
permite otro intento sin header. Un método predeterminado cambiado no
modifica la carga fijada de un intento pendiente. Comprobar permiso antes
de reproducir el resultado. Una clave existente con otra carga devuelve 409.

| HTTP | Respuesta en español |
| --- | --- |
| 200/201 | `{ok:true,mensaje,data}` para resultado confirmado, incluida repetición del intento. |
| 401 / 403 / 404 | `{ok:false,mensaje}` para credencial inválida, permiso/titularidad y recurso inexistente, respectivamente. |
| 402 | `{ok:false,mensaje}` para rechazo definitivo, con resultado `FALLIDO` ya persistido. |
| 409 | `{ok:false,mensaje}` para estado incompatible, clave con otra carga, reserva activa o resultado pendiente de conciliación. |
| 422 | `{ok:false,mensaje:"Errores de validación",errors}` para campos inválidos o duplicidad canónica. |

Evitar filtrar mensajes internos del proveedor; traducir causas esperadas
y mantener en logs referencias internas no sensibles. Diferenciar 409
pendiente de 402 definitivo con mensajes explícitos.

## 5. Flujos y estados

### Reserva, ejecución, conciliación y finalización

1. Bajo bloqueo, verificar autorización, estado, método y vigencia del
   plan cuando corresponde. Fijar contrato de cobro, identidad y
   cotización. En inscripción crear `pago_transaccion PENDIENTE` a nombre
   del postulante, aún sin cuotas liquidadas. En cuota usar la transacción
   existente. Persistir intento y confirmar antes de llamar al proveedor.
2. En Stripe, crear un PaymentIntent **sin confirmar** con la clave de
   creación y metadato opaco del intento. Guardar su ID en el intento
   antes de emitir el POST de confirmación con su propia clave estable.
   En inscripción, reflejar el mismo ID en la transacción pendiente.
   Si se pierde la creación, recuperar con la misma clave durante la
   ventana segura. Fuera de ella, reconciliar el intento pendiente con
   referencia o metadato antes de decidir cualquier nueva operación.
   Nunca confirmar un ID que no esté vinculado localmente.
   [Creación de PaymentIntent](https://docs.stripe.com/api/payment_intents/create),
   [confirmación](https://docs.stripe.com/api/payment_intents/confirm).
3. Tras timeout al confirmar, consultar primero el PaymentIntent conocido
   y recuperar su estado. Si la respuesta sigue incierta, conservar
   `PENDIENTE` y devolver 409. Reanudar por el mismo POST sin crear un
   cobro nuevo. Si hace falta otro intento, liberar solo después de que
   el anterior esté conciliado y ya no pueda cobrar. Un rechazo de
   tarjeta confirmado puede requerir cancelar y verificar el intento
   antes de liberar la obligación. Para `processing`, `requires_action`,
   fallo de red o moneda/importe divergente, mantener bloqueo lógico y
   registrar incidencia sin cambiar la postulación. Stripe puede podar
   claves de API v1 desde las 24 horas, por lo que una clave antigua sin
   referencia verificable no autoriza recreación automática. Una búsqueda
   sin coincidencias tampoco prueba que el intento anterior no cobró.
   [Idempotencia Stripe](https://docs.stripe.com/api/idempotent_requests).
4. Finalizar con bloqueo de la obligación. Si ya se finalizó, devolver
   estado confirmado sin repetir efectos. En contado, persistir cuota
   pagada y transacción `PAGADO`. En plan, persistir calendario y primer
   abono, dejando `PENDIENTE` hasta liquidar todas. Actualizar
   `PENDIENTE_PAGO → REGISTRADA` en el mismo commit que `PAGO_EXITOSO`.
   Rechazo inicial devuelve 402 y deja transacción `FALLIDO` sin cuotas.
   Rechazo de cuota marca el intento fallido y conserva la transacción
   y cuota elegibles. Confirmar cuota genera `PAGO_CUOTA` y puede cerrar
   la transacción. Una interrupción tras el cobro se recupera con el
   PaymentIntent registrado y el mismo procedimiento de finalización.

### Auditoría, dashboard y visitas

Mantener las acciones históricas y extender metadatos permitidos con
entidad, ID y actor. Consultar filtros vinculados a parámetros y rangos
locales de día. Paginar `fecha DESC, id DESC`. Agrupar acciones y recursos
en SQL, e IP con `LOGIN_FAIL` en los últimos siete días locales. Excluir
IP y bitácora institucional de los roles no autorizados. Auditar el
operador real de cobros por cuenta del postulante.

En dashboard mantener la instantánea usada por Fase 2. Preagregar cuotas
por transacción antes de unir a planes o postulaciones. Para recaudado,
sumar el monto de transacciones `PAGADO` y los abonos `PAGADA` de las que
siguen `PENDIENTE`. Sumar cuotas `PENDIENTE`/`VENCIDA` de transacciones
vigentes para saldo. La reserva sin cuotas no añade recaudación ni saldo
programado. Agrupar conteos por estado y plan y distinguir monto
nominal, saldo y cobros efectivos. El postulante agrega saldo y conteos de
sus operaciones, el evaluador mantiene indicadores de asignación y el
total público de visitas. Autoridades reciben además el top de rutas y
los siete días de logins, rellenando días vacíos. Los conteos e importes
del dashboard se serializan como números. Mantener el UPSERT de
`visita_pagina` y su prueba de dos incrementos paralelos.

## 6. Diseño visual e interacción

No aplica al backend de esta fase. Fase 4 presentará selección de plan y
método, estados de carga, rechazo, pendiente de conciliación y confirmación,
el comprobante imprimible, tablas de auditoría y series de dashboard.

## 7. Cortes verticales

| Corte | Entrega verificable |
| --- | --- |
| 1. Métodos y planes | Gestión por titular y autoridad, predeterminado serializado y entrada en catálogo de planes activos. |
| 2. Inscripción y cuotas | Registro de intentos, cuotas BOB, Stripe Test/simulación, vencimientos, pago al contado y sucesivo, conciliación y efecto académico. |
| 3. Historial y comprobante | Consulta por titular o autoridad, continuidad después del borrado de método y confirmación recuperada. |
| 4. Auditoría, dashboard y visitas | Eventos y resúmenes por rol, recaudación sin duplicidad y regresión pública del contador. |

## 8. Verificación

Desde `backend/`, usar PostgreSQL desechable con
`FASE1_DB_DESECHABLE=1`. Ejecutar `php artisan migrate:fresh --seed`,
`php artisan route:list --path=api` y `php artisan test`. Validar migración
desde Fase 2, aplicación/reversión en entorno descartable, y cotejo de
tablas canónicas más la extensión. Si hay intentos de cobro persistidos,
preservar el registro de idempotencia al revertir código. No revertir
destructivamente la extensión ni volver a cobrar en un entorno con
intentos sin conciliar.

- Ejecutar los siete criterios de Fase 3 y SC-01.1.1–SC-04.2.1. Probar
  moneda alternativa y monto exacto, cambio de mes/año, fecha de hoy,
  operación en nombre del postulante, 402, 409 y cuotas por titular.
- Con dos conexiones, coordinar cambio de predeterminado, inscripción
  duplicada, misma cuota, dos cuotas distintas que completan un plan,
  vencimiento contra liquidación y concurrencia con habilitación.
  Afirmar una única confirmación y evento por obligación.
- Simular caída tras reserva, creación sin respuesta, confirmación sin
  respuesta y fallo del commit de finalización. Verificar ID/clave
  original y que una clave expirada sin resultado conciliable jamás
  origine otra confirmación automática. Usar respuestas HTTP controladas
  y comprobar llamadas y cargas de ambos gateways sin exponer secretos.
  Ejecutar Stripe Test externo solo si hay credenciales autorizadas,
  con evidencia separada de las pruebas controladas.
- Contrastar agregados SQL con datos conocidos (125 BOB recaudados y
  25 pendientes en SC-04.1.1), probar fechas locales y retención del
  ámbito de Fase 2. Ejecutar regresiones de Fases 1 y 2.

Desde la raíz:

```powershell
python .sdd/tools/sdd_validate.py bind docs/specs/03-pagos-stripe-y-auditoria --artifact plan
```

El chequeo del módulo se ejecutará cuando exista `tasks.md` vinculado:

```powershell
python .sdd/tools/sdd_validate.py check docs/specs/03-pagos-stripe-y-auditoria
```

La evidencia funcional permanece `NOT_RUN` hasta implementación.

## 9. Trazabilidad y riesgos

| Diseño | Reglas y requisitos | Escenarios |
| --- | --- | --- |
| PLAN-01, PLAN-02 | RB-01, RB-02, RB-03, RF-01.1, RF-01.2 | SC-01.1.1, SC-01.1.2, SC-01.2.1 |
| PLAN-02, PLAN-03, PLAN-04 | RB-04, RB-05, RB-06, RB-07, RB-08, RF-02.1, RF-02.2, RF-02.3 | SC-02.1.1, SC-02.1.2, SC-02.1.3, SC-02.1.4, SC-02.1.5, SC-02.2.1, SC-02.2.2, SC-02.3.1, SC-02.3.2 |
| PLAN-05 | RB-09, RF-03.1 | SC-03.1.1 |
| PLAN-06 | RB-10, RB-11, RB-12, RF-03.2, RF-04.1, RF-04.2 | SC-03.2.1, SC-04.1.1, SC-04.2.1 |

Revisar en cierre los resultados inciertos, cambios de cotización y datos
por rol mediante evidencia con dos conexiones y proveedor controlado.
Medir tiempos de espera, número de intentos pendientes y discrepancias
sin almacenar secretos. El despliegue debe conservar el registro de
intentos durante actualizaciones y permitir conciliación antes de cambiar
cuenta o modo de Stripe para operaciones pendientes.
