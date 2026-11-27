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
