# SDD Fase 4: Frontend React (SPA), Temas Dinámicos, Accesibilidad, Vistas CU1–CU9 y Despliegue

**Prerrequisitos:** Haber completado y verificado las Fases 1, 2 y 3 en `/backend` y respetar estrictamente `AGENTS.md`.

**Objetivo de la Fase 4:** Construir la Capa 1 (Presentación) en `/frontend` con React + Vite + Tailwind CSS + Axios, cumpliendo al 100% los requisitos visuales, de accesibilidad, navegación dinámica, consumo RESTful y empaquetado final para `tecnoweb.org.bo`.

## 1. Inicialización del Proyecto React (`/frontend`)

1. Crear proyecto con Vite (`react`):
   * Dependencias obligatorias: `react`, `react-dom`, `react-router-dom`, `axios`, `lucide-react`, `recharts`.
   * Dependencias de desarrollo: `tailwindcss`, `postcss`, `autoprefixer`, `vite`, `@vitejs/plugin-react`.
2. Variables de entorno (`.env.example` y `.env`):
   ```env
   VITE_API_URL=http://127.0.0.1:8000/api
   VITE_BASE_PATH=/
   VITE_STRIPE_PUBLIC_KEY=pk_test_simulado
   ```
   Para producción en TecnoWeb:
   ```env
   VITE_API_URL=https://www.tecnoweb.org.bo/inf513/grupo09sa/proyecto2/api
   VITE_BASE_PATH=/inf513/grupo09sa/proyecto2/
   ```
3. Configurar `vite.config.js` leyendo `VITE_BASE_PATH`:
   ```js
   import { defineConfig, loadEnv } from 'vite';
   import react from '@vitejs/plugin-react';

   export default defineConfig(({ mode }) => {
     const env = loadEnv(mode, process.cwd(), '');
     return {
       base: env.VITE_BASE_PATH || '/',
       plugins: [react()],
     };
   });
   ```

## 2. Cliente HTTP y Manejo de Sesión (`src/api/axiosClient.js` y `src/context/AuthContext.jsx`)

### 2.1 `axiosClient.js`
* Crear instancia Axios con `baseURL: import.meta.env.VITE_API_URL` y headers `Accept: application/json`.
* **Interceptor de petición:** Adjuntar `Authorization: Bearer ${localStorage.getItem('token')}` si existe.
* **Interceptor de respuesta:** Si el servidor responde `401 Unauthorized`, limpiar `localStorage` (`token`, `usuario`, `menu`) y redirigir a `/login`.

### 2.2 `AuthContext.jsx`
* Estado gestionado: `usuario`, `token`, `menu` (array devuelto por `GET /api/menu`), `cargando`.
* Al montar la app si existe `token`: consultar en paralelo `GET /api/auth/me` y `GET /api/menu`.
* Helper de permisos: `puedeEscribir(codMenu)` que revisa en `menu` si `item.cod_menu === codMenu && item.puede_escribir === true` para mostrar u ocultar botones de creación/edición en cada vista.
* Funciones expuestas: `login(correo, password)`, `register(datos)`, `logout()`, `recargarPerfil()`.

## 3. Sistema de Temas Dinámicos y Accesibilidad (`ThemeContext.jsx` y `src/styles/themes.css`)

Requisito obligatorio del docente: **3 temas orientados a segmentos (Niños, Jóvenes, Adultos) + Modo Día/Noche (manual o automático) + Accesibilidad WCAG (tamaño de fuente y alto contraste)**.

### 3.1 `ThemeContext.jsx`
Gestiona y persiste en `localStorage` (y sincroniza vía `PATCH /api/auth/preferencias` si el usuario está logueado):
* `tema`: `'ninos' | 'jovenes' | 'adultos'` (por defecto `'adultos'`).
* `modoColor`: `'dia' | 'noche' | 'auto'` (si es `'auto'`, evalúa `new Date().getHours()`: Noche entre `18:00` y `05:59`, Día entre `06:00` y `17:59`).
* `escalaFuente`: número entre `85` y `130` (por defecto `100`, pasos de `10` con botones `A-`, `A`, `A+` o slider).
* `altoContraste`: `boolean` (por defecto `false`).

