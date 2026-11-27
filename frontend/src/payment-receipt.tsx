import { documentDate, InstitutionalDocument } from './institutional-document'
import { items, type Row } from './ui'

const paymentStates: Record<string, string> = {
  PENDIENTE: 'Pendiente', PAGADO: 'Pagado', FALLIDO: 'Fallido', REEMBOLSADO: 'Reembolsado',
  PAGADA: 'Pagada', VENCIDA: 'Vencida',
}
const currency = new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

export function paymentState(value: unknown) {
  return paymentStates[String(value)] ?? String(value ?? '—')
}

export function paymentAmount(value: unknown) {
  return value == null || !Number.isFinite(Number(value)) ? '—' : 'Bs ' + currency.format(Number(value))
}

export function paymentHolder(payment: Row) {
  const holder = payment.postulante as Row | null
  return [holder?.nombres, holder?.apellidos].filter(Boolean).join(' ') || '—'
}

export function PaymentReceipt({ payment }: { payment: Row }) {
  const application = payment.postulacion as Row | null
  const plan = payment.plan as Row | null
  const registeredBy = payment.registrado_por as Row | null
  const installments = items(payment.cuotas)
  const details: [string, unknown][] = [
    ['Titular de la transacción', paymentHolder(payment)],
    ['CI', payment.usuario_ci],
    ['Convocatoria', application?.convocatoria],
    ['Código de convocatoria', application?.cod_convocatoria],
    ['Cargo', application?.cargo],
    ['Plan de pago', plan?.nombre ?? payment.cod_plan],
    ['Fecha de pago (Bolivia)', documentDate(payment.fecha_pago)],
    ['Referencia de pago', payment.stripe_payment_intent_id],
  ]

  if (registeredBy) details.splice(2, 0, ['Inscripción registrada por', [registeredBy.nombres, registeredBy.apellidos].filter(Boolean).join(' ')])

  return <InstitutionalDocument titleId="receipt-title" title="Comprobante de pago"
    reference={'Transacción N.º ' + String(payment.id)} status={paymentState(payment.estado)} details={details}>
    <dl className="receipt-amounts">
      <div><dt>Monto total</dt><dd>{paymentAmount(payment.monto_total)}</dd></div>
      <div><dt>Monto cobrado</dt><dd>{paymentAmount(payment.monto_cobrado)}</dd></div>
      <div><dt>Saldo pendiente</dt><dd>{paymentAmount(payment.saldo_pendiente)}</dd></div>
    </dl>
    {installments.length > 0 && <section className="receipt-installments"><h3>Cuotas</h3>
      <table><thead><tr><th scope="col">Cuota</th><th scope="col">Estado</th><th scope="col">Vencimiento</th><th scope="col">Monto</th></tr></thead>
        <tbody>{installments.map(row => <tr key={String(row.id)}>
          <td>{String(row.numero_cuota)}</td><td>{paymentState(row.estado)}</td>
          <td>{String(row.fecha_vencimiento ?? '—')}</td><td>{paymentAmount(row.monto)}</td>
        </tr>)}</tbody></table>
    </section>}
  </InstitutionalDocument>
}
