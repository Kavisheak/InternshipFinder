import { CalendarDays, ClipboardCheck, ClipboardList, FileText, GraduationCap, Inbox, Plane } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { useAuth } from '../../context/AuthContext'
import { Alert, Avatar, Badge, Button, Card, EmptyState, Loadable, PageHeader, StatCard, StatusBadge } from '../../components/ui'
import { RiskBadge, WsBadge } from '../../components/internship/shared'

export function InternCard({ x }) {
  const m = x.metrics
  return (
    <Link to={`/mentor/interns/${x.id}`} className="block rounded-xl border border-slate-200 bg-white p-4 shadow-card transition hover:border-brand-300">
      <div className="flex items-center gap-3">
        <Avatar name={x.student_name} />
        <div className="min-w-0 flex-1">
          <p className="truncate font-medium text-slate-900">{x.student_name}</p>
          <p className="truncate text-xs text-slate-500">{x.title}</p>
        </div>
        {m && ['active', 'extended'].includes(x.status) ? <RiskBadge risk={m.risk} /> : <StatusBadge status={x.status} />}
      </div>
      {m && m.started && (
        <div className="mt-4 grid grid-cols-3 gap-2 text-center text-xs">
          <div className="rounded-lg bg-slate-50 p-2"><p className="text-slate-500">Attendance</p><p className="text-sm font-semibold text-slate-800">{m.attendance_percent}%</p></div>
          <div className="rounded-lg bg-slate-50 p-2"><p className="text-slate-500">Tasks</p><p className="text-sm font-semibold text-slate-800">{m.tasks_approved}/{m.tasks_total}</p></div>
          <div className="rounded-lg bg-slate-50 p-2"><p className="text-slate-500">Logs</p><p className="text-sm font-semibold text-slate-800">{m.log_percent}%</p></div>
        </div>
      )}
      <div className="mt-3 flex flex-wrap gap-1.5">
        {x.is_backup && <Badge tone="violet">Covering as backup</Badge>}
        {['active', 'extended'].includes(x.status) && (x.checked_in_today ? <WsBadge status={x.checked_in_today} /> : <Badge tone="gray">Not checked in</Badge>)}
        {x.last_log_status === 'missing' && <Badge tone="red">Yesterday's log missing</Badge>}
        {m?.tasks_overdue > 0 && <Badge tone="red">{m.tasks_overdue} overdue</Badge>}
      </div>
    </Link>
  )
}

export default function MentorDashboard() {
  const { user } = useAuth()
  const state = useApi('/mentor/dashboard')
  return (
    <>
      <PageHeader title="Mentor dashboard" subtitle={`${user.mentor?.company_name || ''} · ${user.mentor?.designation || 'Mentor'}`}
        actions={<Button icon={CalendarDays} to="/mentor/planner">Task planner</Button>} />
      {user.mentor?.availability && user.mentor.availability !== 'available' && (
        <Alert className="mb-6" tone="amber" icon={Plane} title="You are marked as out of office" action={<Button size="sm" variant="secondary" to="/mentor/profile">Change</Button>}>Your backup mentor covers your interns' reviews meanwhile.</Alert>
      )}
      <Loadable state={state}>
        {(d) => (
          <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
              <StatCard label="Tasks to review" value={d.queue.tasks_to_review} icon={ClipboardList} tone={d.queue.tasks_overdue_review ? 'rose' : 'blue'} hint={d.queue.tasks_overdue_review ? `${d.queue.tasks_overdue_review} waiting over 48h` : undefined} to="/mentor/reviews" />
              <StatCard label="Logs to review" value={d.queue.logs_to_review} icon={FileText} tone={d.queue.logs_overdue_review ? 'rose' : 'violet'} hint={d.queue.logs_overdue_review ? `${d.queue.logs_overdue_review} waiting over 48h` : undefined} to="/mentor/reviews" />
              <StatCard label="Leave requests" value={d.queue.leave_pending} icon={Plane} tone="amber" to="/mentor/leave" />
              <StatCard label="Reports to review" value={d.queue.reports_to_review} icon={ClipboardCheck} tone="green" to="/mentor/reviews" />
            </div>
            {d.evaluations_due.length > 0 && (
              <Card title="Evaluations due">
                <ul className="divide-y divide-slate-100">
                  {d.evaluations_due.map((e) => (
                    <li key={`${e.internship_id}-${e.type}`} className="flex items-center gap-3 py-2.5 text-sm">
                      <span className="flex-1 text-slate-800">{e.type === 'mid' ? 'Mid-term' : 'Final'} evaluation · {e.student_name}</span>
                      <WsBadge status={e.status} />
                      <Button size="sm" variant="soft" to={`/mentor/interns/${e.internship_id}?tab=evaluations`}>Open</Button>
                    </li>
                  ))}
                </ul>
              </Card>
            )}
            {d.starting_this_week.length > 0 && (
              <Alert tone="blue" title="Starting soon">{d.starting_this_week.map((s) => `${s.student_name} on ${fmtDate(s.start_date)}`).join(' · ')} — prepare onboarding and first tasks.</Alert>
            )}
            <div>
              <h2 className="mb-3 text-base font-semibold text-slate-900">My interns</h2>
              {d.interns.length === 0 ? <Card><EmptyState icon={GraduationCap} title="No interns assigned" text="When HR assigns you an intern, they appear here." /></Card> : (
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{d.interns.map((x) => <InternCard key={x.id} x={x} />)}</div>
              )}
            </div>
            {d.queue.requests_pending > 0 && <Alert tone="amber" icon={Inbox} title={`${d.queue.requests_pending} attendance correction request(s) waiting`}>Open the intern's Requests tab to decide.</Alert>}
          </div>
        )}
      </Loadable>
    </>
  )
}