Al cambiar cualquiera de estos valores, aplicar atributos en `document.documentElement`:
* `data-theme="ninos | jovenes | adultos"`
* `data-mode="dia | noche"`
* `data-contrast="high | normal"`
* `style.fontSize = `${escalaFuente}%``

### 3.2 Variables CSS en `src/styles/themes.css`
Definir tokens CSS (`--bg-app`, `--bg-surface`, `--text-primary`, `--text-secondary`, `--accent`, `--accent-hover`, `--border-color`, `--radius-card`, `--font-family`):
1. **Tema `adultos` (Institucional FICCT/UAGRM):** Paleta formal azul marino (`#1e3a8a`), rojo institucional (`#b91c1c`), fondos neutros (`#f8fafc` en día / `#0f172a` en noche), bordes sobrios (`0.5rem`), tipografía limpia (`Inter` / `system-ui`).
2. **Tema `jovenes` (Moderno Tecnológico):** Paleta vibrante índigo/cian (`#6366f1` / `#06b6d4`), fondos modernos (`#f5f3ff` en día / `#0b1120` en noche), tarjetas con bordes redondeados (`1rem`) y sombras marcadas.
3. **Tema `ninos` (Amigable y Lúdico):** Paleta cálida y alegre naranja/verde esmeralda (`#f97316` / `#10b981`), fondos claros cálidos (`#fffbeb` en día / `#1c1917` en noche), bordes muy redondeados (`1.5rem`), botones grandes y tipografía amigable (`Nunito` / `Comic Neue` / `ui-rounded`).
4. **Alto Contraste (`[data-contrast="high"]`):** Sobrescribe cualquier tema a fondo `#000000`, texto `#ffffff`, acentos `#facc15` (amarillo) y bordes sólidos `2px solid #facc15` en tarjetas, inputs y botones, garantizando contraste superior a 7:1 (WCAG AAA).

## 4. Layout Principal, Menú Dinámico, Búsqueda Global y Contador de Visitas

### 4.1 `MainLayout.jsx`
Estructura fija para todas las páginas autenticadas:
* Izquierda (colapsable en móvil): `DynamicSidebar.jsx`
* Superior: `Header.jsx`
* Centro: `<Outlet />` (contenido de la vista actual)
* Inferior (obligatorio en todas las vistas, incluidas Login/Register): `Footer.jsx`

### 4.2 `DynamicSidebar.jsx` (Menú Dinámico desde BD)
* Renderiza **exclusivamente** los elementos recibidos en `AuthContext.menu` (provenientes de `GET /api/menu` -> tablas `menu_item` y `rol_menu`).
* Mapea el nombre del icono (`BarChart3`, `Megaphone`, `FileText`, `ClipboardList`, `CheckSquare`, `Award`, `CreditCard`, `Users`, `ShieldAlert`) a su componente de `lucide-react`.
* Resalta la ruta activa con `NavLink`.

### 4.3 `Header.jsx` + `GlobalSearchBar.jsx` + `AccessibilityPanel.jsx`
* **`GlobalSearchBar.jsx`:** Input prominente en el Header con placeholder *"Buscar convocatorias, materias (ej. INF513), documentos..."*.
  * Aplica debounce de 300 ms cuando `query.length >= 2` y llama a `GET /api/busqueda?q=...`.
  * Muestra un panel desplegable categorizado (Convocatorias, Materias/Cargos, Documentos PDF, Postulaciones). Al hacer clic en un resultado navega a la ruta correspondiente.
* **`AccessibilityPanel.jsx`:** Botón desplegable o barra compacta en el Header con:
  * Selector de tema: `Niños` / `Jóvenes` / `Adultos`.
  * Selector de modo: `Día` / `Noche` / `Auto`.
  * Controles de fuente: `A-` / `100%` / `A+`.
  * Botón toggle `Alto Contraste`.
