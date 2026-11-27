# Operación y verificación

## Recorridos de evaluación

El postulante inicia sesión, selecciona convocatoria y oferta, envía su expediente PDF y paga si corresponde. Al perder la confirmación, vuelve a su postulación y pulsa **Reanudar pago** desde la misma cuenta y navegador. El historial permite consultar y pagar cuotas y abrir el comprobante.

El decano revisa convocatorias, asigna evaluadores, registra requisitos y califica postulaciones habilitadas. Al existir empate en el corte, registra el orden completo y una justificación antes de adjudicar. La revocación devuelve la postulación ganadora a HABILITADO. Desde Documentos puede publicar una versión nueva. Dashboard y Bitácora consultan agregados y eventos reales.

## Navegador automatizado

Prepare PostgreSQL desechable con semillas demo y una ubicación de archivos aislada mediante `LARAVEL_STORAGE_PATH`. Inicie Laravel en 127.0.0.1:8000 y Vite en 127.0.0.1:5173. Use `npx playwright install chromium` o `E2E_BROWSER=msedge` si Edge ya está disponible, y ejecute `npm run test:e2e`. Las pruebas modifican fixtures de evaluación. Use simulación Stripe y la normativa demo.

Para verificar la subcarpeta con servicios locales, compile con `VITE_BASE_PATH=/inf513/grupo09sa/proyecto2/` y `VITE_API_URL=/local-api` hacia `dist-e2e`. Sirva esa salida con `npm run preview -- --host 127.0.0.1 --outDir dist-e2e` y `E2E_API_TARGET=http://127.0.0.1:8000`. Configure `E2E_FRONTEND=http://127.0.0.1:4173`, `E2E_BASE_PATH=/inf513/grupo09sa/proyecto2/` y `E2E_API=http://127.0.0.1:4173/local-api` para Playwright.

## Despliegue TecnoWeb

1. Configure PHP 8.2+, permisos de escritura en directorios de ejecución de Laravel, `DB_SCHEMA=grupo09sa`, conexión PostgreSQL asignada y credenciales privadas del entorno. Instale Composer en modo producción. Ejecute migraciones aprobadas. Las semillas demo se reservan para evaluación aislada.
2. Desde `frontend`, ejecute `npm ci` y `npm run build` con `VITE_BASE_PATH=/inf513/grupo09sa/proyecto2/` y `VITE_API_URL=https://www.tecnoweb.org.bo/inf513/grupo09sa/proyecto2/api`. Copie `dist` al directorio de la SPA.
3. Adapte el [fragmento Apache](../frontend/deploy/tecnoweb.apache.conf.example) al alojamiento. Configure primero el prefijo `/inf513/grupo09sa/proyecto2/api` hacia `backend/public/index.php`, preserve URI, método, Authorization y Content-Type, y permita al menos 15 MiB más margen de multipart en PHP y el servidor. Sirva assets de Vite y envíe rutas SPA profundas a `index.html`. Mantenga Laravel y su almacenamiento fuera del directorio público, con acceso a expedientes solo por API.
4. Compruebe una ruta profunda, sus activos, el error JSON del API, una descarga normativa y una descarga autorizada de prueba. Revise el origen CORS y el almacenamiento antes de habilitar acceso externo.

Si hay que revertir, restaure la pareja de build y configuración anterior y compruebe que el prefijo de API sigue llegando a Laravel. Conserve PostgreSQL, los archivos, la bitácora y los intentos de cobro.

## Paquete de entrega

Con la build de TecnoWeb en `frontend/dist`, ejecute `python docs/tools/package_fase4.py` desde la raíz. El comando genera el tarball, comprueba su extracción y coteja el SHA-256 individual con el árbol de entrega. Los archivos de ejecución de Laravel, dependencias instaladas y configuraciones de entorno quedan fuera. Los tres PDF demo provienen de `backend/database/seeders`.

## Stripe Checkout en modo Test

