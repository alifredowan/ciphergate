// All talking to the Laravel API happens here.

const listeners = new Set()
let steps = []
let serverKey = null

export const xray = {
  get: () => steps,
  subscribe(fn) {
    listeners.add(fn)
    return () => listeners.delete(fn)
  },
  add(title, detail) {
    steps = [{ id: crypto.randomUUID(), title, detail, at: new Date().toLocaleTimeString() }, ...steps].slice(0, 40)
    listeners.forEach((fn) => fn())
  },
  clear() {
    steps = []
    listeners.forEach((fn) => fn())
  },
}

const cookie = (name) =>
  decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(`${name}=`))?.slice(name.length + 1) ?? '')

export class ApiError extends Error {
  constructor(status, data) {
    const first = data?.errors && Object.values(data.errors)[0]?.[0]
    super(first || data?.message || `Request failed (${status})`)
    this.status = status
    this.data = data
  }
}

export async function api(path, { method = 'GET', body, csrf = true } = {}) {
  if (method !== 'GET' && csrf && !cookie('XSRF-TOKEN')) {
    await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
  }
  const isForm = body instanceof FormData
  const headers = { Accept: 'application/json' }
  if (body && !isForm) headers['Content-Type'] = 'application/json'
  if (method !== 'GET' && csrf) headers['X-XSRF-TOKEN'] = cookie('XSRF-TOKEN')

  const response = await fetch(`/api${path}`, {
    method,
    headers,
    credentials: 'same-origin',
    body: isForm ? body : body && JSON.stringify(body),
  })
  const data = await response.json().catch(() => ({}))
  data.xray?.forEach((s) => xray.add(s.title, s.detail))
  if (!response.ok) throw new ApiError(response.status, data)
  return data
}

const toBase64 = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer)))

export async function loadServerKey() {
  serverKey ??= api('/public-key').then(async ({ jwk, demo }) => ({
    demo,
    key: await crypto.subtle.importKey('jwk', jwk, { name: 'RSA-OAEP', hash: 'SHA-256' }, false, ['encrypt']),
  }))
  return serverKey
}

/** RSA-OAEP encrypt a secret in the browser before it is sent. */
export async function rsaEncrypt(text, label = 'password') {
  const { key } = await loadServerKey()
  const cipher = toBase64(await crypto.subtle.encrypt({ name: 'RSA-OAEP' }, key, new TextEncoder().encode(text)))
  xray.add(`Browser encrypted '${label}' with the server's RSA key`, `${cipher.slice(0, 64)}…`)
  return cipher
}