* Perfil del usuario: Muestra `nombres`, `cod_rol` (badge) y botón `Cerrar sesión`.

### 4.4 `Footer.jsx` (Contador de Visitas Persistente)
* Usa `useLocation()` de React Router. Cada vez que cambia `location.pathname`:
  * Ejecuta `POST /api/visitas/registrar` enviando `{ ruta: location.pathname, titulo: document.title }`.
  * Muestra en el pie de página de forma clara y visible:
    * Identificación institucional: *"FICCT - UAGRM · Sistema de Selección de Auxiliares (Grupo 09)"*
    * **Visitas en esta página (`ruta`):** `contador`
    * **Visitas totales del sitio:** `total_sitio`

## 5. Especificación de Páginas (CU1–CU9 y Documentos)

**Regla de validación en todas las páginas:** Usar el componente `ValidationAlert.jsx` para mostrar errores `422` de Laravel debajo de cada campo o en un resumen superior, y validar campos obligatorios, formatos numéricos (`ci`, notas 0–100) y tamaño de PDF antes de enviar el request.

### 5.1 Autenticación (`LoginPage.jsx` y `RegisterPage.jsx`)
* **`LoginPage.jsx`:** Formulario `correo` + `password`, enlace a registro de postulante. Incluir en la parte inferior una tarjeta discreta de "Cuentas Demo para Evaluación" (Admin, Decano, Vicedecano, Evaluador, Postulante) para facilitar la demostración en la defensa. Incluir `AccessibilityPanel` y `Footer` con contador de visitas.
* **`RegisterPage.jsx`:** Auto-registro para `POSTULANTE` (`ci` solo dígitos, `registro`, `nombres`, `apellidos`, `correo`, `telefono`, `password`, `password_confirmation`).

### 5.2 Dashboard (`DashboardPage.jsx` — CU8)
* Consume `GET /api/dashboard/estadisticas`.
* **Tarjetas KPI:** Convocatorias abiertas, Postulaciones, Habilitados, Plazas asignadas, Recaudación total (BOB), Total de visitas.
* **Gráficos interactivos con Recharts (`ResponsiveContainer`):**
  1. Gráfico de barras: Postulaciones por estado (`PENDIENTE_PAGO`, `REGISTRADA`, `HABILITADO`, `INHABILITADO`, `GANADOR`).
  2. Gráfico de barras agrupadas: Plazas cubiertas vs. vacantes por convocatoria.
  3. Gráfico circular (PieChart): Distribución de pagos por estado.
  4. Gráfico de líneas/barras: Páginas más visitadas y actividad de logins (exitosos vs. fallidos).

### 5.3 Documentos Normativos (`DocumentosPage.jsx` — Los 3 PDFs)
* Consume `GET /api/documentos`.
* Muestra tarjetas para cada documento (`RES-021-2023`, `CONV-01-2026`, `CONV-02-2026`, etc.) con título, descripción, versión actual (`v1`, `v2`...), fecha de última actualización y nombre de la autoridad que lo actualizó.
* **Para todos los roles (incluidos Postulantes):** Botón **"Descargar PDF"** que descarga el archivo vía `GET /api/documentos/{cod_documento}/descargar` con token Bearer (usando `responseType: 'blob'`).
* **Solo si `puedeEscribir('MENU_DOCUMENTOS')` (`DECANO`, `VICEDECANO`, `ADMIN`):**
  * Botón **"Subir Nueva Resolución"** (modal con `cod_documento`, `titulo`, `descripcion`, archivo PDF).
  * Botón **"Actualizar PDF / Nueva Versión"** en cada tarjeta (llama a `POST /api/documentos/{cod_documento}/actualizar`).

