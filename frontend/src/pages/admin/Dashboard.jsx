import { Link } from 'react-router-dom'
import { Briefcase, Building2, FileCheck2, Gavel, GraduationCap, Hourglass, Users } from 'lucide-react'
import { useApi } from '../../lib/api'
import { fmtRelative } from '../../lib/format'
import { Alert, Button, Card, Loadable, PageHeader, StatCard } from '../../components/ui'

const FUNNEL = [['applications', 'Applications'], ['shortlisted', 'Shortlisted'], ['interviewed', 'Interviewed'], ['offered', 'Offers'], ['accepted', 'Accepted'], ['placed', 'Placed']]

export default function AdminDashboard() {
  const state = useApi('/admin/dashboard')
  return (
    <>
      <PageHeader title="Admin dashboard" subtitle="Platform activity and items that need your attention." />
      <Loadable state={state}>
        {(d) => {
          const max = Math.max(1, d.funnel.applications)
          return (
            <div className="space-y-6">
              {(d.companies.pending || 0) > 0 && <Alert tone="amber" icon={Building2} title={`${d.companies.pending} compan${d.companies.pending > 1 ? 'ies' : 'y'} waiting for verification`} action={<Button size="sm" to="/admin/companies">Review</Button>} />}
              {d.pending_reviews > 0 && <Alert tone="blue" icon={FileCheck2} title={`${d.pending_reviews} posting${d.pending_reviews > 1 ? 's' : ''} waiting for approval`} action={<Button size="sm" variant="secondary" to="/admin/postings">Moderate</Button>} />}
              {d.cases_to_handle > 0 && <Alert tone="red" icon={Gavel} title={`${d.cases_to_handle} dispute${d.cases_to_handle > 1 ? 's' : ''} or report${d.cases_to_handle > 1 ? 's' : ''} need your decision`} action={<Button size="sm" variant="secondary" to="/admin/cases">Open queue</Button>} />}
              {d.awaiting_mentor_over_7d > 0 && <Alert tone="red" icon={Hourglass} title={`${d.awaiting_mentor_over_7d} intern${d.awaiting_mentor_over_7d > 1 ? 's have' : ' has'} waited more than 7 days for a mentor`} action={<Button size="sm" variant="secondary" to="/admin/internships">View</Button>} />}
              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Students" value={d.users.students} icon={Users} to="/admin/users" />
                <StatCard label="Verified companies" value={d.companies.verified || 0} icon={Building2} tone="green" hint={`${d.users.companies} registered`} to="/admin/companies" />
                <StatCard label="Live postings" value={d.postings.published || 0} icon={Briefcase} tone="violet" to="/admin/postings" />
                <StatCard label="Active internships" value={(d.internships.active || 0) + (d.internships.onboarding || 0)} icon={GraduationCap} tone="amber" hint={`${d.internships.awaiting_mentor || 0} awaiting mentor`} to="/admin/internships" />
              </div>
              <div className="grid gap-6 lg:grid-cols-5">
                <Card title="Placement funnel" className="lg:col-span-3">
                  <div className="space-y-3">
                    {FUNNEL.map(([k, label]) => (
                      <div key={k} className="flex items-center gap-3 text-sm">
                        <span className="w-28 text-slate-600">{label}</span>
                        <span className="h-6 flex-1 overflow-hidden rounded-md bg-slate-100"><span className="block h-full rounded-md bg-gradient-to-r from-brand-400 to-brand-500" style={{ width: `${(d.funnel[k] / max) * 100}%` }} /></span>
                        <span className="w-10 text-right font-medium text-slate-800">{d.funnel[k]}</span>
                      </div>
                    ))}
                  </div>
                </Card>
                <Card title="Recent activity" className="lg:col-span-2" padded={false} actions={<Link to="/admin/audit" className="text-sm link">Audit log</Link>}>
                  <ul className="divide-y divide-slate-100">
                    {d.recent_activity.map((r, i) => (
                      <li key={i} className="px-5 py-2.5 text-sm">
                        <p className="text-slate-800"><span className="font-medium">{r.by}</span> · {r.action.replace(/_/g, ' ')}</p>
                        <p className="text-xs text-slate-400">{r.entity} #{r.entity_id ?? '—'} · {fmtRelative(r.at)}</p>
                      </li>
                    ))}
                  </ul>
                </Card>
              </div>
            </div>
          )
        }}
      </Loadable>
    </>
  )
}
