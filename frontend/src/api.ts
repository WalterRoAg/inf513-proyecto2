import axios from 'axios'

export const apiUrl = (import.meta.env.VITE_API_URL || 'http://localhost:8000/api').replace(/\/$/, '')
export const api = axios.create({
    baseURL: apiUrl,
    timeout: 60000,
    headers: {
        Accept: 'application/json'
    }
})
export const tokenKey = 'auxiliares:sesion'
export type Envelope<T> = { ok: true; mensaje: string; data: T }
  | { ok: false; mensaje: string; errors?: Record<string, string[]> }

api.interceptors.request.use(config => {
  if (!config.url?.startsWith('/') || config.url.startsWith('//')) throw new Error('Ruta de API inválida.')
  const token = localStorage.getItem(tokenKey)
  if (token) config.headers.set('Authorization', 'Bearer ' + token)
  return config
})

api.interceptors.response.use(undefined, (error: unknown) => {
  if (axios.isAxiosError(error) && error.response?.status === 401 && error.config?.url !== '/auth/login') {
    const token = localStorage.getItem(tokenKey)
    if (token && error.config?.headers.get('Authorization') === 'Bearer ' + token) {
      localStorage.removeItem(tokenKey)
      window.dispatchEvent(new Event('sesion-expirada'))
    }
  }
  return Promise.reject(error)
})

export async function request<T>(url: string, method = 'GET', data?: unknown, signal?: AbortSignal): Promise<T> {
  const result = await api.request<Envelope<T>>({ url, method, data, signal })
  if (!result.data.ok) throw new Error(result.data.mensaje)
  return result.data.data
}

export function failure(error: unknown): { mensaje: string; errors?: Record<string, string[]> } {
  if (axios.isAxiosError(error)) return error.response?.data?.mensaje
    ? error.response.data
    : { mensaje: 'No se pudo comunicar con el servidor. Intente nuevamente.' }
  return { mensaje: error instanceof Error ? error.message : 'No se pudo completar la operación.' }
}

export async function download(path: string, name: string) {
  let blob: Blob
  try {
    blob = (await api.get<Blob>(path, { responseType: 'blob' })).data
  } catch (error) {
    const body = axios.isAxiosError(error) ? error.response?.data : undefined
    if (body instanceof Blob && body.type.includes('json')) {
      const data = JSON.parse(await body.text()) as { mensaje?: string }
      throw new Error(data.mensaje || 'La descarga fue rechazada.')
    }
    throw error
  }
  if (blob.type !== 'application/pdf') throw new Error('El servidor no devolvió un PDF.')
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = name.replace(/[^\w.-]/g, '_') + '.pdf'
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
