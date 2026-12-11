import { useCallback, useEffect, useRef, useState } from 'react'

export class ApiError extends Error {
  constructor(message, status, data) {
    super(message)
    this.status = status
    this.data = data
  }
}

async function request(method, path, body, { silent = false } = {}) {
  const headers = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
  let payload
  if (body instanceof FormData) payload = body
  else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }
  let res
  try {
    res = await fetch('/api' + path, { method, headers, body: payload, credentials: 'include' })
  } catch {
    throw new ApiError('Cannot reach the server. Check that the backend is running.', 0)
  }
  let data = null
  try {
    data = await res.json()
  } catch {
    /* non-JSON response */
  }
  if (!res.ok || (data && data.success === false)) {
    if (res.status === 401 && !silent) window.dispatchEvent(new Event('auth:expired'))
    throw new ApiError(data?.message || `Request failed (${res.status})`, res.status, data)
  }
  return data ?? {}
}

export const api = {
  get: (p, o) => request('GET', p, undefined, o),
  post: (p, b, o) => request('POST', p, b ?? {}, o),
  put: (p, b, o) => request('PUT', p, b ?? {}, o),
  del: (p, o) => request('DELETE', p, undefined, o),
}

export const fileUrl = (id) => (id ? `/api/files/${id}` : null)

/** Load data from a GET endpoint. Returns { data, error, loading, reload, setData }. */
export function useApi(path) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(Boolean(path))
  const seq = useRef(0)

  const reload = useCallback(async () => {
    if (!path) return
    const id = ++seq.current
    setLoading(true)
    try {
      const d = await api.get(path)
      if (id === seq.current) {
        setData(d)
        setError(null)
      }
    } catch (e) {
      if (id === seq.current) setError(e)
    } finally {
      if (id === seq.current) setLoading(false)
    }
  }, [path])

  useEffect(() => {
    reload()
  }, [reload])

  return { data, error, loading, reload, setData }
}

/** Keep unsent text in localStorage so an expired session or closed tab does not lose it. */
export const drafts = {
  get(key) {
    try { return JSON.parse(localStorage.getItem('draft:' + key)) } catch { return null }
  },
  set(key, value) {
    try { localStorage.setItem('draft:' + key, JSON.stringify(value)) } catch { /* storage full or blocked */ }
  },
  clear(key) {
    try { localStorage.removeItem('draft:' + key) } catch { /* ignore */ }
  },
}
