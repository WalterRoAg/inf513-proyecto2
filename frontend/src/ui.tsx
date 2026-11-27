import { useEffect, useId, useState, type FormEvent, type ReactNode } from 'react'
import { failure, request } from './api'

export type Row = Record<string, unknown>
export function items(data: unknown): Row[] {
  if (Array.isArray(data)) return data as Row[]
  if (data && typeof data === 'object' && 'data' in data) return items(data.data)
  return []
}

export function useData<T>(path: string) {
  const [response, setResponse] = useState<{ path: string; data: T }>()
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(Boolean(path))
  const [version, setVersion] = useState(0)
  useEffect(() => {
    setError('')
    setLoading(Boolean(path))
    if (!path) return
    const controller = new AbortController()
    request<T>(path, 'GET', undefined, controller.signal)
      .then(data => { if (!controller.signal.aborted) setResponse({ path, data }) })
      .catch(error => { if (!controller.signal.aborted) setError(failure(error).mensaje) })
      .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [path, version])
  const data = response?.path === path ? response.data : undefined
  return { data, error, loading: loading && data === undefined, refresh: () => setVersion(value => value + 1) }
}

export function Result({ query, children }: { query: ReturnType<typeof useData>; children: ReactNode }) {
  if (query.loading) return <p role="status">Cargando…</p>
  if (query.error) return <div role="alert">{query.error} <button onClick={query.refresh}>Reintentar</button></div>
  return children
}

export function useAction() {
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  async function run(action: () => Promise<void>, success = 'Cambios guardados.') {
    if (busy) return
    setBusy(true)
    setMessage('')
    setErrors({})
    try {
      await action()
      setMessage(success)
    } catch (error) {
      const result = failure(error)
      setMessage(result.mensaje)
      setErrors(result.errors || {})
    } finally {
      setBusy(false)
    }
  }
  const reset = () => { setMessage(''); setErrors({}) }
  return { busy, message, errors, run, reset }
}

export function Feedback({ action }: { action: ReturnType<typeof useAction> }) {
  return <div role="status">{action.message}{Object.entries(action.errors).map(([key, messages]) =>
    <p key={key} id={'error-' + key}>{messages.join(' ')}</p>)}</div>
}

export type Field = { name: string; label: string; type?: string; optional?: boolean; options?: [string, string][]; defaultValue?: string; max?: number; min?: number; pattern?: string; example?: string; autoComplete?: string }

const fieldExamples: Record<string, string> = {
  ci: '9876543',
  usuario_ci: '9876543',
  registro: '210000000',
  nombres: 'María Elena',
  apellidos: 'Mamani Quispe',
  correo: 'pedrito.mamani@ficct.uagrm.edu.bo',
  telefono: '71234567',
  password: '********',
  password_confirmation: '********',
  cod_rol: 'Postulante',
  rol: 'Evaluador',
  activo: 'Activo',
  cod_convocatoria: 'CONV-01-2026-DOC',
  titulo: 'Auxiliatura de Tecnología Web',
  gestion: '2026-1',
  tipo_auxiliatura: 'Docencia de asignatura',
  estado: 'Abierta',
  fecha_inicio: '01/03/2026',
  fecha_fin: '31/03/2026',
  plazas_totales: '20',
  max_postulaciones: '2',
  costo_inscripcion: '150.00',
  sigla: 'INF513',
  sigla_cargo: 'INF513',
  nombre: 'Tecnología Web',
  carrera_area: 'Ingeniería Informática',
  tipo_cargo: 'Asignatura',
  plazas: '5',
  area: 'Práctico',
  peso: '40.00',
  cod_documento: 'RES-021-2023',
  archivo: 'expediente-210000000.pdf',
  descripcion_expediente: 'Historial académico de la FICCT',
  modalidad: 'Presencial',
  evaluador_ci: 'Marcos Rojas',
  tipo: 'Requisitos',
  requisito: 'Historial académico vigente',
  cumple: 'Cumple',
  observacion: 'Historial académico verificado',
  criterio: 'Promedio de Tecnología Web',
  puntaje: '85.50',
  justificacion: 'Mayor promedio en materias del área',
  cod_plan: 'PLAN-2-CUOTAS',
  metodo_pago_id: 'Visa • 4242',
  marca: 'Visa',
  ultimos_digitos: '4242',
  stripe_payment_method_id: 'pm_demo_4242',
  predeterminado: 'Sí',
  numero_cuotas: '2',
  accion: 'LOGIN_FAIL',
  entidad: 'postulacion',
  ip_origen: '192.0.2.10',
  fecha_desde: '01/11/2026',
  fecha_hasta: '30/11/2026',
}

export function Form({ fields, submit, onSubmit, busy, busyLabel, errors = {}, inlineErrors = false }: { fields: Field[]; submit: string; onSubmit: (data: FormData) => void; busy: boolean; busyLabel?: string; errors?: Record<string, string[]>; inlineErrors?: boolean }) {
  const formId = useId()
  function handle(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    onSubmit(new FormData(event.currentTarget))
  }
  return <form onSubmit={handle} className="form-grid" aria-busy={busy}>
    {fields.map(field => {
      const example = 'Ej.: ' + (field.example ?? fieldExamples[field.name] ?? field.label)
      const nativeHint = field.type === 'date' || field.type === 'file'
      const hintId = formId + '-' + field.name
      const errorId = inlineErrors ? hintId + '-error' : 'error-' + field.name
      const descriptions = [errors[field.name] ? errorId : '', nativeHint ? hintId : ''].filter(Boolean).join(' ')
      return <label key={field.name}>{field.label}
        {field.options ? <select name={field.name} aria-label={field.label} defaultValue={field.defaultValue || ''} required={!field.optional}
          aria-invalid={Boolean(errors[field.name])} aria-describedby={descriptions || undefined}>
          <option value="">{example}</option>
          {field.options.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select> : <input name={field.name} type={field.type || 'text'} required={!field.optional}
          aria-label={nativeHint || inlineErrors ? field.label : undefined} placeholder={nativeHint ? undefined : example}
          aria-invalid={Boolean(errors[field.name])} aria-describedby={descriptions || undefined}
          defaultValue={field.defaultValue} min={field.min} max={field.max} pattern={field.pattern} autoComplete={field.autoComplete}
          step={field.type === 'number' ? 'any' : undefined} accept={field.type === 'file' ? '.pdf,application/pdf' : undefined} />}
        {nativeHint && <small id={hintId} className="field-example">{example}</small>}
        {inlineErrors && errors[field.name] && <small id={errorId} className="field-error">{errors[field.name].join(' ')}</small>}
      </label>
    })}
    <button className="primary" disabled={busy}>{busy && busyLabel ? busyLabel : submit}</button>
  </form>
}

export function fields(data: FormData, numbers: string[] = [], booleans: string[] = []): Row {
  return Object.fromEntries([...data.entries()].filter(([, value]) => value !== '').map(([key, value]) =>
    [key, numbers.includes(key) ? Number(value) : booleans.includes(key) ? value === 'true' : value]))
}

export function validatePdf(data: FormData, limit: number) {
  const pdf = data.get('archivo')
  if (!(pdf instanceof File) || !pdf.name.toLowerCase().endsWith('.pdf') || pdf.size === 0 || pdf.size > limit * 1024 * 1024) {
    throw new Error('Seleccione un PDF de hasta ' + limit + ' MiB.')
  }
}

export function Table({ rows, columns, actions }: { rows: Row[]; columns: Record<string, string>; actions?: (row: Row) => ReactNode }) {
  if (!rows.length) return <p>Sin registros para mostrar.</p>
  return <div className="table-scroll" tabIndex={0} aria-label="Tabla de resultados"><table><thead><tr>
    {Object.values(columns).map(label => <th key={label} scope="col">{label}</th>)}
    {actions && <th scope="col">Acciones</th>}
  </tr></thead><tbody>{rows.map((row, index) => <tr key={String(row.id ?? row.ci ?? index)}>
    {Object.keys(columns).map(key => <td key={key}>{display(row[key])}</td>)}
    {actions && <td>{actions(row)}</td>}
  </tr>)}</tbody></table></div>
}

export function display(value: unknown): string {
  if (value == null) return '—'
  if (typeof value === 'boolean') return value ? 'Sí' : 'No'
  return typeof value === 'object' ? JSON.stringify(value) : String(value)
}

export function options(rows: Row[], key: string, label: string): [string, string][] {
  return rows.map(row => [String(row[key]), String(row[label] ?? row[key])])
}

export function queryPath(path: string, values: Record<string, unknown>) {
  const query = new URLSearchParams()
  for (const [key, value] of Object.entries(values)) if (value !== '') query.set(key, String(value))
  return query.size ? path + '?' + query : path
}
