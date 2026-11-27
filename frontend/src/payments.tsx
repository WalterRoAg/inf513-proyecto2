import axios from 'axios'
import { useEffect, useRef, useState } from 'react'
import { api, apiUrl } from './api'
import { request } from './api'
import { useSession } from './session'
import { Feedback, fields, Form, items, options, queryPath, Result, Table, useAction, useData, type Row } from './ui'

type Attempt = { key: string; payload: Row }
const plansPath = '/pagos/planes'
const methodsPath = '/pagos/metodos'
const historyPath = '/pagos/transacciones'

function attemptKey(ci: string | undefined, kind: string, id: number) {
  return 'auxiliares:pago:' + JSON.stringify([apiUrl, ci, kind, id])
}

export function hasPendingEnrollment(ci: string | undefined, id: number) {
  try { return Boolean(localStorage.getItem(attemptKey(ci, 'inscripcion', id))) }
  catch { return false }
}

function usePayment(kind: 'inscripcion' | 'cuota', id: number, onConfirmed: () => void) {
  const { perfil } = useSession()
  const storageKey = attemptKey(perfil?.ci, kind, id)
  const action = useAction()
  const [pending, setPending] = useState(false)
  const busy = useRef(false)
  const path = kind === 'inscripcion' ? '/pagos/procesar' : '/pagos/cuotas/' + id + '/pagar'

  useEffect(() => {
    const update = () => {
      try { setPending(Boolean(localStorage.getItem(storageKey))) }
      catch { setPending(false) }
    }
    update()
    window.addEventListener('storage', update)
    return () => window.removeEventListener('storage', update)
  }, [storageKey])

  async function charge(payload?: Row) {
    if (busy.current || !perfil) return
    busy.current = true
    try {
      await action.run(async () => {
        const execute = async () => {
          let attempt: Attempt
          try {
            const stored = localStorage.getItem(storageKey)
            if (stored) attempt = JSON.parse(stored) as Attempt
            else if (payload) {
              attempt = { key: crypto.randomUUID(), payload }
              localStorage.setItem(storageKey, JSON.stringify(attempt))
            } else throw new Error('Sin intento pendiente.')
          } catch {
            throw new Error('No se pudo recuperar o guardar el intento en este navegador.')
          }
          setPending(true)
          try {
            const response = await api.post(path, attempt.payload, { headers: { 'Idempotency-Key': attempt.key } })
            if (response.data?.ok !== true) throw new Error('El resultado del cobro está pendiente de confirmación.')
            localStorage.removeItem(storageKey)
            setPending(false)
            onConfirmed()
          } catch (error) {
            const status = axios.isAxiosError(error) ? error.response?.status : undefined
            if (status === 402) {
              localStorage.removeItem(storageKey)
              setPending(false)
            }
            if (!status || status >= 500) throw new Error('Pago pendiente de confirmación. Reanude el mismo intento.')
            throw error
          }
        }
        if (navigator.locks) await navigator.locks.request(storageKey, { ifAvailable: true }, async lock => {
          if (!lock) throw new Error('El pago se está procesando en otra pestaña.')
          await execute()
        })
        else await execute()
      }, 'Pago confirmado.')
    } finally { busy.current = false }
  }
  return { pending, charge, action }
}

export function Checkout({ id, cost, onConfirmed }: { id: number; cost: unknown; onConfirmed: () => void }) {
  const plans = useData<unknown>(plansPath)
  const methods = useData<unknown>(methodsPath)
  const payment = usePayment('inscripcion', id, onConfirmed)
  return <section className="offer"><h3>Pago de inscripción</h3><p>Total: {String(cost ?? '—')} BOB</p>
    <Feedback action={payment.action} />
    {payment.pending ? <button disabled={payment.action.busy} onClick={() => void payment.charge()}>Reanudar pago</button>
      : <Result query={plans}><Result query={methods}>{items(methods.data).length ? <Form
        fields={[{ name: 'cod_plan', label: 'Plan de pago', options: options(items(plans.data), 'cod_plan', 'nombre') },
          { name: 'metodo_pago_id', label: 'Método de pago', options: items(methods.data).map(row => [String(row.id), String(row.marca ?? row.tipo) + ' • ' + String(row.ultimos_digitos ?? '')]),
            defaultValue: String(items(methods.data).find(row => row.predeterminado)?.id ?? '') }]}
        busy={payment.action.busy} submit="Confirmar pago" onSubmit={data => void payment.charge({ ...fields(data, ['metodo_pago_id']), postulacion_id: id })} />
        : <p>Agregue un método propio para continuar.</p>}</Result></Result>}
    {!payment.pending && <MethodForm onSaved={methods.refresh} />}
  </section>
}

