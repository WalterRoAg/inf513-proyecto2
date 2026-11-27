import { useEffect, useRef, useState } from 'react'
import { Contrast, Monitor, Moon, Palette, Sun } from 'lucide-react'
import { request } from './api'
import { useSession } from './session'

const defaults = { theme: 'adultos', mode: 'auto', scale: 100, contrast: false }
const key = 'auxiliares:apariencia'
const modes = [
  { value: 'auto', label: 'Automático', Icon: Monitor },
  { value: 'dia', label: 'Día', Icon: Sun },
  { value: 'noche', label: 'Noche', Icon: Moon },
]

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
    <label><span className="appearance-label"><Palette size={16} aria-hidden="true" /> Tema</span><select aria-label="Tema" aria-describedby="ejemplo-tema" value={prefs.theme} onChange={event => update({ theme: event.target.value })}>
      <option value="adultos">Adultos</option><option value="jovenes">Jóvenes</option><option value="ninos">Niños</option>
    </select><small className="field-example" id="ejemplo-tema">Ej.: Adultos</small></label>
    <fieldset>
      <legend>Modo</legend>
      <div className="appearance-modes">
        {modes.map(({ value, label, Icon }) => <button key={value} type="button" aria-pressed={prefs.mode === value}
          onClick={() => { if (prefs.mode !== value) update({ mode: value }) }}>
          <Icon size={17} aria-hidden="true" /> {label}
        </button>)}
      </div>
    </fieldset>
    <div role="group" aria-label="Tamaño de texto">
      <button onClick={() => update({ scale: Math.max(85, prefs.scale - 10) })} aria-label="Reducir texto">A−</button>
      <button onClick={() => update({ scale: 100 })} aria-label="Restablecer tamaño">A</button>
      <button onClick={() => update({ scale: Math.min(130, prefs.scale + 10) })} aria-label="Aumentar texto">A+</button>
      <output> {prefs.scale}%</output>
    </div>
    <button type="button" className="appearance-contrast" aria-pressed={prefs.contrast} onClick={() => update({ contrast: !prefs.contrast })}>
      <Contrast size={17} aria-hidden="true" /> Alto contraste
    </button>
    {notice && <p role="status">{notice}</p>}
  </div></details>
}
