import { useEffect, useState } from 'react'
import { Mail } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { Alert, Button, Card, Checkbox, Input, Loadable, PageHeader, useAction } from '../../components/ui'

const GROUPS = [
  ['Registration & access', ['student_registration_open', 'company_registration_open', 'require_email_verification', 'max_failed_logins', 'lockout_minutes']],
  ['Hiring rules', ['moderate_postings', 'max_active_applications', 'min_profile_completeness', 'offer_acceptance_days']],
  ['Internships', ['default_mentor_capacity', 'min_attendance_percent']],
  ['Uploads', ['max_cv_mb', 'max_image_mb']],
]

export default function SystemSettings() {
  const state = useApi('/admin/settings')
  const [values, setValues] = useState(null)
  const [busy, run] = useAction()
  useEffect(() => { if (state.data) setValues(Object.fromEntries(state.data.settings.map((s) => [s.key, s.value]))) }, [state.data])
  return (
    <>
      <PageHeader title="System settings" subtitle="Rules that apply across the platform. Changes are recorded in the audit log." />
      <Loadable state={state}>
        {(d) => values && (
          <form className="space-y-6" onSubmit={async (e) => { e.preventDefault(); if (await run(() => api.put('/admin/settings', values))) state.reload() }}>
            {!d.mail_configured && <Alert tone="amber" icon={Mail} title="Email is not configured">In-app notifications still work. Set MAIL_USERNAME and MAIL_PASSWORD in backend/.env to send emails.</Alert>}
            <div className="grid gap-6 lg:grid-cols-2">
              {GROUPS.map(([title, keys]) => (
                <Card key={title} title={title}>
                  <div className="space-y-4">
                    {keys.map((k) => {
                      const s = d.settings.find((x) => x.key === k)
                      if (!s) return null
                      return s.type === 'bool'
                        ? <Checkbox key={k} label={s.label} checked={Boolean(values[k])} onChange={(e) => setValues({ ...values, [k]: e.target.checked })} />
                        : <Input key={k} label={s.label} type="number" min="1" value={values[k]} onChange={(e) => setValues({ ...values, [k]: e.target.value })} />
                    })}
                  </div>
                </Card>
              ))}
            </div>
            <div className="flex justify-end"><Button type="submit" size="lg" loading={busy}>Save settings</Button></div>
          </form>
        )}
      </Loadable>
    </>
  )
}
