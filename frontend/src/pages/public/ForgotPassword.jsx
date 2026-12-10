import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Mail } from 'lucide-react'
import AuthLayout from '../../layouts/AuthLayout'
import { api } from '../../lib/api'
import { Alert, Button, Input } from '../../components/ui'

export default function ForgotPassword() {
  const [email, setEmail] = useState('')
  const [msg, setMsg] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setError('')
    try {
      setMsg((await api.post('/auth/forgot', { email }, { silent: true })).message)
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <AuthLayout title="Reset your password" subtitle="Enter your email and we'll send you a reset link (valid for 1 hour)." footer={<Link to="/login" className="link">Back to sign in</Link>}>
      {msg ? <Alert tone="green" title="Check your email">{msg}</Alert> : (
        <form onSubmit={submit} className="space-y-4">
          {error && <Alert tone="red">{error}</Alert>}
          <Input label="Email" type="email" icon={Mail} value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus />
          <Button type="submit" className="w-full" size="lg" loading={busy}>Send reset link</Button>
        </form>
      )}
    </AuthLayout>
  )
}
