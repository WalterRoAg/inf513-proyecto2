import { Link, Navigate, useLocation } from 'react-router-dom'
import { request } from './api'
import { useSession } from './session'
import { Feedback, Form, fields, useAction, type Field } from './ui'

const personal: Field[] = [
  { name: 'ci', label: 'Cédula de identidad', pattern: '[0-9]+' },
  { name: 'registro', label: 'Registro universitario' },
  { name: 'nombres', label: 'Nombres' },
  { name: 'apellidos', label: 'Apellidos' },
  { name: 'correo', label: 'Correo electrónico', type: 'email' },
  { name: 'telefono', label: 'Teléfono', type: 'tel' },
]
const password: Field = { name: 'password', label: 'Contraseña', type: 'password' }

export function Access({ register = false }: { register?: boolean }) {
  const { signIn, perfil, menu } = useSession()
  const location = useLocation()
  const action = useAction()
  if (perfil) {
    const returnTo = (location.state as { from?: string } | null)?.from
    const path = typeof returnTo === 'string' ? returnTo.split('?')[0] : null
    const authorized = menu.some(item => item.ruta_frontend === path)
    return <Navigate to={authorized ? returnTo! : menu[0]?.ruta_frontend || '/convocatorias'} replace />
  }
  return <section className="access card">
    <p className="eyebrow">FICCT · Universidad Autónoma Gabriel René Moreno</p>
    <h1>{register ? 'Crear cuenta' : 'Iniciar sesión'}</h1>
    <Form fields={register ? [...personal, password, { ...password, name: 'password_confirmation', label: 'Confirmar contraseña' }] : [personal[4], password]}
      submit={register ? 'Registrarme' : 'Ingresar'} busy={action.busy} errors={action.errors} onSubmit={data => {
        void action.run(async () => {
          if (register && (data.get('password') !== data.get('password_confirmation') || String(data.get('password')).length < 8)) {
            throw new Error('Use al menos ocho caracteres y confirme la misma contraseña.')
          }
          const result = await request<Parameters<typeof signIn>[0]>(register ? '/auth/register' : '/auth/login', 'POST', fields(data))
          signIn(result)
        })
      }} />
    <Feedback action={action} />
    <Link to={register ? '/login' : '/register'}>{register ? 'Volver a iniciar sesión' : 'Crear cuenta de postulante'}</Link>
    {!register && import.meta.env.VITE_DEMO_ACCOUNTS === 'true' && <details><summary>Cuentas demo</summary><ul>
      {['admin', 'decano', 'vicedecano', 'evaluador', 'postulante'].map(role => <li key={role}>{role}@ficct.uagrm.edu.bo</li>)}
    </ul></details>}
  </section>
}
