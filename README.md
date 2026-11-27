# Selección de auxiliares · FICCT–UAGRM

Sistema de convocatorias, postulación, evaluación, adjudicación y pagos para INF513. La interfaz React consume la API Laravel y los datos se almacenan en PostgreSQL.

## Instalación local

Requiere PHP 8.2+ con PDO PostgreSQL, Composer, PostgreSQL 15+ y Node.js 22.12+ con npm.

1. En `backend`, copie `.env.example` a `.env`, configure una base PostgreSQL local e instale con `composer install`.
2. Ejecute `php artisan key:generate` y `php artisan migrate --seed` sobre la base demo. Sirva la API con `php artisan serve --host=127.0.0.1 --port=8000`.
3. En `frontend`, copie `.env.example` a `.env.local`. Use `VITE_API_URL=http://127.0.0.1:8000/api`, `npm ci` y `npm run dev -- --host 127.0.0.1`.

Las semillas de evaluación crean las cuentas de correo `admin`, `decano`, `vicedecano`, `evaluador` y `postulante` bajo `@ficct.uagrm.edu.bo`, con contraseña de demostración `Password123!`. Use las semillas de cuentas y `VITE_DEMO_ACCOUNTS=true` solo en la evaluación local. La simulación de Stripe se selecciona con `STRIPE_MODE=simulated`.

## Verificación y despliegue

- `npm run typecheck`, `npm run build` y `npm run test:e2e` desde `frontend`.
- `php artisan test` desde `backend` con `FASE1_DB_DESECHABLE=1` y una base PostgreSQL exclusiva para la suite, distinta de la base del navegador.
- [Documentación técnica](docs/DOCUMENTACION_TECNICA.md) y [guía de operaciones](docs/operations-guide.md).
- [Evidencias de la Fase 4](docs/specs/04-frontend-react-temas-ui/tasks.md).
