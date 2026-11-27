# Constitución del Sistema Web Integral de Selección de Auxiliares

Status: APPROVED
Version: 1

## 1. Propósito y alcance

La FICCT–UAGRM traslada la selección de auxiliares gestionada por correo a una
plataforma web. La entrega se verifica con los flujos CU1–CU9, los tres documentos
normativos y el checklist docente. El recorrido abarca la convocatoria, la
postulación, el pago cuando corresponda, la evaluación y la adjudicación.
[Reglas globales](../AGENTS.md#4-requisitos-obligatorios-del-docente-checklist-de-cumplimiento).

## 2. Lenguaje del dominio y actores

Una **convocatoria** ofrece **cargos** mediante **ofertas** con plazas. Una
**postulación** vincula al estudiante con una oferta y reúne expedientes,
evaluaciones y, cuando corresponde, pagos.

- `ADMIN` gestiona usuarios, roles y permisos. `DECANO` y `VICEDECANO`
  supervisan el proceso académico y actualizan los documentos normativos.
- `EVALUADOR` trabaja sobre postulaciones asignadas y con el alcance de su
  asignación. Las autoridades y `ADMIN` pueden evaluar según los contratos de CU4–CU5.
- `POSTULANTE` crea y consulta sus propias postulaciones y gestiona sus pagos.
  La descarga de expedientes queda limitada al titular, al evaluador asignado y
  a las autoridades autorizadas. Los tres documentos normativos son de descarga libre.

El servidor aplica permisos de rol y de recurso. React obtiene el menú dinámico
de la base de datos mediante `GET /api/menu`.
[Fase 1](sdd/01_BASE_DE_DATOS_Y_MODELOS.md), [Fase 2](sdd/02_API_REST_Y_REGLAS_NEGOCIO.md),
[Fase 3](sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md).

## 3. Invariantes de negocio

| ID | Regla acordada y fuente |
| --- | --- |
| INV-BIZ-01 | La postulación requiere convocatoria `ABIERTA` y oferta con plazas. Es única por postulante y oferta y respeta `max_postulaciones`. Aplicar la decisión explícita sobre apertura de [CU3](sdd/02_API_REST_Y_REGLAS_NEGOCIO.md). |
| INV-BIZ-02 | Si el costo es cero, la postulación nace `REGISTRADA`. Si es positivo, nace `PENDIENTE_PAGO` y pasa a `REGISTRADA` tras el primer cobro exitoso, incluso en un plan en cuotas. El plan se considera pagado al completar todas sus cuotas. El costo sale de la convocatoria y el residuo del redondeo se ajusta en la última cuota. [CU3–CU4](sdd/02_API_REST_Y_REGLAS_NEGOCIO.md), [CU9](sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md). |
| INV-BIZ-03 | La habilitación requiere al menos un requisito evaluado y el cumplimiento de todos los requisitos más recientes. La calificación exige estado `HABILITADO` y se bloquea si la oferta ya tiene una plaza asignada. La habilitación de un `GANADOR` queda fija. [CU4–CU5](sdd/02_API_REST_Y_REGLAS_NEGOCIO.md). |
| INV-BIZ-04 | El puntaje final es `0.40 × méritos + 0.60 × examen`. Las áreas configuradas suman 100.00 y, cuando no existen, se usa el área `general`. Los triggers recalculan puntajes y avanzan la versión de evaluación. Un empate pendiente en el corte bloquea la adjudicación y un desempate pierde vigencia al cambiar la versión. [CU5–CU6](sdd/02_API_REST_Y_REGLAS_NEGOCIO.md). |

## 4. Flujos y modelo conceptual

El usuario se identifica por `ci` y se vincula con un rol. Una oferta pertenece a
una convocatoria y a un cargo. Una postulación referencia la oferta y al
postulante. De ella dependen expedientes, asignaciones, requisitos, méritos,
exámenes y desempate. El pago enlaza al usuario, plan y postulación según el
contrato y conserva sus cuotas y el identificador de Stripe.

La inscripción y el pago habilitan la revisión de requisitos. Los resultados
de la evaluación alimentan el ranking y la adjudicación. La auditoría, las
visitas persistentes y los datos del negocio alimentan el tablero según el rol.
[Modelo y relaciones](sdd/01_BASE_DE_DATOS_Y_MODELOS.md),
[Flujos académicos](sdd/02_API_REST_Y_REGLAS_NEGOCIO.md),
[Flujos de pago y métricas](sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md).

## 5. Stack y arquitectura macro

- **INV-ARQ-01.** React con Vite, Tailwind CSS y Axios consume JSON en `/api`.
  Laravel 11+ expone la API REST y autentica con Sanctum mediante Bearer Token.
  PostgreSQL 15+ usa el esquema `grupo09sa` en `db.tecnoweb.org.bo`. Blade se
  admite solo para una bienvenida o redirección de despliegue si hace falta.
- **INV-ARQ-02.** Mantener las claves naturales, compuestas y numéricas definidas
  en AGENTS.md y las declaraciones explícitas de Eloquent. Sanctum debe aceptar
  el `ci` como `tokenable_id` de texto de hasta 40 caracteres.
- **INV-ARQ-03.** Stripe funciona en modo Test con fallback simulado si falta la
  clave. El frontend compila sus recursos críticos con Vite y la aplicación
  opera sin dependencias innecesarias del sistema operativo.

[Reglas de arquitectura, claves y despliegue](../AGENTS.md),
[Integración Stripe](sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md).

## 6. Calidad y operación

- **INV-CAL-01.** La interfaz y los mensajes están en español. Todo `POST`,
  `PUT` y `PATCH` usa un `FormRequest` con `messages()` en español. React
  valida antes del envío y muestra los errores 422. La API conserva el formato
  de `ok`, `mensaje`, `data` y `errors` conforme a AGENTS.md.
- **INV-CAL-02.** Registrar `LOGIN_OK`, `LOGIN_FAIL`, IP, recurso accedido y
  operaciones críticas en la bitácora. Los controles de propiedad y asignación
  también deben cubrir la descarga. Se deriva que el despliegue debe impedir
  el acceso directo a expedientes que eluda el endpoint autorizado.
- **INV-CAL-03.** Ofrecer los temas Niños, Jóvenes y Adultos, modo Día/Noche
  manual o automático según hora local, escala A−/A/A+ y alto contraste. Cada
  vista muestra en el footer el contador persistente de su ruta. El header
  ofrece búsqueda global y el tablero usa métricas reales con Recharts.
- **INV-CAL-04.** Desplegar bajo `/inf513/grupo09sa/proyecto2/` en TecnoWeb y
  configurar `VITE_BASE_PATH` y `VITE_API_URL`. Mantener `.env` y claves
  privadas fuera de GitHub y del paquete de entrega. La publicación y el tarball
  siguen la fase 4.
- **INV-CAL-05.** Del alcance de un cobro de inscripción por postulación y de las
  transiciones de CU9 se deriva que reintentos y concurrencia deben evitar
  cobros duplicados. El plan técnico debe verificar recuperación ante fallos
  entre el cobro y la persistencia, respetando los estados y la auditoría de CU9.

[Reglas del proyecto](../AGENTS.md), [Contratos de expedientes](sdd/02_API_REST_Y_REGLAS_NEGOCIO.md),
[Contrato de pagos](sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md), [Experiencia y entrega](sdd/04_FRONTEND_REACT_TEMAS_UI.md).

## 7. Verificación

Ejecutar en orden las verificaciones de cada fase. La fase 1 prevé
`php artisan migrate:fresh --seed` sobre PostgreSQL desechable. Las fases 2 y 3
prevén `php artisan test`. La fase 4 prevé `npm run build` y verificación de
integración y de la interfaz. Los planes de operaciones críticas documentan
amenazas, concurrencia, compatibilidad, recuperación y pruebas de permisos.

La copia de trabajo contiene documentación y el validador SDD. Los comandos de
la aplicación y las tareas por módulo se verificarán cuando existan sus
artefactos. Los comandos SDD disponibles se documentan en [AGENTS.md](../AGENTS.md).

## 8. Mapa de módulos y semillas

| Orden | Fuente de requisitos específicos |
| --- | --- |
| 1 | [Datos y seguridad base](sdd/01_BASE_DE_DATOS_Y_MODELOS.md). Migraciones, modelos, triggers, seeders, autenticación y menú. |
| 2 | [API académica](sdd/02_API_REST_Y_REGLAS_NEGOCIO.md). CU1–CU6, documentos, búsqueda, contratos, fórmulas, permisos y excepciones. |
| 3 | [Pagos y observabilidad](sdd/03_PAGOS_STRIPE_Y_AUDITORIA.md). CU7–CU9, checkout, vencimientos, comprobantes, auditoría, estadísticas y visitas. |
| 4 | [SPA y entrega](sdd/04_FRONTEND_REACT_TEMAS_UI.md). Vistas, accesibilidad, integración, documentación técnica, publicación y empaquetado. |

## 9. Decisiones, pendientes e historial

- **Versión 1.** Consolida las reglas explícitas de AGENTS.md y las cuatro fases.
  Los requisitos de acceso a expedientes y pago único dan origen a las
  consecuencias técnicas de INV-CAL-02 e INV-CAL-05.
- La aprobación cubre los requisitos globales confirmados. Los planes por fase
  concretarán la implementación de los controles de descarga y recuperación de
  pagos y conservarán las fórmulas, estados y excepciones de sus fuentes.
- Una enmienda global debe identificar los módulos, contratos y datos afectados,
  documentar compatibilidad y migración cuando correspondan y someter los
  artefactos afectados a revisión conforme al [núcleo SDD](../.sdd/core.md).
