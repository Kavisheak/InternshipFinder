import { Building2, CalendarDays, CheckCircle2, Globe, GraduationCap, Mail, MapPin, UserCog, Wallet } from 'lucide-react'
import { useApi } from '../../lib/api'
import { fmtDate, fmtDateTime, money, statusLabel } from '../../lib/format'
import { Alert, Avatar, Button, Card, CompanyLogo, EmptyState, Loadable, PageHeader, ProgressBar, StatusBadge, Timeline, cx } from '../../components/ui'

const STAGES = [['awaiting_mentor', 'Offer accepted'], ['onboarding', 'Mentor assigned'], ['active', 'Internship active'], ['completed', 'Completed']]
const ORDER = { awaiting_mentor: 0, onboarding: 1, active: 2, on_hold: 2, extended: 2, pending_completion: 2, completed: 3, certified: 3 }

export default function Internship() {
  const state = useApi('/student/internship')
  return (
    <>
      <PageHeader title="My internship" subtitle="Everything about your placement in one place." />
      <Loadable state={state}>
        {({ internship: i }) => {
          if (!i) return <Card><EmptyState icon={GraduationCap} title="No internship yet" text="Once you accept an offer, your internship details and mentor appear here." action={<Button to="/student/browse">Browse internships</Button>} /></Card>
          const at = ORDER[i.status] ?? 0
          return (
            <div className="space-y-6">
              <Card>
                <div className="flex flex-wrap items-start gap-4">
                  <CompanyLogo name={i.company_name} fileId={i.company_logo} size="lg" />
                  <div className="min-w-0 flex-1">
                    <h2 className="text-xl font-semibold text-slate-900">{i.title}</h2>
                    <p className="text-slate-600">{i.company_name}{i.department ? ` · ${i.department}` : ''}</p>
                  </div>
                  <StatusBadge status={i.status} />
                </div>
                <ol className="mt-6 grid grid-cols-4 gap-2">
                  {STAGES.map(([k, label], idx) => (
                    <li key={k} className="flex flex-col gap-2">
                      <div className={cx('h-1.5 rounded-full', idx <= at ? 'bg-brand-500' : 'bg-slate-100')} />
                      <span className={cx('flex items-center gap-1 text-xs', idx <= at ? 'font-medium text-slate-800' : 'text-slate-400')}>
                        {idx < at && <CheckCircle2 className="h-3.5 w-3.5 text-brand-500" />}{label}
                      </span>
                    </li>
                  ))}
                </ol>
              </Card>

              {i.status === 'awaiting_mentor' && <Alert tone="blue" title="Your company is assigning a mentor">You'll be notified by email as soon as your mentor is assigned.</Alert>}
              {i.status === 'onboarding' && <Alert tone="green" title={`You start on ${fmtDate(i.start_date)}`}>Get in touch with your mentor before day one if you have any questions.</Alert>}
              {i.status === 'on_hold' && <Alert tone="amber" title="Your internship is on hold">The company or administrator has paused this internship. You'll be notified when it resumes.</Alert>}

              <div className="grid gap-6 lg:grid-cols-3">
                <Card title="Your mentor" className="lg:col-span-1">
                  {i.mentor ? (
                    <div className="space-y-4">
                      <div className="flex items-center gap-3">
                        <Avatar name={i.mentor.name} size="lg" />
                        <div>
                          <p className="font-semibold text-slate-900">{i.mentor.name}</p>
                          <p className="text-sm text-slate-500">{i.mentor.designation}</p>
                        </div>
                      </div>
                      <a href={`mailto:${i.mentor.email}`} className="inline-flex items-center gap-2 text-sm link"><Mail className="h-4 w-4" />{i.mentor.email}</a>
                      {i.backup_mentor && <p className="border-t border-slate-100 pt-3 text-sm text-slate-600">Backup mentor: <span className="font-medium text-slate-800">{i.backup_mentor.name}</span></p>}
                    </div>
                  ) : <EmptyState icon={UserCog} title="Not assigned yet" text="Your mentor will appear here." className="py-6" />}
                </Card>
                <Card title="Placement details" className="lg:col-span-2">
                  <div className="grid gap-4 sm:grid-cols-2">
                    {[[CalendarDays, 'Dates', `${fmtDate(i.start_date)} – ${fmtDate(i.end_date)}`], [Wallet, 'Stipend', money(i.stipend_amount)], [MapPin, 'Location', i.location || i.company_address || '—'], [Building2, 'Report to', i.reporting_person || '—']].map(([Icon, k, v]) => (
                      <div key={k} className="flex items-start gap-3"><Icon className="mt-0.5 h-4 w-4 text-brand-500" /><div><p className="text-xs text-slate-500">{k}</p><p className="text-sm font-medium text-slate-800">{v}</p></div></div>
                    ))}
                  </div>
                  {i.website && <a href={i.website} target="_blank" rel="noreferrer noopener" className="mt-4 inline-flex items-center gap-1.5 text-sm link"><Globe className="h-4 w-4" />Company website</a>}
                  <div className="mt-6">
                    <div className="flex justify-between text-sm"><span className="text-slate-600">Progress</span><span className="text-slate-500">{i.days_elapsed} of {i.days_total} days</span></div>
                    <ProgressBar className="mt-2" value={(i.days_elapsed / i.days_total) * 100} tone="bg-brand-500" />
                  </div>
                </Card>
              </div>

              <Card title="History">
                <Timeline items={i.history.map((h) => ({ title: statusLabel(h.to), text: h.reason, at: fmtDateTime(h.at) }))} />
              </Card>
            </div>
          )
        }}
      </Loadable>
    </>
  )
}
