# Documentación técnica

React, TypeScript, Vite, Tailwind y Axios forman la capa de presentación. Laravel expone rutas REST en `/api`, autentica con Sanctum Bearer y autoriza por menú, rol y alcance. PostgreSQL contiene los datos del sistema y serializa escrituras concurrentes.

## Persistencia

| Área | Tablas de dominio |
| --- | --- |
| Identidad y navegación | `rol`, `usuario`, `menu_item`, `rol_menu` |
| Catálogo académico | `convocatoria`, `cargo`, `oferta`, `area_examen` |
| Postulación y evaluación | `postulacion`, `expediente`, `asignacion_evaluador`, `evaluacion_requisito`, `merito`, `examen`, `desempate` |
| Pagos | `metodo_pago`, `plan_pago`, `pago_transaccion`, `cuota_pago` |
| Normativa y observabilidad | `documento_normativo`, `bitacora_auditoria`, `visita_pagina` |

Las 22 tablas de dominio corresponden al [SQL canónico](../database/schema_completo.sql). Las migraciones incluyen las tablas de soporte de Laravel y Sanctum, con `tokenable_id` textual, y la extensión de intentos de cobro de Fase 3. Las llaves naturales y compuestas identifican el catálogo. PostgreSQL controla límites y recalcula puntajes con los procedimientos y triggers canónicos.

## API e interfaz

El formato JSON contempla `ok`, `mensaje`, `data` y errores 422 por campo. El menú de sesión se obtiene de `GET /api/menu`. Una guarda de React muestra el acceso permitido y Laravel vuelve a comprobarlo en cada operación. La UI recibe expedientes mediante blob desde el endpoint autorizado y libera la URL temporal. El backend verifica SHA-256. La normativa activa se descarga desde el endpoint público.

El servidor conserva intentos durables de pago. El navegador conserva por actor, ambiente y obligación la carga y la clave de idempotencia de un intento incierto para reanudarlo. Los estados de pago y auditoría se consultan en el backend.

## Entrega

Para instalación y cuentas demo, consulte el [README](../README.md). Para despliegue, operación y recuperación, consulte la [guía de operaciones](operations-guide.md). La fecha efectiva, las comprobaciones de entrega y su estado se registran en las [tareas de Fase 4](specs/04-frontend-react-temas-ui/tasks.md).

## Cierre local de Fase 4

Fecha efectiva de entrega en `America/La_Paz` — **2026-11-26 19:52:27 -04:00**.

| Criterio | Verificación |
| --- | --- |
| Build | Salida 0 en raíz y subcarpeta. Se inspeccionó la URL de TecnoWeb incorporada en el build de producción. |
| Accesibilidad | Edge verificó persistencia, alto contraste, teclado y modo automático. Se revisaron capturas a 390×844 y 1440×900. |
| POSTULANTE | Se verificaron postulación con PDF, normativa demo, búsqueda, visitas, 402, contado, cuotas y reanudación con la misma clave y carga. |
| DECANO | Se verificaron normativa versionada, auditoría, estadísticas, requisitos, notas, desempate, adjudicación y revocación. |
| Regresión y entrega | 39 pruebas Laravel y 562 aserciones. Tarball cotejado por extracción e integridad SHA-256. |

La copia de trabajo carece de metadatos Git. `git status --short` devolvió salida 1, por lo que el remoto y el historial quedan por comprobar en el repositorio con metadatos. La entrega local incluye código, documentación, build de producción y paquete. El despliegue de TecnoWeb, la verificación de los PDF oficiales y la cuenta externa de Stripe Test dependen del acceso a esos recursos. Las pruebas locales usaron PDF demo y la pasarela simulada.
