import { useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { download, request } from './api'
import { useSession } from './session'
import { fields, Form, Feedback, items, options, queryPath, Result, Table, useAction, useData, validatePdf, type Field, type Row } from './ui'

const choices = (values: string[]): [string, string][] => values.map(value => [value, value])
const text = (name: string, label: string, optional = false): Field => ({ name, label, optional })
const select = (name: string, label: string, values: string[]): Field => ({ name, label, options: choices(values) })
const number = (name: string, label: string, min = 0): Field => ({ name, label, type: 'number', min })

export const states = ['BORRADOR', 'ABIERTA', 'CERRADA', 'CANCELADA', 'FINALIZADA']
const types = ['DOCENCIA_ASIGNATURA', 'DOCENCIA_SALA_COMPUTO', 'LABORATORIO_SERVICIO']
export const meritLabels: Record<string, string> = { PPA: 'Promedio académico', MATERIA: 'Rendimiento en la materia', ANTECEDENTES: 'Antecedentes de auxiliatura', FORMACION: 'Formación acreditada' }
export function readMeritScale(value: unknown): Record<string, number> {
  return typeof value === 'string' ? JSON.parse(value) as Record<string, number> : {}
}
const convocatoria: Field[] = [text('cod_convocatoria', 'Código'), text('titulo', 'Título'), text('gestion', 'Gestión', true),
  select('tipo_auxiliatura', 'Tipo de auxiliatura', types), select('estado', 'Estado', states),
  { name: 'fecha_inicio', label: 'Fecha inicial', type: 'date' }, { name: 'fecha_fin', label: 'Fecha final', type: 'date' },
  { name: 'hora_cierre', label: 'Hora de cierre (Bolivia)', type: 'time', defaultValue: '23:59' },
  { ...number('ppa_minimo', 'PPA mínimo'), max: 100, optional: true, example: '60.00' },
  { ...number('semestre_minimo', 'Semestre mínimo', 1), max: 100, optional: true, example: '3' },
  number('plazas_totales', 'Plazas totales'), { ...number('max_postulaciones', 'Máximo de postulaciones por estudiante', 1), max: 4 },
  number('costo_inscripcion', 'Costo de inscripción (BOB)')]
const cargo: Field[] = [text('sigla', 'Sigla'), text('nombre', 'Nombre del cargo'), text('carrera_area', 'Carrera o área'),
  select('tipo_cargo', 'Tipo de cargo', ['ASIGNATURA', 'SALA_COMPUTO', 'LABORATORIO'])]

function populate(schema: Field[], row?: Row) {
  return row ? schema.slice(1).map(field => ({ ...field, defaultValue: field.type === 'time' ? String(row[field.name] ?? '').slice(0, 5) : String(row[field.name] ?? '') })) : schema
}

export function Convocatorias() {
  const { menu, perfil } = useSession()
  const permission = menu.find(item => item.cod_menu === 'MENU_CONVOCATORIAS')
  const canPostulate = !perfil || (perfil.cod_rol === 'POSTULANTE' && menu.some(item =>
    item.cod_menu === 'MENU_POSTULACIONES' && item.puede_escribir))
  const [params, setParams] = useSearchParams()
  const [filter, setFilter] = useState<Row>({})
  const [edit, setEdit] = useState<Row>()
  const [editCargo, setEditCargo] = useState<Row>()
  const convocatoriaEditor = useRef<HTMLDialogElement>(null)
  const cargoEditor = useRef<HTMLDialogElement>(null)
  const code = params.get('seleccion')
  const cargoCode = params.get('cargo')
  const list = useData<unknown>(queryPath('/convocatorias', filter))
  const detail = useData<Row>(code ? '/convocatorias/' + encodeURIComponent(code) : '')
  const cargos = useData<unknown>(permission ? '/cargos' : '')
  const action = useAction()
  const editorAction = useAction()
  const activeCargo = items(cargos.data).find(row => row.sigla === cargoCode)
  const refresh = () => { list.refresh(); detail.refresh(); cargos.refresh() }
  const send = (path: string, method: string, body?: unknown) => void action.run(async () => {
    await request(path, method, body)
    refresh()
  })
  const saveEditor = (path: string, body: Row, dialog: HTMLDialogElement | null) => {
    if (!dialog) return send(path, 'POST', body)
    void editorAction.run(async () => {
      await request(path, 'PUT', body)
      refresh()
    })
  }
  const convocatoriaForm = (row?: Row) => <Form key={String(row?.cod_convocatoria ?? 'nueva')} fields={[...populate(convocatoria, row),
    ...Object.entries(meritLabels).map(([key, label]) => ({
      ...number('baremo_' + key, 'Peso de ' + label + ' (%)', 0.01), optional: true, max: 100,
      example: '25.00', defaultValue: String(readMeritScale(row?.baremo_meritos)[key] ?? ''),
    }))]} busy={row ? editorAction.busy : action.busy} submit="Guardar convocatoria"
    onSubmit={data => {
      const baremo = Object.fromEntries(Object.keys(meritLabels).filter(key => data.get('baremo_' + key))
        .map(key => [key, Number(data.get('baremo_' + key))]))
      for (const key of Object.keys(meritLabels)) data.delete('baremo_' + key)
      saveEditor(row ? '/convocatorias/' + encodeURIComponent(String(row.cod_convocatoria)) : '/convocatorias', {
        ...fields(data, ['plazas_totales', 'max_postulaciones', 'costo_inscripcion', 'ppa_minimo', 'semestre_minimo']),
        ...(Object.keys(baremo).length ? { baremo_meritos: baremo } : {}),
      }, row ? convocatoriaEditor.current : null)
    }} />
  const cargoForm = (row?: Row) => <Form key={String(row?.sigla ?? 'nuevo')} fields={populate(cargo, row)}
    busy={row ? editorAction.busy : action.busy} submit="Guardar cargo"
    onSubmit={data => saveEditor(row ? '/cargos/' + encodeURIComponent(String(row.sigla)) : '/cargos',
      fields(data), row ? cargoEditor.current : null)} />
  return <>
    <h1>Convocatorias</h1>
    <Feedback action={action} />
    <Form fields={[text('gestion', 'Gestión', true), { ...select('estado', 'Estado', states), optional: true },
      { ...select('tipo_auxiliatura', 'Tipo', types), optional: true }]} submit="Filtrar convocatorias" busy={false} onSubmit={data => setFilter(fields(data))} />
    <Result query={list}><Table rows={items(list.data)} columns={{ titulo: 'Convocatoria', gestion: 'Gestión', estado: 'Estado', fecha_fin: 'Cierre' }}
      actions={row => <button onClick={() => setParams({ seleccion: String(row.cod_convocatoria) })}>Ver ofertas</button>} /></Result>
    {code && <Result query={detail}>{detail.data && <section className="card">
      <h2>{String(detail.data.titulo)}</h2>
      <p>Inscripción: {String(detail.data.costo_inscripcion)} BOB</p>
      <p>Cierre: {String(detail.data.fecha_fin)} a las {String(detail.data.hora_cierre).slice(0, 5)} (hora de Bolivia)</p>
      {Boolean(detail.data.inscripcion_abierta) && canPostulate && <Link to={'/postulaciones?convocatoria=' + encodeURIComponent(code)}>Postular</Link>}
      {!detail.data.inscripcion_abierta && <p>Inscripciones cerradas o aún no iniciadas.</p>}
      {permission?.puede_escribir && <button aria-haspopup="dialog" onClick={() => {
        setEdit(detail.data)
        convocatoriaEditor.current?.showModal()
      }}>Editar convocatoria</button>}
      {items(detail.data.ofertas).map(offer => {
        const path = '/convocatorias/' + encodeURIComponent(code) + '/ofertas/' + encodeURIComponent(String(offer.sigla_cargo))
        return <section key={String(offer.sigla_cargo)} className="offer">
          <h3>{String(offer.sigla_cargo)} · {String((offer.cargo as Row | undefined)?.nombre ?? '')}</h3>
          <p>Plazas: {String(offer.plazas)}</p>
          <Table rows={items(offer.areas_examen)} columns={{ area: 'Área de examen', peso: 'Peso (%)' }}
            actions={permission?.puede_escribir ? area => <button onClick={() => send(path + '/areas/' + encodeURIComponent(String(area.area)), 'DELETE')}>Retirar área</button> : undefined} />
          {permission?.puede_escribir && <details><summary>Configurar oferta</summary>
            <Form fields={[text('area', 'Área de examen'), { ...number('peso', 'Peso (%)', 0.01), max: 100 }]}
              busy={action.busy} submit="Guardar área" onSubmit={data => send(path + '/areas', 'POST', fields(data, ['peso']))} />
            <button onClick={() => send(path, 'DELETE')}>Retirar oferta</button>
          </details>}
        </section>
      })}
      {permission?.puede_escribir && <Form fields={[{ name: 'sigla_cargo', label: 'Cargo de la oferta',
        options: options(items(cargos.data).filter(row => row.tipo_cargo === detail.data?.tipo_cargo_esperado), 'sigla', 'nombre') },
        number('plazas', 'Plazas de la oferta')]} busy={action.busy} submit="Guardar oferta"
        onSubmit={data => send('/convocatorias/' + encodeURIComponent(code) + '/ofertas', 'POST', fields(data, ['plazas']))} />}
    </section>}</Result>}
    {permission && <section className="card"><h2>Cargos</h2><Result query={cargos}>
      <Table rows={items(cargos.data)} columns={{ sigla: 'Sigla', nombre: 'Cargo', carrera_area: 'Área' }}
        actions={permission.puede_escribir ? row => <button aria-haspopup="dialog" onClick={() => {
          setEditCargo(row)
          cargoEditor.current?.showModal()
        }}>Editar cargo</button> : undefined} />
      {activeCargo && <p>Resultado seleccionado: {String(activeCargo.nombre)}</p>}
    </Result></section>}
    {permission?.puede_escribir && <>
      <details className="card"><summary>Nueva convocatoria</summary>{convocatoriaForm()}</details>
      <details className="card"><summary>Nuevo cargo</summary>{cargoForm()}</details>
      <dialog ref={convocatoriaEditor} className="user-editor" aria-labelledby="convocatoria-editor-title" onClose={() => { editorAction.reset(); setEdit(undefined) }}>
        <h2 id="convocatoria-editor-title">Editar convocatoria</h2><Feedback action={editorAction} />
        {edit && convocatoriaForm(edit)}
        <form method="dialog"><button>Cerrar</button></form>
      </dialog>
      <dialog ref={cargoEditor} className="user-editor" aria-labelledby="cargo-editor-title" onClose={() => { editorAction.reset(); setEditCargo(undefined) }}>
        <h2 id="cargo-editor-title">Editar cargo</h2><Feedback action={editorAction} />
        {editCargo && cargoForm(editCargo)}
        <form method="dialog"><button>Cerrar</button></form>
      </dialog>
    </>}
  </>
}

export function Documentos() {
  const { menu } = useSession()
  const writable = menu.some(item => item.cod_menu === 'MENU_DOCUMENTOS' && item.puede_escribir)
  const [params] = useSearchParams()
  const [edit, setEdit] = useState<Row>()
  const editorHeading = useRef<HTMLHeadingElement>(null)
  useEffect(() => {
    if (edit) editorHeading.current?.focus()
  }, [edit])
  const list = useData<unknown>('/documentos')
  const action = useAction()
  const descarga = useAction()
  return <><h1>Documentos normativos</h1><Feedback action={descarga} />
    <Result query={list}><div className="cards">{items(list.data).map(row => {
      const code = String(row.cod_documento)
      return <article className="card" key={code} data-selected={params.get('seleccion') === code}>
        <p className="eyebrow">{code} · Versión {String(row.version)}</p>
        <h2>{String(row.titulo)}</h2><p>{String(row.descripcion ?? '')}</p>
        <p>{String(row.actualizado_en ?? '')} · {String(row.actualizado_por ?? '')}</p>
        <button disabled={descarga.busy} onClick={() => void descarga.run(() => download('/documentos/' + encodeURIComponent(code) + '/descargar', code), 'Descarga solicitada.')}>Descargar PDF</button>
        {writable && <button onClick={() => setEdit(row)}>Actualizar versión</button>}
      </article>
    })}</div></Result>
    {writable && <section className="card"><h2 ref={editorHeading} tabIndex={-1}>{edit ? 'Actualizar ' + edit.cod_documento : 'Publicar normativa'}</h2>
      <Feedback action={action} />
      {edit && <button onClick={() => setEdit(undefined)}>Nuevo documento</button>}
      <Form key={String(edit?.cod_documento ?? 'nuevo')} fields={[
        ...(edit ? [] : [text('cod_documento', 'Código del documento')]),
        { ...text('titulo', 'Título'), example: 'Reglamento de Auxiliaturas FICCT', defaultValue: String(edit?.titulo ?? '') },
        { ...text('descripcion', 'Descripción', true), example: 'Requisitos para auxiliares de docencia', defaultValue: String(edit?.descripcion ?? '') },
        { name: 'archivo', label: 'Documento PDF', type: 'file', optional: Boolean(edit), example: 'RES-021-2023.pdf' },
      ]} busy={action.busy} submit="Publicar PDF" onSubmit={data => void action.run(async () => {
        const archivo = data.get('archivo')
        if (!edit || (archivo instanceof File && archivo.name !== '')) validatePdf(data, 30)
        else data.delete('archivo')
        await request(edit ? '/documentos/' + encodeURIComponent(String(edit.cod_documento)) + '/actualizar' : '/documentos', 'POST', data)
        list.refresh()
      })} />
    </section>}
  </>
}

export function Usuarios() {
  const { menu, perfil } = useSession()
  const writable = menu.some(item => item.cod_menu === 'MENU_USUARIOS' && item.puede_escribir)
  const [filters, setFilters] = useState<Row>({})
  const [edit, setEdit] = useState<Row>()
  const list = useData<unknown>(queryPath('/usuarios', filters))
  const roles = useData<unknown>('/roles')
  const action = useAction()
  const editor = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    if (edit && editor.current && !editor.current.open) editor.current.showModal()
  }, [edit])
  return <><h1>Usuarios</h1><Feedback action={action} />
    <Form fields={[{ ...text('q', 'CI, registro, nombre o correo', true), example: 'Mamani Quispe' },
      { name: 'rol', label: 'Filtrar por rol', options: options(items(roles.data), 'cod_rol', 'nombre'), optional: true },
      { name: 'activo', label: 'Estado', options: [['true', 'Activo'], ['false', 'Inactivo']], optional: true }]}
      submit="Buscar usuarios" busy={false} onSubmit={data => setFilters(fields(data))} />
    <Result query={list}><Table rows={items(list.data)} columns={{ ci: 'CI', nombres: 'Nombres', apellidos: 'Apellidos', correo: 'Correo', cod_rol: 'Rol', activo: 'Activo' }}
      actions={writable ? row => <><button onClick={() => setEdit(row)}>Editar usuario</button>
        {row.ci !== perfil?.ci && <button disabled={action.busy} onClick={() => void action.run(async () => {
          await request('/usuarios/' + encodeURIComponent(String(row.ci)) + '/estado', 'PATCH', { activo: !row.activo })
          list.refresh()
        }, row.activo ? 'Usuario desactivado.' : 'Usuario activado.')}>{row.activo ? 'Desactivar' : 'Activar'}</button>}</> : undefined} /></Result>
    {writable && <>
      <section className="card"><h2>Nuevo usuario</h2>
        <Result query={roles}>{roles.data !== undefined && <UserForm roles={items(roles.data)} onSaved={list.refresh} />}</Result>
      </section>
      <dialog ref={editor} className="user-editor" aria-labelledby="user-editor-title" onClose={() => setEdit(undefined)}>
        {edit && <>
          <h2 id="user-editor-title">Editar usuario · CI {String(edit.ci)}</h2>
          <Result query={roles}>{roles.data !== undefined && <UserForm key={String(edit.ci)} edit={edit} roles={items(roles.data)} onSaved={list.refresh} />}</Result>
          <form method="dialog"><button>Cerrar</button></form>
        </>}
      </dialog>
    </>}
  </>
}

