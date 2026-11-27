import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { download, request } from './api'
import { meritLabels, readMeritScale } from './catalog'
import { Checkout, hasPendingEnrollment } from './payments'
import { useSession } from './session'
import { Feedback, fields, Form, items, options, queryPath, Result, Table, useAction, useData, validatePdf, type Field, type Row } from './ui'

const file: Field[] = [{ name: 'descripcion_expediente', label: 'Descripción del expediente' },
  { name: 'archivo', label: 'Expediente PDF', type: 'file' }]
const columns = { id: 'Postulación', sigla_cargo: 'Cargo', estado: 'Estado', decision_evaluacion: 'Decisión', puntaje_meritos: 'Méritos', puntaje_examen: 'Examen', puntaje_final: 'Puntaje final' }

function Expedientes({ row }: { row: Row }) {
  const action = useAction()
  return <><h3>Expedientes privados</h3><Feedback action={action} />
    <Table rows={items(row.expedientes)} columns={{ descripcion: 'Descripción', creado_en: 'Fecha' }} actions={exp => <button
      onClick={() => void action.run(() => download('/expedientes/' + exp.id + '/descargar', 'expediente-' + exp.id), 'Descarga solicitada.')}>Descargar expediente</button>} /></>
}

export function Postulaciones() {
  const { perfil, menu } = useSession()
  const [params, setParams] = useSearchParams()
  const [code, setCode] = useState(params.get('convocatoria') || '')
  const [filter, setFilter] = useState<Row>({})
  const checkout = useData<Row>(code ? '/convocatorias/' + encodeURIComponent(code) : '')
  const catalogue = useData<unknown>('/convocatorias?vigente=1')
  const list = useData<unknown>(queryPath('/postulaciones', filter))
  const id = params.get('seleccion')
  const detail = useData<Row>(id ? '/postulaciones/' + encodeURIComponent(id) : '')
  const canCreate = perfil?.cod_rol === 'POSTULANTE' && menu.some(item => item.cod_menu === 'MENU_POSTULACIONES' && item.puede_escribir)
  const action = useAction()
  const refresh = () => { list.refresh(); detail.refresh() }
  return <><h1>Postulaciones</h1><Feedback action={action} />
    {canCreate && <section className="card"><h2>Nueva postulación</h2>
      <label>Convocatoria<select aria-label="Convocatoria" value={code} onChange={event => setCode(event.target.value)}><option value="">Ej.: Docencia de asignatura</option>
        {items(catalogue.data).map(row => <option key={String(row.cod_convocatoria)} value={String(row.cod_convocatoria)}>{String(row.titulo)}</option>)}
      </select></label>
      {code && <Result query={checkout}>{checkout.data?.inscripcion_abierta ? <Form key={code} fields={[
        { name: 'sigla_cargo', label: 'Oferta', options: options(items(checkout.data?.ofertas).filter(offer => Number(offer.plazas) > 0), 'sigla_cargo', 'sigla_cargo') },
        { name: 'modalidad', label: 'Modalidad', options: [['PRESENCIAL', 'Presencial'], ['VIRTUAL', 'Virtual'], ['AMBAS', 'Ambas']] },
        ...file,
      ]} submit="Enviar postulación" busy={action.busy} onSubmit={data => void action.run(async () => {
        validatePdf(data, 5)
        data.set('cod_convocatoria', code)
        const created = await request<{ postulacion: Row }>('/postulaciones', 'POST', data)
        setParams({ seleccion: String(created.postulacion.id) })
        refresh()
      })} /> : <p>Esta convocatoria no admite postulaciones en este momento.</p>}</Result>}
    </section>}
    <Form fields={[{ name: 'cod_convocatoria', label: 'Código de convocatoria', optional: true },
      { name: 'sigla_cargo', label: 'Sigla del cargo', optional: true },
      { name: 'estado', label: 'Estado', example: 'Registrada', optional: true, options: ['PENDIENTE_PAGO', 'REGISTRADA', 'HABILITADO', 'INHABILITADO', 'GANADOR'].map(value => [value, value]) }]}
      submit="Filtrar postulaciones" busy={false} onSubmit={data => setFilter(fields(data))} />
    <Result query={list}><Table rows={items(list.data)} columns={columns}
      actions={row => <button onClick={() => setParams({ seleccion: String(row.id) })}>Ver postulación</button>} /></Result>
    {id && <Result query={detail}>{detail.data && <section className="card"><h2>Postulación {id}</h2><p>Estado: {String(detail.data.estado)}</p>
      <Expedientes row={detail.data} />
      {canCreate && (detail.data.estado === 'PENDIENTE_PAGO' || hasPendingEnrollment(perfil?.ci, Number(id))) &&
        <Checkout id={Number(id)} cost={(detail.data.convocatoria as Row)?.costo_inscripcion} onConfirmed={refresh} />}
      {canCreate && ['PENDIENTE_PAGO', 'REGISTRADA'].includes(String(detail.data.estado)) &&
        <Form fields={file} submit="Adjuntar expediente" busy={action.busy} onSubmit={data => void action.run(async () => {
          validatePdf(data, 5)
          await request('/postulaciones/' + id + '/expedientes', 'POST', data)
          refresh()
        })} />}
    </section>}</Result>}
  </>
}

