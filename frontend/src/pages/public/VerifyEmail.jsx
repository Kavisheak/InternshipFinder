import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import AuthLayout from '../../layouts/AuthLayout'
import { api } from '../../lib/api'
import { Alert, Spinner } from '../../components/ui'

export default function VerifyEmail() {
  const [params] = useSearchParams()
  const [state, setState] = useState({ loading: true })
  useEffect(() => {
    api.post('/auth/verify', { token: params.get('token') }, { silent: true })
      .then((d) => setState({ ok: true, msg: d.message }))
      .catch((e) => setState({ ok: false, msg: e.message }))
  }, [params])
  return (
    <AuthLayout title="Email verification" footer={<Link to="/login" className="link">Go to sign in</Link>}>
      {state.loading ? <Spinner /> : <Alert tone={state.ok ? 'green' : 'red'}>{state.msg}</Alert>}
    </AuthLayout>
  )
}
