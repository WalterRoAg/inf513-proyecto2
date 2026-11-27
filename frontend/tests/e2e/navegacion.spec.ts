import { expect, test } from '@playwright/test'
import { api, base, login } from './fixtures'

test('guarda privada, preferencias persistentes y navegación móvil', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(base + 'auditoria')
  await expect(page.getByRole('heading', { name: 'Iniciar sesión' })).toBeVisible()
  await page.getByText('Apariencia', { exact: true }).click()
  await page.getByLabel('Tema', { exact: true }).selectOption('ninos')
  const night = page.getByRole('button', { name: 'Noche', exact: true })
  await night.click()
  await expect(night).toHaveAttribute('aria-pressed', 'true')
  await page.getByRole('button', { name: 'Aumentar texto' }).click()
  await page.getByRole('button', { name: 'Alto contraste' }).click()
  await page.reload()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'ninos')
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'noche')
  await expect(page.locator('html')).toHaveAttribute('data-contrast', 'alto')
  await expect(page.locator('html')).toHaveCSS('--accent', '#ff0')
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390)
  await expect(page.locator('footer')).toContainText('Total del sitio:')
  await page.screenshot({ path: test.info().outputPath('login-390.png') })
  await page.setViewportSize({ width: 1440, height: 900 })
  await login(page, 'postulante', 6)
  await page.goto(base + 'usuarios')
  await expect(page.getByRole('heading', { name: 'Acceso denegado' })).toBeVisible()
  await expect(page.getByRole('navigation', { name: 'Menú principal' }).getByRole('link')).toHaveCount(6)
  await expect(page.locator('footer')).toContainText('Total del sitio:')
  await page.screenshot({ path: test.info().outputPath('rbac-1440.png') })
})

test('modo automático en sus límites y visita registrada', async ({ page, request }) => {
  await page.clock.install({ time: new Date(2026, 10, 26, 5, 59, 30) })
  const count = async (route: string) => Number((await (await request.get(api + '/visitas?ruta=' + route)).json()).data.contador)
  const before = await count('/documentos')
  await page.goto(base + 'documentos')
  await expect.poll(() => count('/documentos')).toBe(before + 1)
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'noche')
  await page.clock.fastForward(30000)
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'dia')
  await page.clock.setSystemTime(new Date(2026, 10, 26, 17, 59, 59))
  await page.clock.runFor(1000)
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'noche')
})

test('menú vigente para las cinco cuentas y revocación de sesión', async ({ page, request }) => {
  test.setTimeout(120000)
  for (const [role, length] of [['admin', 9], ['decano', 9], ['vicedecano', 9], ['evaluador', 5], ['postulante', 6]] as const) {
    await login(page, role, length)
    await page.reload()
    await expect(page.getByRole('navigation', { name: 'Menú principal' }).getByRole('link')).toHaveCount(length)
    if (role === 'evaluador') {
      await page.getByRole('link', { name: 'Evaluación y Calificaciones' }).click()
      await expect(page.getByRole('heading', { name: 'Evaluación y calificaciones' })).toBeVisible()
    }
    await page.getByRole('button', { name: 'Cerrar sesión' }).click()
    await expect(page.getByRole('heading', { name: 'Iniciar sesión' })).toBeVisible()
  }
  await login(page, 'postulante', 6)
  const value = await page.evaluate(() => localStorage.getItem('auxiliares:sesion'))
  expect((await request.post(api + '/auth/logout', { headers: { Accept: 'application/json', Authorization: 'Bearer ' + value }, data: {} })).status()).toBe(200)
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Iniciar sesión' })).toBeVisible()
})

test('el contador recupera una respuesta perdida por lectura y no incrementa con query', async ({ page, request }) => {
  const count = async () => Number((await (await request.get(api + '/visitas?ruta=/documentos')).json()).data.contador)
  const before = await count()
  let posts = 0
  await page.route('**/visitas/registrar', async route => {
    if (route.request().method() !== 'POST') return route.continue()
    posts++
    expect((await route.fetch()).ok()).toBeTruthy()
    await route.abort('failed')
  })
  await page.goto(base + 'documentos')
  await expect(page.locator('footer')).toContainText('Visitas de esta página: ' + (before + 1))
  await page.evaluate(() => {
    history.pushState(history.state, '', '?seleccion=demo')
    dispatchEvent(new PopStateEvent('popstate', { state: history.state }))
  })
  await expect(page).toHaveURL(/\?seleccion=demo$/)
  expect(await count()).toBe(before + 1)
  expect(posts).toBe(1)
  const unknown = await request.get(api + '/ruta-de-prueba-inexistente', { headers: { Accept: 'application/json' } })
  expect(unknown.status()).toBe(404)
  expect(unknown.headers()['content-type']).toContain('application/json')
})

test('búsqueda descarta el término anterior y permite abrir un resultado con teclado', async ({ page }) => {
  await login(page, 'postulante', 6)
  const search = page.getByRole('searchbox', { name: 'Búsqueda global' })
  const first = page.waitForRequest(req => req.url().includes('/busqueda?q=INF513'))
  await search.fill('INF513')
  await first
  await search.fill('INF312')
  await expect(page.getByRole('link', { name: 'Bases de Datos I', exact: true })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Tecnología Web', exact: true })).toHaveCount(0)
  const result = page.getByRole('link', { name: 'Bases de Datos I', exact: true })
  await result.focus()
  await result.press('Enter')
  await expect(page).toHaveURL(/convocatorias\?cargo=INF312$/)
  await expect(page.getByText('Resultado seleccionado: Bases de Datos I')).toBeVisible()
})