export function Evaluacion() {
  const { perfil, menu } = useSession()
  const authority = ['ADMIN', 'DECANO', 'VICEDECANO'].includes(perfil?.cod_rol ?? '')
  const writable = menu.some(item => item.cod_menu === 'MENU_EVALUACION' && item.puede_escribir)
  const [params, setParams] = useSearchParams()
  const [filter, setFilter] = useState<Row>({})
  const id = params.get('seleccion')
  const list = useData<unknown>(queryPath('/postulaciones', filter))
  const detail = useData<Row>(id ? '/postulaciones/' + encodeURIComponent(id) : '')
  const assignments = useData<unknown>(id ? '/evaluacion/asignaciones/' + encodeURIComponent(id) : '')
  const evaluators = useData<unknown>(authority && writable ? '/usuarios?rol=EVALUADOR&activo=true' : '')
  const conv = useData<Row>(detail.data ? '/convocatorias/' + encodeURIComponent(String(detail.data.cod_convocatoria)) : '')
  const action = useAction()
  const offer = items(conv.data?.ofertas).find(item => item.sigla_cargo === detail.data?.sigla_cargo)
  const areas = items(offer?.areas_examen)
  const assigned = items(assignments.data).filter(row => row.evaluador_ci === perfil?.ci).map(row => row.tipo)
  const can = (...types: unknown[]) => writable && (authority || types.some(type => assigned.includes(type)))
  const mayDecide = perfil?.cod_rol === 'EVALUADOR' && writable && assigned.includes('REQUISITOS')
  const checklist = items(detail.data?.checklist)
  const baremo = readMeritScale(conv.data?.baremo_meritos)
  const rubros = Object.entries(baremo)
  const areaOptions = (areas.length ? options(areas, 'area', 'area') : [['general', 'General']] as [string, string][])
    .filter(([value]) => can('EXAMEN', 'MERITOS_Y_EXAMEN', value))
  const send = (path: string, method: string, body: Row) => void action.run(async () => {
    try { await request('/evaluacion' + path, method, body) }
    finally { list.refresh(); detail.refresh(); assignments.refresh() }
  })
  return <><h1>Evaluación y calificaciones</h1><Feedback action={action} />
    <Form fields={[{ name: 'cod_convocatoria', label: 'Código de convocatoria', optional: true }]} submit="Filtrar evaluación" busy={false} onSubmit={data => setFilter(fields(data))} />
    <Table rows={items(list.data)} columns={columns} actions={row => row.estado === 'PENDIENTE_PAGO' ? <span>Pendiente de pago</span>
      : <button onClick={() => setParams({ seleccion: String(row.id) })}>Evaluar postulación</button>} />
    {id && <Result query={detail}>{detail.data && <section className="card"><h2>Evaluar postulación {id}</h2>
      <p>Estado: {String(detail.data.estado)} · Puntaje final: {String(detail.data.puntaje_final ?? '—')}</p>
      <Expedientes row={detail.data} />
      <h3>Asignaciones</h3>
      <Result query={assignments}><Table rows={items(assignments.data)} columns={{ evaluador_ci: 'Evaluador', tipo: 'Tipo' }} /></Result>
      {detail.data.estado !== 'PENDIENTE_PAGO' && <>
        {authority && writable && <Form fields={[
          { name: 'evaluador_ci', label: 'Evaluador activo', options: options(items(evaluators.data), 'ci', 'nombres') },
          { name: 'tipo', label: 'Tipo de asignación', options: ['REQUISITOS', 'MERITOS', 'EXAMEN', 'MERITOS_Y_EXAMEN', ...areas.map(row => String(row.area))].map(value => [value, value]) },
        ]} busy={action.busy} submit="Asignar evaluador" onSubmit={data => send('/asignar', 'POST', { ...fields(data), postulacion_id: Number(id) })} />}
        <h3>Checklist de habilitación</h3>
        <p>Decisión: {String(detail.data.decision_evaluacion ?? 'Pendiente')} · {detail.data.cumple_checklist ? 'Todos los requisitos verificados' : 'Hay requisitos pendientes o incumplidos'}</p>
        <Table rows={checklist.map(row => ({ ...row, resultado: row.cumple == null ? 'Pendiente' : row.cumple ? 'Cumple' : 'No cumple' }))}
          columns={{ nombre: 'Requisito', minimo: 'Mínimo', valor_verificado: 'Verificado', resultado: 'Resultado', observacion: 'Evidencia u observación' }} />
        {can('REQUISITOS') && detail.data.estado !== 'GANADOR' && <Form fields={[
          { name: 'requisito', label: 'Requisito', options: options(checklist, 'codigo', 'nombre') },
          { name: 'cumple', label: 'Cumplimiento', options: [['true', 'Cumple'], ['false', 'No cumple']] },
          { name: 'valor_verificado', label: 'PPA o semestre verificado', type: 'number', optional: true, min: 0, max: 100, example: '75.50' },
          { name: 'observacion', label: 'Evidencia u observación', example: 'PPA 75.50 según historial académico' }]} busy={action.busy} submit="Guardar requisito"
          onSubmit={data => send('/requisitos', 'POST', { ...fields(data, ['valor_verificado'], ['cumple']), postulacion_id: Number(id) })} />}
        {mayDecide && detail.data.estado !== 'GANADOR' && <>
          <button disabled={action.busy || !detail.data.cumple_checklist}
            onClick={() => send('/postulaciones/' + id + '/habilitar', 'PATCH', { estado: 'APROBADO' })}>Aprobar postulación</button>
          <Form key={id} fields={[{ name: 'observacion', label: 'Motivo del rechazo', example: 'No acredita la materia requerida' }]}
            busy={action.busy} submit="Rechazar postulación" onSubmit={data =>
              send('/postulaciones/' + id + '/habilitar', 'PATCH', { estado: 'RECHAZADO', ...fields(data) })} />
        </>}
        <h3>Méritos y examen</h3>
        <p>Méritos (40 %): {String(detail.data.puntaje_meritos)} · Examen (60 %): {String(detail.data.puntaje_examen)}</p>
        <Table rows={rubros.length ? rubros.map(([codigo, peso]) => {
          const latest = [...items(detail.data?.meritos)].reverse().find(row => row.criterio === codigo)
          return { criterio: meritLabels[codigo] ?? codigo, peso, puntaje: latest?.puntaje,
            aporte: latest ? (Number(latest.puntaje) * peso / 100).toFixed(2) : null }
        }) : items(detail.data.meritos)} columns={rubros.length ? { criterio: 'Mérito', peso: 'Peso (%)', puntaje: 'Nota', aporte: 'Aporte al mérito' } : { criterio: 'Mérito', puntaje: 'Nota' }} />
        <Table rows={items(detail.data.examenes)} columns={{ area: 'Área', puntaje: 'Nota' }} />
        {detail.data.estado === 'HABILITADO' && <>
          {can('MERITOS', 'MERITOS_Y_EXAMEN') && <Form fields={[{ name: 'criterio', label: 'Mérito',
            options: rubros.length ? rubros.map(([key]) => [key, meritLabels[key] ?? key]) : undefined }, { name: 'puntaje', label: 'Nota de mérito', type: 'number', min: 0, max: 100 }]}
            busy={action.busy} submit="Guardar mérito" onSubmit={data => send('/meritos', 'POST', { ...fields(data, ['puntaje']), postulacion_id: Number(id) })} />}
          {areaOptions.length > 0 && <Form fields={[{ name: 'area', label: 'Área de examen', options: areaOptions },
            { name: 'puntaje', label: 'Nota de examen', type: 'number', min: 0, max: 100 }]}
            busy={action.busy} submit="Guardar examen" onSubmit={data => send('/examenes', 'POST', { ...fields(data, ['puntaje']), postulacion_id: Number(id) })} />}
        </>}
      </>}
    </section>}</Result>}
  </>
}