function MethodForm({ onSaved }: { onSaved: () => void }) {
  const action = useAction()
  const [methodType, setMethodType] = useState('TARJETA_STRIPE')
  return <details><summary>Agregar método</summary>
    <p>En simulación, use los últimos cuatro dígitos 4242 para confirmar o 0002 para probar un rechazo.</p>
    <label>Tipo de método<select aria-label="Tipo de método" value={methodType} onChange={event => setMethodType(event.target.value)}>
      <option value="TARJETA_STRIPE">Tarjeta Stripe</option><option value="QR">QR</option><option value="TRANSFERENCIA">Transferencia</option>
    </select></label>
    <Form fields={[
      ...(methodType === 'TARJETA_STRIPE' ? [{ name: 'marca', label: 'Marca' },
        { name: 'ultimos_digitos', label: 'Últimos cuatro dígitos', pattern: '[0-9]{4}' },
        { name: 'stripe_payment_method_id', label: 'Referencia Stripe opcional', optional: true, pattern: 'pm_[A-Za-z0-9_]+' }] : []),
      { name: 'predeterminado', label: 'Método predeterminado', options: [['true', 'Sí'], ['false', 'No']], optional: true },
    ]} busy={action.busy} errors={action.errors} submit="Guardar método" onSubmit={data => void action.run(async () => {
      await request(methodsPath, 'POST', { ...fields(data, [], ['predeterminado']), tipo: methodType })
      onSaved()
    })} />
    <Feedback action={action} />
  </details>
}

function Cuota({ row, methods, refresh }: { row: Row; methods: Row[]; refresh: () => void }) {
  const payment = usePayment('cuota', Number(row.id), refresh)
  return <section className="offer"><h4>Cuota {String(row.numero_cuota)} · {String(row.estado)}</h4>
    <p>{String(row.monto)} BOB · Vence {String(row.fecha_vencimiento)}</p>
    <Feedback action={payment.action} />
    {payment.pending ? <button onClick={() => void payment.charge()} disabled={payment.action.busy}>Reanudar pago</button>
      : ['PENDIENTE', 'VENCIDA'].includes(String(row.estado)) && <Form
        fields={[{ name: 'metodo_pago_id', label: 'Método de cuota (opcional)', optional: true,
          options: methods.map(method => [String(method.id), String(method.marca ?? method.tipo) + ' • ' + String(method.ultimos_digitos ?? '')]) }]}
        busy={payment.action.busy} submit="Pagar cuota" onSubmit={data => void payment.charge(fields(data, ['metodo_pago_id']))} />}
  </section>
}

