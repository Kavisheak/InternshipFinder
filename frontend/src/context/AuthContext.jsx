import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { api } from '../lib/api'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  const refresh = useCallback(async () => {
    try {
      const d = await api.get('/auth/me', { silent: true })
      setUser(d.user)
      return d.user
    } catch {
      setUser(null)
      return null
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    refresh()
    const onExpired = () => setUser(null)
    window.addEventListener('auth:expired', onExpired)
    return () => window.removeEventListener('auth:expired', onExpired)
  }, [refresh])

  // keep the unread badge and student stage fresh
  useEffect(() => {
    if (!user) return
    const t = setInterval(refresh, 60000)
    return () => clearInterval(t)
  }, [user, refresh])

  const login = useCallback(async (email, password) => {
    const d = await api.post('/auth/login', { email, password }, { silent: true })
    setUser(d.user)
    return d.user
  }, [])

  const register = useCallback(async (payload) => {
    const d = await api.post('/auth/register', payload, { silent: true })
    if (d.user) setUser(d.user)
    return d
  }, [])

  const logout = useCallback(async () => {
    try {
      await api.post('/auth/logout', {}, { silent: true })
    } finally {
      setUser(null)
    }
  }, [])

  const value = useMemo(() => ({ user, loading, refresh, login, register, logout, setUser }), [user, loading, refresh, login, register, logout])
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export const useAuth = () => useContext(AuthContext)

// eslint-disable-next-line react-refresh/only-export-components
export const homeFor = (user) => {
  if (!user) return '/login'
  if (['company', 'admin', 'mentor'].includes(user.role)) return `/${user.role}`
  // Interns with a running internship land on their workspace.
  return ['onboarding', 'active', 'on_hold', 'extended', 'pending_completion'].includes(user.student?.internship?.status) ? '/student/internship' : '/student'
}
