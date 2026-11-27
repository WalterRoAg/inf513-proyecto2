import { createRoot } from 'react-dom/client'
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { lazy, Suspense, type ReactNode } from 'react'
import { Access } from './access'
import { Evaluacion, Postulaciones, Ranking } from './academic'
import { Convocatorias, Documentos, Usuarios } from './catalog'
import { Pagos } from './payments'
import { SessionProvider, useSession } from './session'
import { Shell } from './shell'
import './styles.css'

const Dashboard = lazy(() => import('./metrics').then(module => ({ default: module.Dashboard })))
const Auditoria = lazy(() => import('./metrics').then(module => ({ default: module.Auditoria })))

const screens = [
  ['dashboard', 'DASHBOARD', Dashboard], ['postulaciones', 'POSTULACIONES', Postulaciones],
  ['evaluacion', 'EVALUACION', Evaluacion], ['ranking', 'RANKING', Ranking],
  ['pagos', 'PAGOS', Pagos], ['usuarios', 'USUARIOS', Usuarios], ['auditoria', 'AUDITORIA', Auditoria],
] as const

function Guard({ permission, children }: { permission: string; children: ReactNode }) {
  const { perfil, menu, loading, error, restore } = useSession()
  const { pathname, search } = useLocation()
  if (loading) return <p role="status">Comprobando sesión…</p>
  if (error) return <p role="alert">{error} <button onClick={() => void restore()}>Reintentar</button></p>
  if (!perfil) return <Navigate to="/login" state={{ from: pathname + search }} replace />
  if (!menu.some(item => item.cod_menu === permission && item.ruta_frontend === pathname.replace(/\/$/, ''))) {
    return <><h1>Acceso denegado</h1><p>Su cuenta no tiene permiso para esta pantalla.</p></>
  }
  return children
}

function App() {
  const { perfil } = useSession()
  return <Shell><Routes key={perfil?.ci ?? 'publico'}>
    <Route index element={<Navigate to={perfil ? '/dashboard' : '/login'} replace />} />
    <Route path="/login" element={<Access key="login" />} />
    <Route path="/register" element={<Access key="register" register />} />
    <Route path="/documentos" element={<Documentos />} />
    <Route path="/convocatorias" element={<Convocatorias />} />
    {screens.map(([path, code, Screen]) => <Route key={path} path={'/' + path} element={
      <Guard permission={'MENU_' + code}><Suspense fallback={<p role="status">Cargando pantalla…</p>}><Screen /></Suspense></Guard>
    } />)}
    <Route path="*" element={<h1>Página no encontrada</h1>} />
  </Routes></Shell>
}

createRoot(document.getElementById('root')!).render(
  <BrowserRouter basename={import.meta.env.BASE_URL}><SessionProvider><App /></SessionProvider></BrowserRouter>,
)