### 5.4 Convocatorias, Materias y Ofertas (`ConvocatoriasPage.jsx` — CU2)
* Pestañas internas: **Convocatorias**, **Catálogo de Materias/Cargos** y **Configuración de Ofertas y Áreas**.
* Vista de tarjetas/tabla de convocatorias con filtros por estado y tipo (`DOCENCIA_ASIGNATURA`, `DOCENCIA_SALA_COMPUTO`, `LABORATORIO_SERVICIO`).
* Al seleccionar una convocatoria, muestra sus ofertas (sigla, materia, plazas) y las ponderaciones de examen por área (ej. Escrito 60% / Práctico 40%, o Soporte Técnico 50% / Redes 25% / Software 25%).
* Si `puedeEscribir('MENU_CONVOCATORIAS')`: formularios modales para crear/editar convocatorias, crear cargos con PK `sigla`, asignar ofertas y configurar áreas de examen.

### 5.5 Postulaciones y Expedientes (`PostulacionesPage.jsx` — CU3)
* **Para `POSTULANTE`:**
  * Formulario **"Nueva Postulación"**: Seleccionar convocatoria abierta -> se cargan dinámicamente las ofertas disponibles -> elegir `sigla_cargo`, `modalidad` (`PRESENCIAL`, `VIRTUAL`, `AMBAS`), `descripcion_expediente` y adjuntar archivo PDF (validar `.pdf` y máx. 5 MB en cliente).
  * Tabla **"Mis Postulaciones"**: Muestra convocatoria, cargo, modalidad, estado con badge de color, puntajes (méritos, examen, final) y botones de acción:
    * Si estado es `PENDIENTE_PAGO`: botón prominente **"Pagar Inscripción (Stripe)"** que abre `StripeCheckoutModal.jsx`.
    * Botón **"Adjuntar otro PDF"** y lista de expedientes descargables.
* **Para Autoridades:** Tabla filtrable de todas las postulaciones con descarga de expedientes PDF.

### 5.6 Evaluación y Calificaciones (`EvaluacionPage.jsx` — CU4 y CU5)
* Selector de convocatoria y listado de postulaciones (excluyendo `PENDIENTE_PAGO` con aviso visual).
* Panel lateral o modal con 4 secciones claras:
  1. **Asignar Evaluadores** (solo Autoridad): Seleccionar usuario con rol `EVALUADOR` y tipo (`REQUISITOS`, `MERITOS`, `EXAMEN`, `MERITOS_Y_EXAMEN` o área específica).
  2. **Checklist de Requisitos (CU4):** Evaluar requisitos (Cumple / No cumple + observación) y botón **Habilitar / Inhabilitar** (solo Autoridad).
  3. **Registro de Méritos (CU5):** Criterio, puntaje (`0–100`), observación.
  4. **Registro de Examen (CU5):** Selector automático de áreas configuradas (o `general`), puntaje (`0–100`), observación. Al guardar, refresca inmediatamente los puntajes recalculados por PostgreSQL (40% Méritos + 60% Examen).

### 5.7 Ranking, Empates y Adjudicación (`RankingPage.jsx` — CU6)
* Selector de convocatoria -> consume `GET /api/ranking/{cod_convocatoria}`.
* Muestra tablas agrupadas por `sigla_cargo` indicando cupo total, posiciones, puntajes y badge de estado (`SIN_EMPATE`, `EMPATE_PENDIENTE`, `GANADOR`).
* Si hay `EMPATE_PENDIENTE` y el usuario es autoridad: muestra alerta y botón **"Resolver Empate"** (modal para ordenar los IDs empatados e ingresar justificación de al menos 10 caracteres).
* Botón **"Adjudicar Plaza" / "Revocar Plaza"** por candidato (bloqueado si hay empate pendiente en el corte o cupo lleno).

