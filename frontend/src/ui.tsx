import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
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
  return { busy, message, errors, run }
}

export function Feedback({ action }: { action: ReturnType<typeof useAction> }) {
  return <div role="status">{action.message}{Object.entries(action.errors).map(([key, messages]) =>
    <p key={key} id={'error-' + key}>{messages.join(' ')}</p>)}</div>
}

export type Field = { name: string; label: string; type?: string; optional?: boolean; options?: [string, string][]; defaultValue?: string; max?: number; min?: number; pattern?: string }

export function Form({ fields, submit, onSubmit, busy, errors = {} }: { fields: Field[]; submit: string; onSubmit: (data: FormData) => void; busy: boolean; errors?: Record<string, string[]> }) {
  function handle(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    onSubmit(new FormData(event.currentTarget))
  }
  return <form onSubmit={handle} className="form-grid">
    {fields.map(field => <label key={field.name}>{field.label}
      {field.options ? <select name={field.name} aria-label={field.label} defaultValue={field.defaultValue || ''} required={!field.optional}
        aria-invalid={Boolean(errors[field.name])} aria-describedby={errors[field.name] ? 'error-' + field.name : undefined}>
        <option value="">Seleccione</option>
        {field.options.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
      </select> : <input name={field.name} type={field.type || 'text'} required={!field.optional}
        aria-invalid={Boolean(errors[field.name])} aria-describedby={errors[field.name] ? 'error-' + field.name : undefined}
        defaultValue={field.defaultValue} min={field.min} max={field.max} pattern={field.pattern}
        step={field.type === 'number' ? 'any' : undefined} accept={field.type === 'file' ? '.pdf,application/pdf' : undefined} />}
    </label>)}
    <button className="primary" disabled={busy}>{submit}</button>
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
