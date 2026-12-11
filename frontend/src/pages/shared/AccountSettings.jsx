import { useState } from 'react'
import { useAuth } from '../../context/AuthContext'
import { api } from '../../lib/api'
import { Button, Card, DefinitionList, Input, PageHeader, useAction } from '../../components/ui'

export default function AccountSettings() {
  const { user } = useAuth()
  const [pw, setPw] = useState({ current_password: '', new_password: '', confirm: '' })
  const [busy, run] = useAction()
  const submit = async (e) => {
    e.preventDefault()
    if (pw.new_password !== pw.confirm) return run(async () => { throw new Error('New passwords do not match.') })
    const r = await run(() => api.post('/auth/change-password', pw))
    if (r) setPw({ current_password: '', new_password: '', confirm: '' })
  }
  return (
    <>
      <PageHeader title="Account settings" subtitle="Your sign-in details and security." />
      <div className="grid gap-6 lg:grid-cols-2">
        <Card title="Account">
          <DefinitionList cols={1} items={[['Name', user.name], ['Email', user.email], ['Account type', user.role === 'company' ? 'Company (HR)' : user.role === 'admin' ? 'Administrator' : 'Student']]} />
        </Card>
        <Card title="Change password" subtitle="Other devices will be signed out.">
          <form onSubmit={submit} className="space-y-4">
            <Input label="Current password" type="password" autoComplete="current-password" value={pw.current_password} onChange={(e) => setPw({ ...pw, current_password: e.target.value })} required />
            <Input label="New password" type="password" autoComplete="new-password" hint="8+ characters, letters and numbers." value={pw.new_password} onChange={(e) => setPw({ ...pw, new_password: e.target.value })} required />
            <Input label="Confirm new password" type="password" autoComplete="new-password" value={pw.confirm} onChange={(e) => setPw({ ...pw, confirm: e.target.value })} required />
            <Button type="submit" loading={busy}>Update password</Button>
          </form>
        </Card>
      </div>
    </>
  )
}
