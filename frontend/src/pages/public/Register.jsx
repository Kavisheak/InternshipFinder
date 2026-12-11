import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { Building2, GraduationCap } from 'lucide-react'
import AuthLayout from '../../layouts/AuthLayout'
import { homeFor, useAuth } from '../../context/AuthContext'
import { api } from '../../lib/api'
import { Alert, Button, Input, cx } from '../../components/ui'

export default function Register() {
  const { register } = useAuth()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const [role, setRole] = useState(params.get('role') === 'company' ? 'company' : 'student')
  const [form, setForm] = useState({ name: '', email: '', password: '', confirm: '', company_name: '', registration_no: '', industry: '', city: '' })
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [busy, setBusy] = useState(false)
  const [open, setOpen] = useState({ student_registration_open: true, company_registration_open: true })
  useEffect(() => { api.get('/meta', { silent: true }).then((d) => setOpen(d.settings)).catch(() => {}) }, [])
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })
  const closed = role === 'student' ? !open.student_registration_open : !open.company_registration_open

  const submit = async (e) => {
    e.preventDefault()
    setError('')
    if (form.password !== form.confirm) return setError('Passwords do not match.')
    setBusy(true)
    try {
      const d = await register({ role, ...form })
      if (d.user) navigate(homeFor(d.user) + (role === 'student' ? '/profile' : '/profile'), { replace: true })
      else setDone({ message: d.message, pending: d.pending })
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  if (done) return <AuthLayout title={done.pending ? 'Waiting for approval' : 'Check your inbox'} subtitle={done.message} footer={<Link to="/login" className="link">Back to sign in</Link>} />

  return (
    <AuthLayout title="Create your account" subtitle="It takes less than a minute." footer={<>Already have an account? <Link to="/login" className="link">Sign in</Link></>}>
      <div className="mb-6 grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-1" role="radiogroup" aria-label="Account type">
        {[['student', 'I am a student', GraduationCap], ['company', 'I am hiring', Building2]].map(([k, label, Icon]) => (
          <button key={k} type="button" role="radio" aria-checked={role === k} onClick={() => setRole(k)}
            className={cx('flex items-center justify-center gap-2 rounded-lg py-2 text-sm font-medium transition', role === k ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500 hover:text-slate-700')}>
            <Icon className="h-4 w-4" />{label}
          </button>
        ))}
      </div>
      {closed ? (
        <Alert tone="amber" title="Registration is closed">{role === 'student' ? 'Student' : 'Company'} sign-ups are currently closed by the administrator.</Alert>
      ) : (
        <form onSubmit={submit} className="space-y-4">
          {error && <Alert tone="red">{error}</Alert>}
          {role === 'company' && (
            <div className="grid gap-4 sm:grid-cols-2">
              <Input label="Company name" value={form.company_name} onChange={set('company_name')} required className="sm:col-span-2" />
              <Input label="Business registration no." value={form.registration_no} onChange={set('registration_no')} required hint="Used to verify your company." />
              <Input label="City" value={form.city} onChange={set('city')} />
            </div>
          )}
          <Input label={role === 'company' ? 'Your name (HR contact)' : 'Full name'} value={form.name} onChange={set('name')} required autoComplete="name" />
          <Input label={role === 'company' ? 'Work email' : 'Email'} type="email" value={form.email} onChange={set('email')} required autoComplete="email" />
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Password" type="password" value={form.password} onChange={set('password')} required autoComplete="new-password" hint="8+ characters, letters and numbers." />
            <Input label="Confirm password" type="password" value={form.confirm} onChange={set('confirm')} required autoComplete="new-password" />
          </div>
          <Button type="submit" className="w-full" size="lg" loading={busy}>Create account</Button>
          {role === 'company' && <p className="text-center text-xs text-slate-500">An administrator verifies new companies before they can publish internships.</p>}
        </form>
      )}
    </AuthLayout>
  )
}
