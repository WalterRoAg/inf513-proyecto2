import { useRef, useState } from 'react'
import { ArrowUpRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Bar, BarChart, CartesianGrid, Legend, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import banner from './assets/img/banner-ficct.webp'
import logo from './assets/img/logo-ficct.png'
import { useSession } from './session'
import { display, fields, Form, items, queryPath, Result, Table, useData, type Field, type Row } from './ui'

const labels: Record<string, string> = {
  convocatorias_abiertas: 'Convocatorias abiertas', total_postulaciones: 'Postulaciones',
  postulantes_habilitados: 'Habilitados', plazas_asignadas: 'Plazas adjudicadas',
  postulaciones_por_estado: 'Postulaciones por estado', plazas_por_convocatoria: 'Plazas por convocatoria',
  transacciones_por_estado: 'Pagos por estado', top_rutas: 'Páginas más visitadas',
  logins_por_dia: 'Accesos por día', logins_exitosos: 'Inicios de sesión exitosos', logins_fallidos: 'Intentos fallidos',
}

const label = (key: string) => labels[key] ?? key.replaceAll('_', ' ')

function Indicators({ values }: { values: Row }) {
  return <dl className="cards">{Object.entries(values).map(([key, value]) =>
    <div className="card kpi" key={key}><dt>{label(key)}</dt><dd>{display(value)}</dd></div>)}</dl>
}

function Series({ name, data }: { name: string; data: Row[] }) {
  const headings = Object.keys(data[0] ?? {})
  const keys = headings.filter(key => data.every(row => row[key] !== null && Number.isFinite(Number(row[key]))))
  const dimension = headings.find(key => !keys.includes(key))
  return <section className="card"><h3>{label(name)}</h3>
    {keys.length > 0 && <div className="chart" aria-hidden="true">
      <ResponsiveContainer width="100%" height={250}>
        <BarChart data={data.map(row => ({ ...row, ...Object.fromEntries(keys.map(key => [key, Number(row[key])])) }))}>
          <CartesianGrid strokeDasharray="3 3" /><XAxis dataKey={dimension} /><YAxis /><Tooltip /><Legend />
          {keys.map((key, index) => <Bar key={key} dataKey={key} name={label(key)} fill={['var(--accent)', '#0c8b87', '#937325'][index % 3]} />)}
        </BarChart>
      </ResponsiveContainer>
    </div>}
    <Table rows={data} columns={Object.fromEntries(headings.map(key => [key, label(key)]))} />
  </section>
}

function Metrics({ values }: { values: Row }) {
  return <>{Object.entries(values).map(([key, value]) => {
    if (Array.isArray(value)) return <Series key={key} name={key} data={items(value)} />
    if (value && typeof value === 'object') return <section key={key}><h2>{label(key)}</h2>
      <Metrics values={value as Row} /></section>
    return null
  })}<Indicators values={Object.fromEntries(Object.entries(values).filter(([, value]) => typeof value !== 'object' || value === null))} /></>
}

const roleLabels: Record<string, string> = {
  ADMIN: 'Administrador', DECANO: 'Decano', VICEDECANO: 'Vicedecano', EVALUADOR: 'Evaluador', POSTULANTE: 'Postulante',
}

const roleShortcuts: Record<string, string[]> = {
  ADMIN: ['/usuarios', '/auditoria', '/convocatorias'],
  DECANO: ['/convocatorias', '/evaluacion', '/ranking'],
  VICEDECANO: ['/evaluacion', '/ranking', '/convocatorias'],
  EVALUADOR: ['/evaluacion', '/ranking', '/convocatorias'],
  POSTULANTE: ['/convocatorias', '/postulaciones', '/pagos'],
}

export function Dashboard() {
  const statistics = useData<Row>('/dashboard/estadisticas')
  const { perfil, menu } = useSession()
  const role = perfil?.cod_rol ?? ''
  const shortcuts = (roleShortcuts[role] ?? []).flatMap(path => menu.filter(item => item.ruta_frontend === path))
  return <>
    <section className="dashboard-identity card" aria-labelledby="dashboard-title">
      <img className="dashboard-watermark" src={banner} alt="" width={739} height={415} />
      <div className="dashboard-identity-heading">
        <img className="institutional-emblem" src={logo} alt="Escudo de la FICCT" width={250} height={293} />
        <div>
          <p className="institutional-kicker">FICCT - UAGRM</p>
          <h1 id="dashboard-title">Dashboard y estadísticas</h1>
          {perfil && <p className="dashboard-greeting">Te damos la bienvenida, <strong>{perfil.nombres}</strong>
            {' · '}{roleLabels[role] ?? role}</p>}
        </div>
      </div>
      {shortcuts.length > 0 && <nav className="dashboard-shortcuts" aria-label="Accesos rápidos">
        {shortcuts.map(item => <Link key={item.cod_menu} to={item.ruta_frontend}>
          {item.titulo} <ArrowUpRight size={17} aria-hidden="true" />
        </Link>)}
      </nav>}
    </section>
    <Result query={statistics}>{statistics.data && <><Indicators values={(statistics.data.kpis as Row) ?? {}} />
      <Metrics values={Object.fromEntries(Object.entries(statistics.data).filter(([key]) => key !== 'kpis'))} /></>}</Result>
  </>
}

const filters: Field[] = [['accion', 'Acción'], ['entidad', 'Entidad'], ['ip_origen', 'Dirección IP'],
  ['usuario_ci', 'CI'], ['q', 'Buscar en auditoría'], ['fecha_desde', 'Desde'], ['fecha_hasta', 'Hasta']]
  .map(([name, title]) => ({ name, label: title, optional: true, type: name.startsWith('fecha') ? 'date' : 'text',
    example: name === 'q' ? 'LOGIN_FAIL o /api/postulaciones' : undefined }))

export function Auditoria() {
  const [filter, setFilter] = useState<Row>({ page: 1 })
  const [entry, setEntry] = useState<Row>()
  const dialog = useRef<HTMLDialogElement>(null)
  const summary = useData<Row>('/auditoria/resumen')
  const list = useData<Row>(queryPath('/auditoria', filter))
  const page = Number(list.data?.current_page || filter.page)
  return <><h1>Bitácora de auditoría</h1>
    <Result query={summary}>{summary.data && <>
      <Indicators values={{ logins_exitosos: summary.data.logins_exitosos, logins_fallidos: summary.data.logins_fallidos,
        accesos_denegados: summary.data.accesos_denegados }} />
      <details className="card"><summary>Recursos más consultados</summary>
        <Table rows={items(summary.data.top_recursos)} columns={{ recurso: 'Recurso', total: 'Total' }} /></details>
    </>}</Result>
    <Form fields={filters} submit="Filtrar auditoría" busy={false} onSubmit={data => setFilter({ ...fields(data), page: 1 })} />
    <Result query={list}><Table rows={items(list.data)} columns={{ fecha: 'Fecha', usuario_ci: 'Actor', correo_intento: 'Correo de intento',
      ip_origen: 'IP', accion: 'Acción', recurso: 'Recurso' }} actions={row => <button onClick={() => { setEntry(row); dialog.current?.showModal() }}>Ver detalle</button>} />
      <p>Página {page} de {String(list.data?.last_page ?? 1)}</p>
      <button disabled={page <= 1} onClick={() => setFilter({ ...filter, page: page - 1 })}>Anterior</button>
      <button disabled={page >= Number(list.data?.last_page ?? 1)} onClick={() => setFilter({ ...filter, page: page + 1 })}>Siguiente</button>
    </Result>
    <dialog ref={dialog} aria-labelledby="audit-title"><h2 id="audit-title">Detalle de auditoría</h2>
      <pre>{JSON.stringify(entry?.detalle ?? {}, null, 2)}</pre><form method="dialog"><button>Cerrar</button></form>
    </dialog>
  </>
}
