import { useEffect, useRef, useState } from 'react'
import { request } from './api'
import { useSession } from './session'

const defaults = { theme: 'adultos', mode: 'auto', scale: 100, contrast: false }
const key = 'auxiliares:apariencia'

function initial() {
  try { return { ...defaults, ...JSON.parse(localStorage.getItem(key) || '{}') } as typeof defaults }
  catch { return defaults }
}

export function Appearance() {
  const { perfil } = useSession()
  const [prefs, setPrefs] = useState(initial)
  const [hour, setHour] = useState(() => new Date().getHours())
  const [notice, setNotice] = useState('')
  const synchronization = useRef(Promise.resolve())
  const night = prefs.mode === 'noche' || (prefs.mode === 'auto' && (hour < 6 || hour >= 18))

  useEffect(() => {
    const update = () => setHour(new Date().getHours())
    const timer = setInterval(update, 1000)
    document.addEventListener('visibilitychange', update)
    return () => { clearInterval(timer); document.removeEventListener('visibilitychange', update) }
  }, [])

  useEffect(() => {
    if (!perfil) return
    setPrefs(value => ({ ...value, theme: perfil.tema_preferido || value.theme,
      mode: value.mode === 'auto' ? 'auto' : perfil.modo_oscuro ? 'noche' : 'dia' }))
  }, [perfil])

  useEffect(() => {
    const root = document.documentElement
    root.dataset.theme = prefs.theme
    root.dataset.mode = night ? 'noche' : 'dia'
    root.dataset.contrast = prefs.contrast ? 'alto' : 'normal'
    root.style.fontSize = prefs.scale + '%'
    localStorage.setItem(key, JSON.stringify(prefs))
  }, [prefs, night])

  function update(changes: Partial<typeof defaults>) {
    const next = { ...prefs, ...changes }
    setPrefs(next)
    if (perfil && (changes.mode || changes.theme)) {
      const actor = perfil.ci
      synchronization.current = synchronization.current.then(async () => {
        const current = await request<{ ci: string }>('/auth/me')
        if (current.ci === actor) await request('/auth/preferencias', 'PATCH', {
          tema_preferido: next.theme, modo_oscuro: next.mode === 'auto' ? hour < 6 || hour >= 18 : next.mode === 'noche',
        })
      }).catch(() => setNotice('La preferencia se guardó en este navegador.'))
    }
  }

  return <details className="appearance"><summary>Apariencia</summary><div className="appearance-panel">
    <label>Tema<select aria-label="Tema" value={prefs.theme} onChange={event => update({ theme: event.target.value })}>
      <option value="adultos">Adultos</option><option value="jovenes">Jóvenes</option><option value="ninos">Niños</option>
    </select></label>
    <label>Modo<select aria-label="Modo" value={prefs.mode} onChange={event => update({ mode: event.target.value })}>
      <option value="auto">Automático</option><option value="dia">Día</option><option value="noche">Noche</option>
    </select></label>
    <div role="group" aria-label="Tamaño de texto">
      <button onClick={() => update({ scale: Math.max(85, prefs.scale - 10) })} aria-label="Reducir texto">A−</button>
      <button onClick={() => update({ scale: 100 })} aria-label="Restablecer tamaño">A</button>
      <button onClick={() => update({ scale: Math.min(130, prefs.scale + 10) })} aria-label="Aumentar texto">A+</button>
      <output> {prefs.scale}%</output>
    </div>
    <button aria-pressed={prefs.contrast} onClick={() => update({ contrast: !prefs.contrast })}>Alto contraste</button>
    {notice && <p role="status">{notice}</p>}
  </div></details>
}
