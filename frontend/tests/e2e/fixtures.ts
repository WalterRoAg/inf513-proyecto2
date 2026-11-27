import { expect, type APIRequestContext, type Page } from '@playwright/test'

export const base = process.env.E2E_BASE_PATH || '/'
export const api = process.env.E2E_API || 'http://127.0.0.1:8000/api'
const password = 'Password123!'
export const demo = (role: string) => role + '@ficct.uagrm.edu.bo'
export async function login(page: Page, role: string, links: number) {
  await page.goto(base + 'login')
  await page.getByLabel('Correo electrónico').fill(demo(role))
  await page.getByLabel('Contraseña', { exact: true }).fill(password)
  await page.getByRole('button', { name: 'Ingresar', exact: true }).click()
  await expect(page.getByRole('navigation', { name: 'Menú principal' }).getByRole('link')).toHaveCount(links)
  await expect(page.getByRole('heading', { name: 'Dashboard y estadísticas' })).toBeVisible()
}

export async function token(request: APIRequestContext, role: string) {
  const response = await request.post(api + '/auth/login', { data: { correo: demo(role), password } })
  expect(response.status()).toBe(200)
  const data = await response.json()
  return { Authorization: 'Bearer ' + data.data.token, Accept: 'application/json' }
}

export async function send(request: APIRequestContext, headers: Record<string, string>, method: string, path: string, data?: unknown) {
  const response = await request.fetch(api + path, { method, headers: { Accept: 'application/json', ...headers }, data })
  expect(response.ok(), path + ' ' + await response.text()).toBeTruthy()
  return (await response.json()).data
}

export const pdf = {
  name: 'expediente-demo.pdf',
  mimeType: 'application/pdf',
  buffer: Buffer.from('%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n'),
}