function UserForm({ edit, roles, onSaved }: { edit?: Row; roles: Row[]; onSaved: () => void }) {
  const action = useAction()
  const form: Field[] = [
    ...(edit ? [] : [{ ...text('ci', 'Cédula de identidad'), pattern: '[0-9]+' }]),
    ...[['registro', 'Registro'], ['nombres', 'Nombres'], ['apellidos', 'Apellidos'], ['correo', 'Correo'], ['telefono', 'Teléfono']]
      .map(([name, label]) => ({ ...text(name, label, ['registro', 'telefono'].includes(name)), type: name === 'correo' ? 'email' : 'text', defaultValue: String(edit?.[name] ?? '') })),
    { name: 'cod_rol', label: 'Rol', options: options(roles, 'cod_rol', 'nombre'), defaultValue: String(edit?.cod_rol ?? '') },
    { name: 'password', label: 'Contraseña', type: 'password', optional: Boolean(edit), autoComplete: 'new-password' },
  ]
  return <>
    {edit && <p className="field-example">Deja la contraseña vacía para conservar la actual.</p>}
    <Form fields={form} submit="Guardar usuario" busy={action.busy} busyLabel="Guardando…" errors={action.errors} inlineErrors
      onSubmit={data => void action.run(async () => {
        const body = fields(data)
        if (edit) {
          body.registro = String(data.get('registro') ?? '').trim() || null
          body.telefono = String(data.get('telefono') ?? '').trim() || null
        }
        await request(edit ? '/usuarios/' + encodeURIComponent(String(edit.ci)) : '/usuarios', edit ? 'PUT' : 'POST', body)
        onSaved()
      }, edit ? 'Cambios del usuario guardados.' : 'Usuario creado.')} />
    <p role="status">{action.message}</p>
  </>
}
