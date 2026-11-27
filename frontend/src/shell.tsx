import { useEffect, useState, type ReactNode } from 'react'
import { Award, BarChart3, CheckSquare, ClipboardList, CreditCard, FileText, GraduationCap, LogOut, Megaphone, Menu as MenuIcon, Search, ShieldAlert, Users } from 'lucide-react'
import { Link, NavLink, useLocation } from 'react-router-dom'
import { request } from './api'
import { useSession } from './session'
import { Appearance } from './theme'
import { display, type Row } from './ui'

const categories = { convocatorias: 'Convocatorias', cargos: 'Cargos', documentos: 'Documentos', postulaciones: 'Postulaciones' }
const icons = { Award, BarChart3, CheckSquare, ClipboardList, CreditCard, FileText, Megaphone, ShieldAlert, Users }
const titles: Record<string, string> = {
  '/login': 'Inicio de sesión', '/register': 'Registro', '/dashboard': 'Dashboard y estadísticas',
  '/convocatorias': 'Convocatorias', '/documentos': 'Documentos normativos', '/postulaciones': 'Postulaciones',
  '/evaluacion': 'Evaluación y calificaciones', '/ranking': 'Ranking y plazas', '/pagos': 'Pagos y planes',
  '/usuarios': 'Usuarios', '/auditoria': 'Bitácora de auditoría',
}
type Results = Record<keyof typeof categories, Row[]>

export function SearchBox() {
  const { perfil } = useSession()
  const location = useLocation()
  const [term, setTerm] = useState('')
  const [results, setResults] = useState<Results>()
  const [error, setError] = useState(false)
  useEffect(() => { setTerm('') }, [location.key])
  useEffect(() => {
    setResults(undefined)
    setError(false)
    if (!perfil || term.trim().length < 2) return
    const control = new AbortController()
    const timer = setTimeout(() => {
      request<Results>('/busqueda?q=' + encodeURIComponent(term.trim()), 'GET', undefined, control.signal)
        .then(value => { if (!control.signal.aborted) setResults(value) })
        .catch(() => { if (!control.signal.aborted) setError(true) })
    }, 300)
    return () => { clearTimeout(timer); control.abort() }
  }, [term, perfil])
  if (!perfil) return null
  return <div className="search" onKeyDown={event => { if (event.key === 'Escape') setTerm('') }}>
    <Search size={17} aria-hidden="true" />
    <input type="search" aria-label="Búsqueda global" value={term} placeholder="Ej.: Buscar por materia, sigla o convocatoria…" onChange={event => setTerm(event.target.value)} />
    {term.trim().length >= 2 && <div className="search-results">
      {error ? <p role="alert">No se pudo buscar. Vuelva a escribir el término.</p> : !results ? <p role="status">Buscando…</p>
        : (Object.keys(categories) as (keyof Results)[]).map(category => <section key={category}>
          <h3>{categories[category]}</h3>
          {results[category].length ? results[category].map(row => {
            const id = row.cod_documento ?? (category === 'postulaciones' ? row.id : row.cod_convocatoria) ?? row.sigla
            const path = category === 'documentos' ? '/documentos' : category === 'postulaciones'
              ? perfil.cod_rol === 'EVALUADOR' ? '/evaluacion' : '/postulaciones' : '/convocatorias'
            return <Link key={String(id)} to={path + '?' + new URLSearchParams({ [category === 'cargos' ? 'cargo' : 'seleccion']: String(id) })}>
              {display(row.titulo ?? row.nombre ?? row.cod_convocatoria ?? id)}
            </Link>
          }) : <p>Sin resultados</p>}
        </section>)}
    </div>}
  </div>
}

type Visit = { ruta: string; contador: number | string; total_sitio?: number | string }
let lastEntry: { path: string; result: Promise<Visit> } | undefined

async function count(path: string) {
  try {
    return await request<Visit>('/visitas/registrar', 'POST', { ruta: path, titulo: titles[path] ?? 'Página no encontrada' })
  } catch {
    const [current, all] = await Promise.all([request<Visit>('/visitas?ruta=' + encodeURIComponent(path)), request<Visit[]>('/visitas')])
    return { ...current, total_sitio: all.reduce((sum, row) => sum + Number(row.contador), 0) }
  }
}

function Footer() {
  const { pathname } = useLocation()
  const [visit, setVisit] = useState<Visit>()
  const [unavailable, setUnavailable] = useState(false)
  useEffect(() => {
    setVisit(undefined)
    setUnavailable(false)
    if (lastEntry?.path !== pathname) lastEntry = { path: pathname, result: count(pathname) }
    let active = true
    lastEntry.result.then(value => { if (active) setVisit(value) }).catch(() => { if (active) setUnavailable(true) })
    return () => { active = false }
  }, [pathname])
  return <footer><span>2026 Sistema de Auxiliares · FICCT - UAGRM · INF513 · Grupo 09 SA</span><span>
    {visit?.ruta === pathname
      ? 'Visitas de esta página: ' + visit.contador + ' · Total del sitio: ' + (visit.total_sitio ?? 'sin datos')
      : unavailable ? 'Contador sin datos confirmados' : 'Consultando visitas…'}
  </span></footer>
}

export function Shell({ children }: { children: ReactNode }) {
  const { perfil, menu, signOut } = useSession()
  const { pathname } = useLocation()
  const [open, setOpen] = useState(false)
  const [error, setError] = useState('')
  useEffect(() => { setOpen(false) }, [pathname])
  return <div className={perfil ? 'shell signed' : 'shell'}>
    <a className="skip" href="#contenido">Saltar al contenido</a>
    <header className="topbar">
      {perfil && <button className="menu-toggle" aria-expanded={open} aria-controls="menu-principal" onClick={() => setOpen(!open)} aria-label="Menú"><MenuIcon size={22} /></button>}
      <Link className="brand" to={perfil ? '/dashboard' : '/login'}><GraduationCap size={26} aria-hidden="true" /> <span>FICCT–UAGRM<small>Selección de auxiliares</small></span></Link>
      <SearchBox />
      <Appearance />
      {!perfil && <nav className="public-links" aria-label="Navegación pública"><Link to="/convocatorias">Convocatorias</Link><Link to="/documentos">Normativa</Link><Link to="/login">Ingresar</Link></nav>}
    </header>
    {perfil && <aside className={open ? 'sidebar open' : 'sidebar'} id="menu-principal">
      <p className="identity"><strong>{perfil.nombres} {perfil.apellidos}</strong><small>{perfil.cod_rol}</small></p>
      <nav aria-label="Menú principal">
        {menu.map(item => {
          const Icon = icons[item.icono as keyof typeof icons] ?? FileText
          return <NavLink key={item.cod_menu} to={item.ruta_frontend}><Icon size={17} aria-hidden="true" />{item.titulo}</NavLink>
        })}
      </nav>
      <button onClick={() => { void signOut().catch(() => setError('No se pudo cerrar la sesión. Reintente.')) }}><LogOut size={16} aria-hidden="true" /> Cerrar sesión</button>
      {error && <p role="alert">{error}</p>}
    </aside>}
    <main id="contenido" tabIndex={-1}>{children}</main>
    <Footer />
  </div>
}
