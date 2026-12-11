import { useEffect, useState } from 'react'
import { Mail } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { Alert, Button, Card, Checkbox, Input, Loadable, PageHeader, Textarea, useAction } from '../../components/ui'

const GROUPS = [
  ['Registration & access', ['student_registration_open', 'company_registration_open', 'require_email_verification', 'student_email_domains', 'max_failed_logins', 'lockout_minutes']],
  ['Hiring rules', ['moderate_postings', 'max_active_applications', 'min_profile_completeness', 'offer_acceptance_days']],
  ['Internships', ['default_mentor_capacity', 'allocation_escalate_days', 'stale_application_days', 'min_attendance_percent', 'late_after', 'work_hours_per_day', 'timezone']],
  ['Logs & leave', ['min_log_percent', 'log_grace_days', 'log_reminder_time', 'review_reminder_hours', 'log_auto_approve_days', 'leave_days_per_4_weeks', 'mentor_leave_limit_days', 'attendance_correction_days']],
  ['Evaluation & scoring', ['evaluation_criteria', 'weight_mentor_evaluation', 'weight_logs', 'weight_report']],
  ['Disputes', ['dispute_window_days', 'dispute_response_days', 'termination_review_days']],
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
                      if (s.type === 'bool') return <Checkbox key={k} label={s.label} checked={Boolean(values[k])} onChange={(e) => setValues({ ...values, [k]: e.target.checked })} />
                      if (s.type === 'text') return <Textarea key={k} label={s.label} rows={3} hint="Comma-separated. Applies to evaluations started after the change." value={values[k]} onChange={(e) => setValues({ ...values, [k]: e.target.value })} />
                      return <Input key={k} label={s.label} type={s.type === 'time' ? 'time' : 'number'} min={s.type === 'time' ? undefined : k.startsWith('weight') ? '0' : '1'} value={values[k]} onChange={(e) => setValues({ ...values, [k]: e.target.value })} />
                    })}
                  </div>
                  {title === 'Evaluation & scoring' && <p className="mt-3 text-xs text-slate-500">The three weights must add up to 100. Mentor evaluations count mid-term 30% and final 70%.</p>}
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