export function Ranking() {
  const { menu } = useSession()
  const writable = menu.some(item => item.cod_menu === 'MENU_RANKING' && item.puede_escribir)
  const [code, setCode] = useState('')
  const catalogue = useData<unknown>('/convocatorias')
  const ranking = useData<unknown>(code ? '/ranking/' + encodeURIComponent(code) : '')
  const action = useAction()
  const send = (subpath: string, body: Row) => void action.run(async () => {
    try { await request('/ranking/' + subpath, 'POST', body) }
    finally { ranking.refresh() }
  })
  return <><h1>Ranking y plazas</h1><Feedback action={action} />
    <label>Convocatoria<select aria-label="Convocatoria" value={code} onChange={event => setCode(event.target.value)}><option value="">Ej.: Docencia de asignatura</option>
      {items(catalogue.data).map(row => <option key={String(row.cod_convocatoria)} value={String(row.cod_convocatoria)}>{String(row.titulo)}</option>)}</select></label>
    <Result query={ranking}>{items(ranking.data).map(offer => {
      const candidates = items(offer.candidatos)
      const capacity = Number(offer.plazas)
      const filled = Number(offer.plazas_adjudicadas)
      const tie = candidates.filter(row => Array.isArray(offer.empate_candidatos) && offer.empate_candidatos.includes(row.id))
      return <section className="card" key={String(offer.sigla_cargo)}><h2>{String(offer.sigla_cargo)}</h2>
        <p>Plazas: {capacity} · Adjudicadas: {filled} · {String(offer.empate_estado ?? 'Sin empate en el corte')}</p>
        <Table rows={candidates.map(row => ({
          ...row,
          postulante: row.id ? [row.nombres, row.apellidos].filter(Boolean).join(' ') || row.id : 'Identidad reservada',
        }))} columns={{ posicion: 'Posición', postulante: 'Postulante', puntaje_final: 'Puntaje final', puntaje_examen: 'Examen', nota_desempate: 'Nuevo examen', puntaje_meritos: 'Méritos', estado: 'Estado' }}
          actions={writable ? row => <button disabled={action.busy || (row.estado !== 'GANADOR' && row.id !== offer.siguiente_postulacion_id)}
            onClick={() => send('adjudicar', { postulacion_id: Number(row.postulacion_id ?? row.id), asignar: row.estado !== 'GANADOR' })}>
            {row.estado === 'GANADOR' ? 'Revocar plaza' : 'Adjudicar plaza'}</button> : undefined} />
        {writable && Boolean(offer.bloquea_adjudicacion) && tie.length > 1 && <Form
          fields={[...tie.map(row => ({ name: 'nota_' + row.id, label: 'Nuevo examen · Postulación ' + row.id,
            example: '85.50', type: 'number', min: 0, max: 100 })),
            { name: 'justificacion', label: 'Justificación', pattern: '.{10,500}' }]} busy={action.busy} submit="Registrar nuevo examen"
          onSubmit={data => {
            send('desempate', { cod_convocatoria: code, sigla_cargo: offer.sigla_cargo,
              postulaciones_ordenadas: tie.map(row => Number(row.id)), notas_examen: tie.map(row => Number(data.get('nota_' + row.id))),
              justificacion: data.get('justificacion') })
          }} />}
      </section>
    })}</Result>
  </>
}