export function Pagos() {
  const { perfil, menu } = useSession()
  const writable = menu.some(item => item.cod_menu === 'MENU_PAGOS' && item.puede_escribir)
  const authority = ['ADMIN', 'DECANO', 'VICEDECANO'].includes(perfil?.cod_rol ?? '')
  const [filter, setFilter] = useState<Row>({})
  const [selected, setSelected] = useState<Row>()
  const [editPlan, setEditPlan] = useState<Row>()
  const [receipt, setReceipt] = useState<Row>()
  const dialog = useRef<HTMLDialogElement>(null)
  const methods = useData<unknown>(methodsPath)
  const plans = useData<unknown>(plansPath)
  const history = useData<unknown>(queryPath(historyPath, filter))
  const action = useAction()
  const refresh = () => { history.refresh(); methods.refresh(); plans.refresh() }
  const save = (path: string, method: string, data?: unknown) => void action.run(async () => {
    await request(path, method, data)
    refresh()
  })
  const current = items(history.data).find(row => row.id === selected?.id)
  return <><h1>Pagos y planes</h1><Feedback action={action} />
    <section className="card"><h2>Métodos de pago</h2><Result query={methods}><Table rows={items(methods.data)}
      columns={{ tipo: 'Tipo', marca: 'Marca', ultimos_digitos: 'Últimos dígitos', predeterminado: 'Predeterminado' }}
      actions={writable ? row => <><button onClick={() => save(methodsPath + '/' + row.id + '/predeterminado', 'PATCH', {})}>Establecer predeterminado</button>
        <button onClick={() => save(methodsPath + '/' + row.id, 'DELETE')}>Eliminar método</button></> : undefined} /></Result>
      {writable && <MethodForm onSaved={methods.refresh} />}
    </section>
    <section className="card"><h2>Planes de pago</h2><Result query={plans}><Table rows={items(plans.data)}
      columns={{ nombre: 'Plan', numero_cuotas: 'Cuotas', descripcion: 'Descripción' }}
      actions={authority && writable ? row => <button onClick={() => setEditPlan(row)}>Editar plan</button> : undefined} /></Result>
      {authority && writable && <details open={editPlan ? true : undefined}><summary>{editPlan ? 'Editar plan de pago' : 'Crear plan de pago'}</summary>
        {editPlan && <button onClick={() => setEditPlan(undefined)}>Nuevo plan</button>}
        <Form key={String(editPlan?.cod_plan ?? '')} fields={[
          ...(editPlan ? [] : [{ name: 'cod_plan', label: 'Código del plan' },
            { name: 'numero_cuotas', label: 'Número de cuotas', type: 'number', min: 1 }]),
          { name: 'nombre', label: 'Nombre del plan', defaultValue: String(editPlan?.nombre ?? '') },
          { name: 'descripcion', label: 'Descripción del plan', optional: true, defaultValue: String(editPlan?.descripcion ?? '') },
          ...(editPlan ? [{ name: 'activo', label: 'Plan activo', options: [['true', 'Sí'], ['false', 'No']] as [string, string][], defaultValue: 'true' }] : []),
        ]} busy={action.busy} submit="Guardar plan" onSubmit={data => save(editPlan ? plansPath + '/' + encodeURIComponent(String(editPlan.cod_plan)) : plansPath,
          editPlan ? 'PUT' : 'POST', fields(data, ['numero_cuotas'], ['activo']))} />
      </details>}
    </section>
    <section className="card"><h2>Historial de transacciones</h2>
      {authority && <Form fields={[{ name: 'usuario_ci', label: 'CI del titular', optional: true },
        { name: 'cod_convocatoria', label: 'Convocatoria', optional: true },
        { name: 'estado', label: 'Estado de transacción', optional: true, options: ['PENDIENTE', 'PAGADO', 'FALLIDO', 'REEMBOLSADO'].map(value => [value, value]) }]}
        busy={false} submit="Filtrar pagos" onSubmit={data => setFilter(fields(data))} />}
      <Result query={history}><Table rows={items(history.data)} columns={{ id: 'Transacción', cod_plan: 'Plan', monto_total: 'Monto (BOB)', monto_cobrado: 'Cobrado (BOB)', saldo_pendiente: 'Saldo (BOB)', estado: 'Estado' }}
        actions={row => <><button onClick={() => setSelected(row)}>Ver cuotas</button>
          <button onClick={() => void action.run(async () => {
            setReceipt(await request<Row>(historyPath + '/' + row.id + '/comprobante'))
            dialog.current?.showModal()
          }, 'Comprobante consultado.')}>Ver comprobante</button></>} /></Result>
      {current && <section><h3>Cuotas de la transacción {String(current.id)}</h3>{items(current.cuotas).map(row =>
        writable && current.usuario_ci === perfil?.ci
          ? <Cuota key={String(row.id)} row={row} methods={items(methods.data)} refresh={refresh} />
          : <p key={String(row.id)}>Cuota {String(row.numero_cuota)} · {String(row.estado)} · {String(row.monto)} BOB</p>)}</section>}
    </section>
    <dialog ref={dialog} aria-labelledby="receipt-title"><h2 id="receipt-title">Comprobante de pago</h2>
      {receipt && <dl>{Object.entries({ Referencia: receipt.stripe_payment_intent_id ?? receipt.id, Estado: receipt.estado, Plan: receipt.cod_plan,
        'Monto (BOB)': receipt.monto_total, Fecha: receipt.fecha_pago }).map(([label, value]) =>
        <div key={label}><dt>{label}</dt><dd>{String(value ?? '—')}</dd></div>)}</dl>}
      <button onClick={() => window.print()}>Imprimir comprobante</button><form method="dialog"><button>Cerrar</button></form>
    </dialog>
  </>
}
