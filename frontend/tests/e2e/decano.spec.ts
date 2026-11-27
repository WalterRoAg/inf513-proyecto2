import { expect, test } from '@playwright/test'
import { api, base, login, pdf, send, token } from './fixtures'

test('DECANO versiona normativa y verifica auditoría, catálogo y estadísticas', async ({ page, request }) => {
  await page.goto(base + 'login')
  await page.getByLabel('Correo electrónico').fill('acceso-e2e@example.org')
  await page.getByLabel('Contraseña', { exact: true }).fill('incorrecta')
  await page.getByRole('button', { name: 'Ingresar', exact: true }).click()
  await expect(page.getByRole('status')).not.toBeEmpty()
  await login(page, 'decano', 9)
  await expect(page.getByText('Convocatorias abiertas', { exact: true })).toBeVisible()
  await expect(page.getByText('Postulaciones por estado', { exact: true })).toBeVisible()
  await page.goto(base + 'documentos')
  const docs = await send(request, {}, 'GET', '/documentos') as { cod_documento: string; version: number }[]
  const first = docs[0]
  await page.locator('article').filter({ hasText: first.cod_documento }).getByRole('button', { name: 'Actualizar versión' }).click()
  await page.getByLabel('Documento PDF').setInputFiles(pdf)
  const updated = page.waitForResponse(response => response.url() === api + '/documentos/' + first.cod_documento + '/actualizar')
  await page.getByRole('button', { name: 'Publicar PDF' }).click()
  expect((await updated).ok()).toBeTruthy()
  await expect(page.locator('article').filter({ hasText: first.cod_documento })).toContainText('Versión ' + (Number(first.version) + 1))

  await page.goto(base + 'convocatorias')
  await expect(page.getByRole('heading', { name: 'Cargos', exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Ver ofertas' }).first().click()
  await expect(page.getByText('Inscripción:', { exact: false })).toBeVisible()
  await page.goto(base + 'auditoria')
  await page.getByLabel('Acción', { exact: true }).fill('LOGIN_FAIL')
  await page.getByRole('button', { name: 'Filtrar auditoría' }).click()
  await expect(page.getByRole('cell', { name: 'acceso-e2e@example.org' }).first()).toBeVisible()
  await page.getByRole('button', { name: 'Ver detalle' }).first().click()
  await expect(page.getByRole('dialog', { name: 'Detalle de auditoría' })).toBeVisible()

  const auth = await token(request, 'decano')
  const dashboard = await send(request, auth, 'GET', '/dashboard/estadisticas')
  expect(dashboard.kpis).toHaveProperty('plazas_asignadas')
})

test('DECANO evalúa, resuelve el empate en el corte y revoca la plaza', async ({ browser, page, request }) => {
  test.setTimeout(120000)
  const dean = await token(request, 'decano')
  const first = await token(request, 'postulante')
  const ci = String(Date.now())
  const created = await send(request, {}, 'POST', '/auth/register', {
    ci, correo: 'empate-' + ci + '@example.org', nombres: 'Prueba', apellidos: 'Empate', password: 'ClaveDemo123!',
  })
  const second = { Authorization: 'Bearer ' + created.token }
  const code = 'E2E-RANK-' + ci
  const year = new Date().getUTCFullYear()
  await send(request, dean, 'POST', '/convocatorias', {
    cod_convocatoria: code, titulo: code, tipo_auxiliatura: 'DOCENCIA_ASIGNATURA',
    estado: 'ABIERTA', fecha_inicio: (year - 1) + '-01-01', fecha_fin: (year + 1) + '-12-31',
    plazas_totales: 1, costo_inscripcion: 0, ppa_minimo: 60, semestre_minimo: 3, baremo_meritos: { PPA: 100 },
  })
  await send(request, dean, 'POST', '/convocatorias/' + code + '/ofertas', { sigla_cargo: 'INF513', plazas: 1 })
  const ids: number[] = []
  for (const headers of [first, second]) {
    const response = await request.post(api + '/postulaciones', { headers, multipart: {
      cod_convocatoria: code, sigla_cargo: 'INF513', modalidad: 'PRESENCIAL',
      descripcion_expediente: 'Requisitos de prueba', archivo: pdf,
    } })
    expect(response.status()).toBe(201)
    ids.push((await response.json()).data.postulacion.id)
  }
  await login(page, 'decano', 9)
  await page.goto(base + 'evaluacion?seleccion=' + ids[0])
  await page.getByLabel('Evaluador activo').selectOption('3000001')
  await page.getByLabel('Tipo de asignación').selectOption('REQUISITOS')
  await page.getByRole('button', { name: 'Asignar evaluador' }).click()
  await expect(page.getByRole('cell', { name: '3000001' })).toBeVisible()
  const evaluator = await browser.newContext({ baseURL: test.info().project.use.baseURL })
  try {
    const review = await evaluator.newPage()
    await login(review, 'evaluador', 5)
    await review.goto(base + 'evaluacion?seleccion=' + ids[0])
    await expect(review.getByRole('button', { name: 'Descargar expediente' })).toBeVisible()
    await review.goto(base + 'evaluacion?seleccion=' + ids[1])
    await expect(review.getByRole('alert')).toBeVisible()
    await expect(review.getByRole('button', { name: 'Descargar expediente' })).toHaveCount(0)
    const evaluatorToken = await token(request, 'evaluador')
    await send(request, dean, 'POST', '/evaluacion/asignar', { postulacion_id: ids[1], evaluador_ci: '3000001', tipo: 'REQUISITOS' })
    for (const id of ids) {
      for (const requisito of ['PPA', 'ANTIGUEDAD', 'MATERIAS', 'ANTECEDENTES', 'DOCUMENTACION']) {
        await send(request, evaluatorToken, 'POST', '/evaluacion/requisitos', {
          postulacion_id: id, requisito, cumple: true, observacion: 'Evidencia verificada para la prueba',
          valor_verificado: requisito === 'PPA' ? 75.5 : requisito === 'ANTIGUEDAD' ? 4 : null,
        })
      }
      await review.goto(base + 'evaluacion?seleccion=' + id)
      await review.getByRole('button', { name: 'Aprobar postulación' }).click()
      await expect(review.getByText(/Decisión: APROBADO/)).toBeVisible()
    }
  } finally { await evaluator.close() }
  for (const id of ids) {
    await page.goto(base + 'evaluacion?seleccion=' + id)
    await expect(page.getByRole('cell', { name: 'Documentación completa' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Aprobar postulación' })).toHaveCount(0)
    await page.getByLabel('Mérito', { exact: true }).selectOption('PPA')
    await page.getByLabel('Nota de mérito').fill('80')
    const merit = page.waitForResponse(res => res.url() === api + '/evaluacion/meritos' && res.request().method() === 'POST')
    await page.getByRole('button', { name: 'Guardar mérito' }).click()
    expect((await merit).status()).toBe(201)
    await expect(page.getByRole('cell', { name: 'Promedio académico', exact: true })).toBeVisible()
    await page.getByLabel('Área de examen').selectOption('general')
    await page.getByLabel('Nota de examen').fill('90')
    await page.getByRole('button', { name: 'Guardar examen' }).click()
    await expect(page.getByText(/Puntaje final: 86(?:\.00)?$/)).toBeVisible()
  }
  await page.goto(base + 'ranking')
  await page.getByLabel('Convocatoria', { exact: true }).selectOption(code)
  await expect(page.getByText(/Empate pendiente/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'Adjudicar plaza' }).first()).toBeDisabled()
  await page.getByLabel('Nuevo examen · Postulación ' + ids[0]).fill('90')
  await page.getByLabel('Nuevo examen · Postulación ' + ids[1]).fill('80')
  await page.getByLabel('Justificación').fill('Criterio documentado de desempate')
  await page.getByRole('button', { name: 'Registrar nuevo examen' }).click()
  await expect(page.getByText(/Empate resuelto/)).toBeVisible()
  await page.getByRole('button', { name: 'Adjudicar plaza' }).first().click()
  await expect(page.getByRole('cell', { name: 'GANADOR', exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Revocar plaza' }).click()
  await expect(page.getByRole('cell', { name: 'GANADOR', exact: true })).toHaveCount(0)
  await expect(page.getByRole('cell', { name: 'HABILITADO', exact: true })).toHaveCount(2)
})

test('DECANO registra y filtra un usuario con CI textual', async ({ page }) => {
  await login(page, 'decano', 9)
  await page.goto(base + 'usuarios')
  const ci = '00' + Date.now()
  await page.getByLabel('Cédula de identidad').fill(ci)
  await page.getByLabel('Nombres', { exact: true }).fill('Cuenta')
  await page.getByLabel('Apellidos', { exact: true }).fill('Demostración')
  await page.getByLabel('Correo', { exact: true }).fill('ui-' + ci + '@example.org')
  await page.getByLabel('Rol', { exact: true }).selectOption('POSTULANTE')
  await page.getByLabel('Contraseña', { exact: true }).fill('ClaveDemo123!')
  await page.getByRole('button', { name: 'Guardar usuario' }).click()
  await page.getByLabel('CI, registro, nombre o correo').fill(ci)
  await page.getByRole('button', { name: 'Buscar usuarios' }).click()
  const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name: ci, exact: true }) })
  await expect(row).toBeVisible()
  await row.getByRole('button', { name: 'Desactivar', exact: true }).click()
  await expect(row.getByRole('button', { name: 'Activar', exact: true })).toBeVisible()
})