### 5.8 Pagos Electrónicos y Planes (`PagosPage.jsx` + `StripeCheckoutModal.jsx` — CU9)
* Pestañas:
  1. **Mis Métodos de Pago:** Listar tarjetas/QR/transferencias registradas, marcar predeterminada, eliminar y formulario para registrar nueva tarjeta Stripe (marca + últimos 4 dígitos; mostrar nota de tarjeta de prueba `4242` aprueba / `0002` rechaza).
  2. **Planes de Pago:** Visualización de planes activos (`PLAN-CONTADO`, `PLAN-2-CUOTAS`); CRUD para Autoridades.
  3. **Historial de Transacciones y Cuotas:** Tabla con `stripe_payment_intent_id`, monto, estado, detalle expandible de cuotas con botón **"Pagar Cuota"** en cuotas pendientes, y botón **"Ver Comprobante"** (modal imprimible con `window.print()`).
* **`StripeCheckoutModal.jsx`:** Recibe `postulacion`, muestra monto (`costo_inscripcion`), permite elegir `plan_pago` y `metodo_pago` (o registrar uno rápido), ejecuta `POST /api/pagos/procesar` y muestra confirmación inmediata con el ID de Stripe.

### 5.9 Usuarios y Roles (`UsuariosPage.jsx` — CU1)
* Tabla buscable por `ci`, `registro`, nombre o correo, y filtro por `cod_rol`.
* Modal de creación/edición con validación de `ci` solo dígitos, asignación de rol desde `GET /api/roles` y switch para activar/desactivar cuenta.

### 5.10 Bitácora de Auditoría (`AuditoriaPage.jsx` — CU7)
* Tarjetas superiores desde `GET /api/auditoria/resumen`: Logins exitosos, Intentos fallidos, Accesos denegados, Top recursos.
* Barra de filtros: `accion`, `entidad`, `ip_origen`, `fecha_desde`, `fecha_hasta`, búsqueda libre.
* Tabla paginada con fecha, usuario (`ci` / `correo_intento`), IP, acción (badge de color: verde `LOGIN_OK`, rojo `LOGIN_FAIL`/`ACCESO_DENEGADO`, azul operaciones), recurso y botón para ver el `detalle` JSON formateado.

## 6. Verificación Final, Despliegue en TecnoWeb y Empaquetado (Tarball)

### 6.1 Pruebas de Compilación y Flujo End-to-End
1. Ejecutar `npm run build` dentro de `/frontend` y verificar que genera `frontend/dist/` sin errores ni warnings críticos.
2. Verificar manualmente en navegador:
   * Cambio entre temas `Niños`, `Jóvenes`, `Adultos`, `Día/Noche` y `Alto Contraste` + escalado de fuente (`A-`/`A+`).
   * Login como `POSTULANTE`: verificar menú reducido (6 ítems), descarga de los 3 PDFs, búsqueda global en Header, creación de postulación con PDF, pago vía Stripe (`PLAN-CONTADO` y `PLAN-2-CUOTAS`) y contador de visitas incrementando en el Footer.
   * Login como `DECANO`: verificar menú completo (9 ítems), actualización de un PDF normativo, habilitación, calificación, ranking/adjudicación, auditoría (verificando `LOGIN_FAIL` registrado) y gráficos en Dashboard.

### 6.2 Despliegue y Entrega (`tecnoweb.org.bo` y GitHub)
1. **GitHub:** Repositorio público en `https://github.com/<su_cuenta>/inf513-proyecto2` con historial de commits ordenados por fase (`feat(fase1): ...`, `feat(fase2): ...`, `feat(fase3): ...`, `feat(fase4): ...`).
2. **Documentación Técnica:** Actualizar `docs/DOCUMENTACION_TECNICA.md` y `README.md` con arquitectura de 3 capas, diagrama/resumen de las 22 tablas, credenciales demo y pasos de instalación.
3. **Empaquetado Tarball obligatorio (antes de las 20:00 hrs del día de entrega):**
   Excluir `node_modules`, `vendor`, `.git` y `.env` con claves privadas:
   ```bash
   tar --exclude='node_modules' --exclude='vendor' --exclude='.git' --exclude='.env' \
       -czvf 2026-2_INF513-P2_grupo09sa.tar.gz inf513-proyecto2/
   ```