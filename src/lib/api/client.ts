import { pt } from '@/lib/i18n'
// 409 THEME_EXISTS: ayni slug+version zaten kurulu. Arayuz "degistir" onayı
// sunabilsin diye mevcut kaydin kimligi hatada tasinir.
export type ExistingTheme = { name: string; version: string; status: string; installed_at: string }

export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly fields?: Record<string, string>
  readonly issues?: string[]
  readonly field?: string
  readonly existing?: ExistingTheme

  constructor(status: number, code: string, message: string, issues?: string[], fields?: Record<string, string>, field?: string, existing?: ExistingTheme) {
    super(message)
    this.status = status
    this.code = code
    this.issues = issues
    this.fields = fields
    this.field = field
    this.existing = existing
  }
}

type ServerEnvelope = { ok?: boolean; error?: string; message?: string; csrf?: string; field?: string; issues?: string[]; details?: Array<{ message?: string }>; existing?: ExistingTheme }

// Bazı uçlar (örn. tema doğrulama) ayrıntıları `details: [{code, message}]`
// olarak döndürür; bunları string[] içinde yüzeye çıkar ki arayüz tüm
// doğrulama hatalarını listeleyebilsin.
function extractIssues(body: ServerEnvelope): string[] | undefined {
  if (Array.isArray(body.issues)) return body.issues
  if (Array.isArray(body.details)) {
    const list = body.details
      .map((item) => (typeof item?.message === 'string' ? item.message : ''))
      .filter((message) => message !== '')
    return list.length > 0 ? list : undefined
  }
  return undefined
}

// Bazi uclar (örn. ayar kaydi) hatali alani `field: "alan_adi"`
// olarak doner; ilgili inputun altinda gosterilebilsin.
function extractField(body: ServerEnvelope): string | undefined {
  return typeof body.field === 'string' && body.field !== '' ? body.field : undefined
}

let csrfToken: string | null = null

export function setCsrfToken(token: string | null): void {
  csrfToken = token
}

function redirectToLogin(): void {
  if (!window.location.pathname.endsWith('/login.php')) window.location.assign('/admin/login.php')
}

async function request<T>(path: string, init: RequestInit = {}, signal?: AbortSignal): Promise<T> {
  const headers = new Headers(init.headers)
  if (init.method && init.method !== 'GET' && init.method !== 'HEAD' && csrfToken) headers.set('X-CSRF', csrfToken)

  const controller = new AbortController()
  // Çağıran iptali (unmount/sayfa değişimi) ile gerçek zaman aşımını ayırt
  // et ki bilinçli iptaller pt("zaman_asimi") diye raporlanmasın.
  let timedOut = false
  const timeout = window.setTimeout(() => { timedOut = true; controller.abort() }, 30000)
  const abort = () => controller.abort()
  signal?.addEventListener('abort', abort, { once: true })
  try {
    const response = await fetch(`/admin/api/${path}`, {
      ...init,
      headers,
      credentials: 'same-origin',
      signal: controller.signal,
    })
    let body: ServerEnvelope & T
    try {
      const raw: unknown = await response.json()
      if (typeof raw !== 'object' || raw === null) throw new Error('not-object')
      body = raw as ServerEnvelope & T
    } catch {
      throw new ApiError(response.status, 'bad_json', pt('sunucu_gecersiz_bir_yanit_dondurdu'))
    }
    if (response.status === 401) {
      redirectToLogin()
      throw new ApiError(401, body.error ?? 'auth', 'Oturumunuz sona erdi.')
    }
    if (!response.ok || body.ok !== true) {
      throw new ApiError(response.status, body.error ?? 'request_failed', body.message ?? pt('islem_tamamlanamadi'), extractIssues(body), undefined, extractField(body), body.existing)
    }
    if (body.csrf) setCsrfToken(body.csrf)
    return body
  } catch (error) {
    if (error instanceof ApiError) throw error
    if (error instanceof DOMException && error.name === 'AbortError') {
      if (timedOut) throw new ApiError(0, 'timeout', pt('istek_zaman_asimina_ugradi'))
      throw new ApiError(0, 'aborted', pt('istek_iptal_edildi'))
    }
    throw new ApiError(0, 'network', pt('ag_baglantisi_kurulamadi'))
  } finally {
    window.clearTimeout(timeout)
    signal?.removeEventListener('abort', abort)
  }
}

export const api = {
  get<T>(path: string, signal?: AbortSignal): Promise<T> {
    return request<T>(path, { method: 'GET' }, signal)
  },
  post<T>(path: string, body: unknown, signal?: AbortSignal): Promise<T> {
    return request<T>(path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }, signal)
  },
  put<T>(path: string, body: unknown, signal?: AbortSignal): Promise<T> {
    return request<T>(path, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }, signal)
  },
  delete<T>(path: string, body: unknown, signal?: AbortSignal): Promise<T> {
    return request<T>(path, { method: 'DELETE', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }, signal)
  },
  upload<T>(path: string, body: FormData, signal?: AbortSignal): Promise<T> {
    return request<T>(path, { method: 'POST', body }, signal)
  },
}

export async function bootstrapCsrf(): Promise<void> {
  const response = await api.get<{ csrf: string }>('auth_csrf.php')
  setCsrfToken(response.csrf)
}

// İlerleme bildirimli yükleme: fetch upload ilerlemesi vermez, XHR verir.
// CSRF ve 401 yönlendirmesi request() ile aynı kuralları izler.
export function uploadWithProgress<T>(path: string, body: FormData, onProgress: (percent: number) => void, signal?: AbortSignal): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('POST', `/admin/api/${path}`)
    xhr.withCredentials = true
    if (csrfToken) xhr.setRequestHeader('X-CSRF', csrfToken)
    xhr.upload.onprogress = (event) => { if (event.lengthComputable) onProgress(Math.round((event.loaded / event.total) * 100)) }
    const abort = (): void => xhr.abort()
    signal?.addEventListener('abort', abort, { once: true })
    xhr.onerror = () => reject(new ApiError(0, 'network', pt('ag_baglantisi_kurulamadi')))
    xhr.onabort = () => reject(new ApiError(0, 'aborted', pt('yukleme_iptal_edildi')))
    xhr.onload = () => {
      signal?.removeEventListener('abort', abort)
      let parsed: (ServerEnvelope & T) | null = null
      try {
        const raw: unknown = JSON.parse(xhr.responseText)
        if (typeof raw === 'object' && raw !== null) parsed = raw as ServerEnvelope & T
      } catch { parsed = null }
      if (parsed === null) { reject(new ApiError(xhr.status, 'bad_json', pt('sunucu_gecersiz_bir_yanit_dondurdu'))); return }
      if (xhr.status === 401) { redirectToLogin(); reject(new ApiError(401, parsed.error ?? 'auth', 'Oturumunuz sona erdi.')); return }
      if (xhr.status < 200 || xhr.status >= 300 || parsed.ok !== true) {
        reject(new ApiError(xhr.status, parsed.error ?? 'request_failed', parsed.message ?? pt('islem_tamamlanamadi'), extractIssues(parsed), undefined, extractField(parsed), parsed.existing))
        return
      }
      if (parsed.csrf) setCsrfToken(parsed.csrf)
      resolve(parsed)
    }
    xhr.send(body)
  })
}