En el entorno de Laravel, configure `STRIPE_MODE=stripe` y cargue `STRIPE_KEY` y `STRIPE_SECRET` con las claves de prueba de la misma cuenta. El modo alojado usa la clave secreta del servidor para crear y consultar sesiones. Configure `STRIPE_CHECKOUT_RETURN_URL` con la URL completa de la pantalla `/pagos`, por ejemplo `http://127.0.0.1:5173/pagos` en local o `https://www.tecnoweb.org.bo/inf513/grupo09sa/proyecto2/pagos` en TecnoWeb. Si se cachea la configuración de Laravel, vuelva a generarla después de editar el entorno.

Configure un destino Test para `POST /api/pagos/stripe/webhook` y los eventos `checkout.session.completed` y `checkout.session.expired`. Guarde el secreto de firma de ese destino en `STRIPE_WEBHOOK_SECRET`. Para desarrollo local, Stripe CLI puede reenviar esos eventos a `http://127.0.0.1:8000/api/pagos/stripe/webhook`. El webhook permite conciliar aunque el usuario cierre el navegador. El regreso a la SPA también verifica el resultado con Stripe. [Confirmación de pagos Checkout](https://docs.stripe.com/checkout/fulfillment).

PostgreSQL mantiene los importes en BOB. Configure `STRIPE_CURRENCY` para la cuenta de prueba. Si usa USD, configure `STRIPE_TEST_RATE_USD` con la tasa BOB a USD fijada para la prueba. Laravel verifica monto y moneda del cobro antes de confirmar. El navegador solo abre Checkout y la tarjeta se introduce en Stripe.

Pruebe una inscripción al contado, una inscripción en dos cuotas y el pago de la cuota restante. Use una tarjeta de prueba de Stripe. Si Stripe rechaza una tarjeta y mantiene la sesión abierta, puede probar otra en la misma sesión. Para comprobar la recuperación, regrese con **Volver** desde Checkout y verifique el mensaje de cancelación. Si la sesión sigue pendiente por una interrupción, use **Volver a verificar** o **Reanudar pago**. La obligación se libera cuando Stripe confirma la expiración sin cobrar. [Tarjetas de prueba de Stripe](https://docs.stripe.com/testing#cards).

`STRIPE_MODE=simulated` mantiene el flujo local de las fases anteriores. También se usa la simulación si falta la clave secreta. El valor anterior `test` sigue disponible para las integraciones directas existentes. Los intentos reservados conservan su tipo de integración y su cotización.

## Evaluación normativa

La autoridad configura el cierre en hora boliviana, el PPA mínimo, el semestre mínimo y el baremo de cada convocatoria. Los pesos de los rubros deben sumar 100 %. Cada nota del rubro se registra sobre 100 y se multiplica por su peso. La evaluación conserva el 40 % de mérito y el 60 % de examen. Los pesos, mínimos y plazas de los seeders son valores demo. Coteje esos datos, fechas y ofertas con los documentos oficiales antes de abrir una convocatoria real. Las convocatorias previamente creadas pueden requerir configurar los mínimos y el baremo desde **Convocatorias**.

Asigne la revisión de requisitos a un evaluador. Debe registrar el resultado y la evidencia de los cinco requisitos. Solo el evaluador con asignación de requisitos puede aprobar o rechazar. El rechazo requiere un motivo. Si persiste un empate en el corte tras comparar las notas de examen, la autoridad registra las notas del nuevo examen de todo el grupo. Se adjudica siguiendo el orden calculado por el sistema.

La normativa admite PDF de hasta 30 MiB. En Docker, copie `backend/deploy/php/uploads.ini` a `/usr/local/etc/php/conf.d/zz-uploads.ini` al construir la imagen de PHP. En el servidor que recibe la subida, configure `client_max_body_size 35m;` si usa Nginx. Compruebe la configuración efectiva tras reconstruir. El límite de expedientes privados sigue siendo de 5 MiB.
