import { expect, test } from '@playwright/test'
import { api, base, login, pdf, send, token } from './fixtures'

test('POSTULANTE consulta normativa, postula con PDF y reanuda el mismo cobro', async ({ page, request }) => {
  test.setTimeout(120000)
  await login(page, 'postulante', 6)
  await page.getByRole('searchbox', { name: 'Búsqueda global' }).fill('INF513')
  await expect(page.getByRole('heading', { name: 'Cargos', exact: true })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Tecnología Web', exact: true })).toBeVisible()
  await page.getByRole('searchbox', { name: 'Búsqueda global' }).press('Escape')

  await page.goto(base + 'documentos')
  const downloads = page.getByRole('button', { name: 'Descargar PDF', exact: true })
  await expect(downloads).toHaveCount(3)
  for (let i = 0; i < 3; i++) {
    const downloaded = page.waitForEvent('download')
    await downloads.nth(i).click()
    expect((await downloaded).suggestedFilename()).toMatch(/\.pdf$/)
  }

  const auth = await token(request, 'postulante')
  const admin = await token(request, 'decano')
  const code = 'E2E-POST-' + Date.now()
  const year = new Date().getUTCFullYear()
  await send(request, admin, 'POST', '/convocatorias', {
    cod_convocatoria: code, titulo: 'Inscripción de prueba', tipo_auxiliatura: 'DOCENCIA_ASIGNATURA',
    estado: 'ABIERTA', fecha_inicio: (year - 1) + '-01-01', fecha_fin: (year + 1) + '-12-31',
    plazas_totales: 2, max_postulaciones: 2, costo_inscripcion: 50,
  })
  for (const sigla of ['INF513', 'INF312']) {
    await send(request, admin, 'POST', '/convocatorias/' + code + '/ofertas', { sigla_cargo: sigla, plazas: 1 })
  }
  const validMethod = await send(request, auth, 'POST', '/pagos/metodos', { tipo: 'TARJETA_STRIPE', marca: 'Visa', ultimos_digitos: '4242', predeterminado: true })
  const rejectedMethod = await send(request, auth, 'POST', '/pagos/metodos', { tipo: 'TARJETA_STRIPE', marca: 'Visa', ultimos_digitos: '0002' })

  async function apply(cargo: string) {
    await page.goto(base + 'postulaciones?convocatoria=' + code)
    await page.getByLabel('Oferta', { exact: true }).selectOption(cargo)
    await page.getByLabel('Modalidad').selectOption('PRESENCIAL')
    await page.getByLabel('Documento inicial', { exact: true }).selectOption('Carta de solicitud')
    await page.getByLabel('Archivo PDF', { exact: true }).setInputFiles(pdf)
    const saved = page.waitForResponse(response => response.url() === api + '/postulaciones' && response.request().method() === 'POST')
    await page.getByRole('button', { name: 'Enviar postulación' }).click()
    const response = await saved
    expect(response.status()).toBe(201)
    await expect(page.getByRole('heading', { name: 'Pago de inscripción' })).toBeVisible()
    return (await response.json()).data.postulacion.id as number
  }

  const id = await apply('INF513')
  const expediente = page.getByRole('region', { name: 'Documentos del expediente' })
  const carta = expediente.locator('section').filter({ has: page.getByRole('heading', { name: 'Carta de solicitud', exact: true }) })
  const historico = expediente.locator('section').filter({ has: page.getByRole('heading', { name: 'Histórico académico', exact: true }) })
  await expect(carta.getByText('Adjuntado', { exact: true })).toBeVisible()
  await expect(historico.getByText('Pendiente', { exact: true })).toBeVisible()
  await expect(expediente.getByRole('heading', { name: 'Currículum vitae con respaldos' })).toHaveCount(0)
  const privateDownload = page.waitForEvent('download')
  await carta.getByRole('button', { name: 'Descargar expediente', exact: true }).click()
  expect((await privateDownload).suggestedFilename()).toBe(pdf.name)

  await historico.getByLabel('PDF: Histórico académico').setInputFiles(pdf)
  await historico.getByRole('button', { name: 'Adjuntar PDF', exact: true }).click()
  await expect(historico.getByText('Adjuntado', { exact: true })).toBeVisible()

  const legacy = await request.post(api + '/postulaciones/' + id + '/expedientes', {
    headers: auth, multipart: { descripcion_expediente: 'Expediente combinado anterior', archivo: pdf },
  })
  expect(legacy.status()).toBe(201)
  await page.reload()
  await expect(expediente.getByText('Expediente combinado anterior', { exact: true })).toBeVisible()
  const detail = await send(request, auth, 'GET', '/postulaciones/' + id)
  const locked = await request.get(api + '/expedientes/' + detail.expedientes[0].id + '/descargar', { headers: { Accept: 'application/json' } })
  expect(locked.status()).toBe(401)

  await page.getByLabel('Plan de pago').selectOption('PLAN-CONTADO')
  await page.getByLabel('Método de pago').selectOption(String(rejectedMethod.id))
  const rejected = page.waitForResponse(res => res.url() === api + '/pagos/procesar' && res.request().method() === 'POST')
  await page.getByRole('button', { name: 'Confirmar pago' }).click()
  expect((await rejected).status()).toBe(402)
  await expect(page.getByText('Estado: PENDIENTE_PAGO', { exact: true })).toBeVisible()
  await page.getByLabel('Plan de pago').selectOption('PLAN-CONTADO')
  await page.getByLabel('Método de pago').selectOption(String(validMethod.id))

  let firstKey: string | undefined
  let firstBody: string | null = null
  await page.route('**/pagos/procesar', async route => {
    if (route.request().method() !== 'POST') return route.continue()
    firstKey = route.request().headers()['idempotency-key']
    firstBody = route.request().postData()
    const response = await route.fetch()
    expect(response.status()).toBe(200)
    await route.abort('failed')
  })
  await page.getByRole('button', { name: 'Confirmar pago' }).click()
  await expect(page.getByText('Pago pendiente de confirmación. Reanude el mismo intento.')).toBeVisible()
  await page.unroute('**/pagos/procesar')
  await page.reload()
  const resumed = page.waitForRequest(req => req.url() === api + '/pagos/procesar' && req.method() === 'POST')
  await page.getByRole('button', { name: 'Reanudar pago' }).click()
  const resumedRequest = await resumed
  expect(firstKey).toBeTruthy()
  expect(resumedRequest.headers()['idempotency-key']).toBe(firstKey)
  expect(resumedRequest.postData()).toBe(firstBody)
  await expect(page.getByText('Estado: REGISTRADA', { exact: true })).toBeVisible()
  const after = await send(request, auth, 'GET', '/pagos/transacciones') as { postulacion_id: number; estado: string }[]
  expect(after.filter(row => row.postulacion_id === id && row.estado === 'PAGADO')).toHaveLength(1)

  const installments = await apply('INF312')
  await page.getByLabel('Plan de pago').selectOption('PLAN-2-CUOTAS')
  await page.getByRole('button', { name: 'Confirmar pago' }).click()
  await expect(page.getByText('Estado: REGISTRADA', { exact: true })).toBeVisible()
  const rows = await send(request, auth, 'GET', '/pagos/transacciones') as { id: number; postulacion_id: number }[]
  const payment = rows.find(row => row.postulacion_id === installments)!
  await page.goto(base + 'pagos')
  const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name: String(payment.id), exact: true }) })
  await row.getByRole('button', { name: 'Ver cuotas' }).click()
  await page.getByRole('button', { name: 'Pagar cuota' }).click()
  await expect(page.getByRole('heading', { name: 'Cuota 2 · PAGADA' })).toBeVisible()
  await row.getByRole('button', { name: 'Ver comprobante' }).click()
  await expect(page.getByRole('dialog', { name: 'Comprobante de pago' })).toBeVisible()
  await expect(page.locator('footer')).toContainText('Visitas de esta página:')
})
