import { Link } from 'react-router-dom'
import { AlertTriangle, Award, CalendarClock, ClipboardList, Gavel, GraduationCap, Handshake, Inbox, Megaphone, Plus, UserCog } from 'lucide-react'
import { useApi } from '../../lib/api'
import { fmtDateTime, fmtRelative, MODE_LABEL } from '../../lib/format'
import { Alert, Button, Card, EmptyState, Loadable, PageHeader, StatCard, StatusBadge } from '../../components/ui'

const FUNNEL = [['submitted', 'New'], ['under_review', 'In review'], ['shortlisted', 'Shortlisted'], ['interview_scheduled', 'Interviewing'], ['interviewed', 'Interviewed'], ['selected', 'Selected'], ['offer_issued', 'Offer out'], ['offer_accepted', 'Accepted']]

export default function CompanyDashboard() {
  const state = useApi('/company/dashboard')
  return (
    <>
      <PageHeader title="Dashboard" subtitle="Your hiring pipeline at a glance." actions={<Button icon={Plus} to="/company/postings/new">New posting</Button>} />
      <Loadable state={state}>
        {(d) => {
          const a = d.application_counts
          const max = Math.max(1, ...FUNNEL.map(([k]) => a[k] || 0))
          return (
            <div className="space-y-6">
              {d.awaiting_mentor > 0 && (
                <Alert tone="amber" icon={UserCog} title={`${d.awaiting_mentor} intern${d.awaiting_mentor > 1 ? 's are' : ' is'} waiting for a mentor`} action={<Button size="sm" to="/company/mentors">Assign mentors</Button>}>
                  Students accepted your offer. Assign a mentor so onboarding can start.
                </Alert>
              )}
              {d.reviews_overdue > 0 && (
                <Alert tone="amber" icon={ClipboardList} title={`${d.reviews_overdue} log${d.reviews_overdue > 1 ? 's and tasks' : ' or task'} waiting more than 48 hours for a mentor`} action={<Button size="sm" variant="secondary" to="/company/interns">View interns</Button>}>
                  Mentors have been reminded. Follow up if reviews keep slipping.
                </Alert>
              )}
              {d.open_disputes > 0 && (
                <Alert tone={d.disputes_due > 0 ? 'red' : 'amber'} icon={Gavel} title={`${d.open_disputes} open dispute${d.open_disputes > 1 ? 's' : ''}${d.disputes_due ? ` · ${d.disputes_due} due today or overdue` : ''}`} action={<Button size="sm" to="/company/disputes">Respond</Button>}>
                  Unanswered disputes go to the InternFinder admin automatically when the deadline passes.
                </Alert>
              )}
              {d.approvals > 0 && (
                <Alert tone="blue" icon={Inbox} title={`${d.approvals} item${d.approvals > 1 ? 's' : ''} waiting for your approval`} action={<Button size="sm" to="/company/approvals">Open approvals</Button>}>
                  Escalated leave, intern requests and mentor evaluations.
                </Alert>
              )}
              {d.at_risk > 0 && (
                <Alert tone="red" icon={AlertTriangle} title={`${d.at_risk} intern${d.at_risk > 1 ? 's are' : ' is'} at risk`} action={<Button size="sm" variant="secondary" to="/company/interns">View interns</Button>}>
                  Low attendance, overdue tasks or missing logs.
                </Alert>
              )}
              {(d.pending_completion > 0 || d.certificates_to_issue > 0) && (
                <Alert tone="green" icon={Award} title="Internships ready to close" action={<Button size="sm" variant="secondary" to="/company/approvals">Review</Button>}>
                  {d.pending_completion} waiting for completion approval · {d.certificates_to_issue} certificate{d.certificates_to_issue === 1 ? '' : 's'} to issue.
                </Alert>
              )}
              {d.reschedule_requests > 0 && (
                <Alert tone="blue" icon={CalendarClock} title={`${d.reschedule_requests} reschedule request${d.reschedule_requests > 1 ? 's' : ''}`} action={<Button size="sm" variant="secondary" to="/company/interviews">Review</Button>} />
              )}
              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Live postings" value={d.posting_counts.published || 0} icon={Megaphone} to="/company/postings" />
                <StatCard label="New applications" value={(a.submitted || 0) + (a.under_review || 0)} icon={ClipboardList} tone="violet" to="/company/applications" />
                <StatCard label="Offers awaiting reply" value={d.pending_offers} icon={Handshake} tone="amber" to="/company/offers" />
                <StatCard label="Active interns" value={d.active_interns} icon={GraduationCap} tone="green" to="/company/interns" />
              </div>
              <div className="grid gap-6 lg:grid-cols-5">
                <Card title="Pipeline" subtitle="Applications by stage" className="lg:col-span-3">
                  <div className="space-y-3">
                    {FUNNEL.map(([k, label]) => (
                      <Link key={k} to="/company/applications" className="flex items-center gap-3 rounded-md text-sm hover:bg-slate-50">
                        <span className="w-28 shrink-0 text-slate-600">{label}</span>
                        <span className="h-6 flex-1 overflow-hidden rounded-md bg-slate-100">
                          <span className="block h-full rounded-md bg-gradient-to-r from-brand-400 to-brand-500" style={{ width: `${((a[k] || 0) / max) * 100}%` }} />
                        </span>
                        <span className="w-8 text-right font-medium text-slate-800">{a[k] || 0}</span>
                      </Link>
                    ))}
                  </div>
                </Card>
                <Card title="Upcoming interviews" className="lg:col-span-2" padded={false} actions={<Link to="/company/interviews" className="text-sm link">All</Link>}>
                  {d.upcoming_interviews.length === 0 ? <EmptyState icon={CalendarClock} title="Nothing scheduled" /> : (
                    <ul className="divide-y divide-slate-100">
                      {d.upcoming_interviews.map((i) => (
                        <li key={i.id} className="px-5 py-3">
                          <p className="text-sm font-medium text-slate-900">{i.student_name}</p>
                          <p className="text-xs text-slate-500">{i.posting_title} · {MODE_LABEL[i.mode]}</p>
                          <p className="text-sm text-brand-700">{fmtDateTime(i.scheduled_at)}</p>
                        </li>
                      ))}
                    </ul>
                  )}
                </Card>
              </div>
              <Card title="Recent applications" padded={false} actions={<Link to="/company/applications" className="text-sm link">View all</Link>}>
                {d.recent_applications.length === 0 ? <EmptyState icon={ClipboardList} title="No applications yet" text="Publish a posting to start receiving applications." /> : (
                  <ul className="divide-y divide-slate-100">
                    {d.recent_applications.map((r) => (
                      <li key={r.id}>
                        <Link to={`/company/applications/${r.id}`} className="flex items-center gap-4 px-5 py-3 hover:bg-slate-50">
                          <span className="min-w-0 flex-1"><span className="block text-sm font-medium text-slate-900">{r.student_name}</span><span className="text-xs text-slate-500">{r.posting_title}</span></span>
                          <span className="text-xs text-slate-400">{fmtRelative(r.applied_at)}</span>
                          <StatusBadge status={r.status} />
                        </Link>
                      </li>
                    ))}
                  </ul>
                )}
              </Card>
            </div>
          )
        }}
      </Loadable>
    </>
  )
}
