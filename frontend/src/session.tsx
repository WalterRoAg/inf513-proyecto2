import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'
import { failure, request, tokenKey } from './api'

export type Perfil = { ci: string; nombres: string; apellidos: string; cod_rol: string; tema_preferido?: string; modo_oscuro?: boolean }
export type Menu = { cod_menu: string; titulo: string; ruta_frontend: string; icono: string; puede_escribir: boolean }
type Sesion = { token: string; usuario: Perfil; menu: Menu[] }
type Context = {
  perfil: Perfil | null; menu: Menu[]; loading: boolean; error: string;
  restore: () => Promise<void>; signIn: (session: Sesion) => void; signOut: () => Promise<void>
}
const Session = createContext<Context | null>(null)

export function SessionProvider({ children }: { children: ReactNode }) {
  const [perfil, setPerfil] = useState<Perfil | null>(null)
  const [menu, setMenu] = useState<Menu[]>([])
  const [loading, setLoading] = useState(Boolean(localStorage.getItem(tokenKey)))
  const [error, setError] = useState('')
  const generation = useRef(0)

  const clear = useCallback(() => {
    generation.current++
    localStorage.removeItem(tokenKey)
    localStorage.removeItem('auxiliares:perfil')
    localStorage.removeItem('auxiliares:menu')
    setPerfil(null)
    setMenu([])
    setLoading(false)
    setError('')
  }, [])

  const restore = useCallback(async () => {
    if (!localStorage.getItem(tokenKey)) return
    const current = ++generation.current
    setLoading(true)
    setError('')
    try {
      const [usuario, items] = await Promise.all([request<Perfil>('/auth/me'), request<Menu[]>('/menu')])
      if (generation.current === current) {
        localStorage.setItem('auxiliares:perfil', JSON.stringify(usuario))
        localStorage.setItem('auxiliares:menu', JSON.stringify(items))
        setPerfil(usuario)
        setMenu(items)
      }
    } catch (error) {
      if (generation.current === current) setError(failure(error).mensaje)
    } finally {
      if (generation.current === current) setLoading(false)
    }
  }, [])

  useEffect(() => {
    window.addEventListener('sesion-expirada', clear)
    void restore()
    return () => window.removeEventListener('sesion-expirada', clear)
  }, [clear, restore])

  function signIn(session: Sesion) {
    generation.current++
    localStorage.setItem(tokenKey, session.token)
    localStorage.setItem('auxiliares:perfil', JSON.stringify(session.usuario))
    localStorage.setItem('auxiliares:menu', JSON.stringify(session.menu))
    setPerfil(session.usuario)
    setMenu(session.menu)
    setError('')
    setLoading(false)
  }

  async function signOut() {
    await request('/auth/logout', 'POST', {})
    clear()
  }

  return <Session.Provider value={{ perfil, menu, loading, error, restore, signIn, signOut }}>{children}</Session.Provider>
}

export function useSession() {
  const context = useContext(Session)
  if (!context) throw new Error('Sesión no inicializada.')
  return context
}
