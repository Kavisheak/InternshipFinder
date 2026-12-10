import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import AuthLayout from '../../layouts/AuthLayout'
import { api } from '../../lib/api'
import { Alert, Button, Input } from '../../components/ui'

export default function ResetPassword() {
  const [params] = useSearchParams()
  const [pw, setPw] = useState({ password: '', confirm: '' })
  const [msg, setMsg] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const submit = async (e) => {
    e.preventDefault()
    setError('')
    if (pw.password !== pw.confirm) return setError('Passwords do not match.')
    setBusy(true)
    try {
      setMsg((await api.post('/auth/reset', { token: params.get('token'), password: pw.password }, { silent: true })).message)
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <AuthLayout title="Choose a new password" subtitle="You'll be signed out on all other devices." footer={<Link to="/login" className="link">Back to sign in</Link>}>
      {msg ? <Alert tone="green" title="Password changed">{msg} <Link to="/login" className="link">Sign in</Link></Alert> : (
        <form onSubmit={submit} className="space-y-4">
          {error && <Alert tone="red">{error}</Alert>}
          <Input label="New password" type="password" value={pw.password} onChange={(e) => setPw({ ...pw, password: e.target.value })} required hint="8+ characters, letters and numbers." autoComplete="new-password" />
          <Input label="Confirm password" type="password" value={pw.confirm} onChange={(e) => setPw({ ...pw, confirm: e.target.value })} required autoComplete="new-password" />
          <Button type="submit" className="w-full" size="lg" loading={busy}>Update password</Button>
        </form>
      )}
    </AuthLayout>
  )
}
