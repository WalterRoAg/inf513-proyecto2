import type { ReactNode } from 'react'
import logo from './assets/img/logo-ficct.png'

const dateTime = new Intl.DateTimeFormat('es-BO', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/La_Paz' })

export function documentDate(value: unknown) {
  const date = value ? new Date(String(value)) : null
  return date && Number.isFinite(date.getTime()) ? dateTime.format(date) : null
}

export function InstitutionalDocument({ titleId, title, reference, status, details, children }: {
  titleId: string
  title: string
  reference: string
  status: string
  details: [string, unknown][]
  children?: ReactNode
}) {
  return <article className="payment-receipt">
    <header className="receipt-brand">
      <img src={logo} alt="Escudo de la FICCT" width="52" height="61" />
      <div><strong>FICCT · UAGRM</strong><p>Facultad de Ingeniería en Ciencias de la Computación y Telecomunicaciones</p></div>
    </header>
    <div className="receipt-heading">
      <div><h2 id={titleId}>{title}</h2><p>{reference}</p></div>
      <strong className="receipt-state">{status}</strong>
    </div>
    <dl className="receipt-details">{details.map(([label, value]) =>
      <div key={label}><dt>{label}</dt><dd>{String(value ?? '-')}</dd></div>)}</dl>
    {children}
  </article>
}
