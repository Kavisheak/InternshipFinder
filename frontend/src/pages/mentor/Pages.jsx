import { useMemo, useState } from 'react'
import { CalendarDays, CheckCheck, ChevronLeft, ChevronRight, ClipboardList, ExternalLink, FileText, GraduationCap, Plane, Plus } from 'lucide-react'
import { Link } from 'react-router-dom'
import { api, fileUrl, useApi } from '../../lib/api'
import { addDays, fmtDate, fmtDateTime, todayStr } from '../../lib/format'
import { useAuth } from '../../context/AuthContext'
import { Alert, Badge, Button, Card, EmptyState, Input, Loadable, PageHeader, Select, TagInput, Tabs, cx, useAction } from '../../components/ui'
import { LEAVE_TYPE, WsBadge } from '../../components/internship/shared'
import { TaskDrawer, TaskFormModal } from '../../components/internship/WorkTabs'
import { InternCard } from './Dashboard'

// ====================================================================== interns

export function MentorInterns() {
  const state = useApi('/mentor/interns')
  const [tab, setTab] = useState('current')
  return (
    <>
      <PageHeader title="My interns" subtitle="Everyone you mentor, including interns you cover as backup." />
      <Loadable state={state}>
        {({ interns }) => {
          const current = interns.filter((x) => ['onboarding', 'active', 'on_hold', 'extended', 'pending_completion'].includes(x.status))
          const past = interns.filter((x) => !current.includes(x))
          const list = tab === 'current' ? current : past
          return (
            <>
              <Tabs className="mb-6" value={tab} onChange={setTab} tabs={[{ key: 'current', label: 'Current', count: current.length }, { key: 'past', label: 'Past', count: past.length }]} />
              {list.length === 0 ? <Card><EmptyState icon={GraduationCap} title="No interns here" /></Card> : <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{list.map((x) => <InternCard key={x.id} x={x} />)}</div>}
            </>
          )
        }}
      </Loadable>
    </>
  )
}

// ====================================================================== planner (week view across interns)

const mondayOf = (d) => {
  const x = new Date(d + 'T00:00:00')
  const day = (x.getDay() + 6) % 7
  return addDays(d, -day)
}

export function MentorPlanner() {
  const [from, setFrom] = useState(mondayOf(todayStr()))
  const to = addDays(from, 4)
  const state = useApi(`/mentor/planner?from=${from}&to=${to}`)
  const [form, setForm] = useState(null)
  const [view, setView] = useState(null)
  const days = useMemo(() => [0, 1, 2, 3, 4].map((n) => addDays(from, n)), [from])
  return (
    <>
      <PageHeader title="Task planner" subtitle="Plan work for your interns. Weekends, holidays and approved leave are shown and blocked."
        actions={<Button icon={Plus} onClick={() => setForm({})}>New task</Button>} />
      <div className="mb-4 flex items-center gap-2">
        <Button size="sm" variant="secondary" icon={ChevronLeft} onClick={() => setFrom(addDays(from, -7))}>Previous</Button>
        <Button size="sm" variant="secondary" onClick={() => setFrom(mondayOf(todayStr()))}>This week</Button>
        <Button size="sm" variant="secondary" onClick={() => setFrom(addDays(from, 7))}>Next<ChevronRight className="h-3.5 w-3.5" /></Button>
        <span className="ml-2 text-sm text-slate-600">{fmtDate(from)} – {fmtDate(to)}</span>
      </div>
      <Loadable state={state}>
        {({ interns, tasks }) =>
          interns.length === 0 ? <Card><EmptyState icon={CalendarDays} title="No interns to plan for" /></Card> : (
            <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-card">
              <table className="min-w-[900px] w-full table-fixed text-sm">
                <thead>
                  <tr className="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th className="w-44 px-4 py-2.5 text-left">Intern</th>
                    {days.map((d) => <th key={d} className={cx('px-2 py-2.5 text-left', d === todayStr() && 'text-brand-700')}>{new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}</th>)}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {interns.map((x) => (
                    <tr key={x.id} className="align-top">
                      <td className="px-4 py-3"><Link to={`/mentor/interns/${x.id}?tab=tasks`} className="font-medium text-slate-800 hover:text-brand-700">{x.student_name}</Link>{!x.can_plan && <p className="text-xs text-amber-700">{x.status.replace('_', ' ')}</p>}</td>
                      {days.map((d) => {
                        const blocked = x.holidays[d] ? x.holidays[d] : x.leave.includes(d) ? 'On leave' : d < x.start_date || d > x.end_date ? 'Outside internship' : null
                        const mine = tasks.filter((t) => t.internship_id === x.id && t.scheduled_date <= d && t.due_date >= d)
                        const hours = tasks.filter((t) => t.internship_id === x.id && t.scheduled_date === d).reduce((s, t) => s + (t.est_hours || 0), 0)
                        return (
                          <td key={d} className={cx('px-2 py-2', blocked && 'bg-slate-50')}>
                            {blocked ? <p className="text-xs text-slate-400">{blocked}</p> : (
                              <div className="space-y-1">
                                {mine.map((t) => (
                                  <button key={t.id} type="button" onClick={() => setView(t.id)} className={cx('block w-full truncate rounded-md px-2 py-1 text-left text-xs ring-1 ring-inset', t.overdue ? 'bg-rose-50 text-rose-800 ring-rose-200' : t.status === 'approved' ? 'bg-emerald-50 text-emerald-800 ring-emerald-200' : 'bg-brand-50 text-brand-800 ring-brand-200')} title={t.title}>
                                    {t.title}
                                  </button>
                                ))}
                                {hours > 0 && <p className={cx('text-[11px]', hours > 8 ? 'font-semibold text-rose-600' : 'text-slate-400')}>{hours}h planned</p>}
                                {x.can_plan && d >= todayStr() && <button type="button" onClick={() => setForm({ internship_ids: [x.id], scheduled_date: d, due_date: d })} className="w-full rounded-md py-0.5 text-[11px] text-slate-400 hover:bg-slate-50 hover:text-brand-600">+ Add</button>}
                              </div>
                            )}
                          </td>
                        )
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
              <TaskFormModal open={!!form} onClose={() => setForm(null)} onDone={state.reload} task={form?.task} defaults={form?.task ? undefined : form} interns={interns} />
              <TaskDrawer key={view} id={view} onClose={() => setView(null)} onChanged={state.reload} onEdit={(t) => { setView(null); setForm({ task: t }) }} />
            </div>
          )
        }
      </Loadable>
    </>
  )
}

// ====================================================================== review queue

export function MentorReviews() {
  const state = useApi('/mentor/reviews')
  const [tab, setTab] = useState('tasks')
  const [view, setView] = useState(null)
  const [sel, setSel] = useState([])
  const [busy, run] = useAction()
  return (
    <>
      <PageHeader title="Reviews" subtitle="Submitted work waiting for you. Items older than 48 hours are flagged." />
      <Loadable state={state}>
        {({ tasks, logs, reports }) => (
          <Card padded={false}>
            <Tabs className="px-5" value={tab} onChange={setTab} tabs={[{ key: 'tasks', label: 'Tasks', count: tasks.length }, { key: 'logs', label: 'Daily logs', count: logs.length }, { key: 'reports', label: 'Final reports', count: reports.length }]} />
            {tab === 'tasks' && (tasks.length === 0 ? <EmptyState icon={ClipboardList} title="No tasks waiting" /> : (
              <ul className="divide-y divide-slate-100">
                {tasks.map((t) => (
                  <li key={t.id}><button type="button" onClick={() => setView(t.id)} className="flex w-full flex-wrap items-center gap-3 px-5 py-3 text-left hover:bg-slate-50">
                    <div className="min-w-0 flex-1"><p className="text-sm font-medium text-slate-900">{t.title}</p><p className="text-xs text-slate-500">{t.student_name} · submitted {fmtDateTime(t.submitted_at)}</p></div>
                    {t.revision_count > 0 && <Badge>Revision {t.revision_count}</Badge>}{t.is_late && <Badge tone="amber">Late</Badge>}{t.stale && <Badge tone="red">Waiting &gt; 48h</Badge>}
                    {t.submission_link && <ExternalLink className="h-4 w-4 text-slate-400" />}
                  </button></li>
                ))}
              </ul>
            ))}
            {tab === 'logs' && (logs.length === 0 ? <EmptyState icon={FileText} title="No logs waiting" /> : (
              <>
                <div className="flex items-center gap-3 border-b border-slate-100 px-5 py-2.5">
                  <label className="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" className="h-4 w-4 rounded border-slate-300 text-brand-600" checked={sel.length === logs.length} onChange={(e) => setSel(e.target.checked ? logs.map((l) => l.id) : [])} />Select all</label>
                  <Button size="sm" variant="success" icon={CheckCheck} disabled={!sel.length} loading={busy} onClick={() => run(() => api.post('/mentor/logs/bulk-approve', { ids: sel })).then((r) => { if (r) { setSel([]); state.reload() } })}>Approve selected ({sel.length})</Button>
                </div>
                <ul className="divide-y divide-slate-100">
                  {logs.map((l) => (
                    <li key={l.id} className="flex gap-3 px-5 py-3">
                      <input type="checkbox" aria-label="Select log" className="mt-1 h-4 w-4 rounded border-slate-300 text-brand-600" checked={sel.includes(l.id)} onChange={() => setSel(sel.includes(l.id) ? sel.filter((x) => x !== l.id) : [...sel, l.id])} />
                      <div className="min-w-0 flex-1">
                        <p className="text-sm font-medium text-slate-900">{l.student_name} · {fmtDate(l.date)} <span className="font-normal text-slate-500">({l.total_hours}h)</span> {l.is_late && <Badge tone="amber">Late</Badge>} {l.stale && <Badge tone="red">Waiting &gt; 48h</Badge>}</p>
                        <p className="text-sm text-slate-600">{l.summary}</p>
                        {l.blockers && <p className="text-xs text-amber-700">Blockers: {l.blockers}</p>}
                      </div>
                      <Button size="sm" variant="ghost" to={`/mentor/interns/${l.internship_id}?tab=logs`}>Open</Button>
                    </li>
                  ))}
                </ul>
              </>
            ))}
            {tab === 'reports' && (reports.length === 0 ? <EmptyState icon={FileText} title="No reports waiting" /> : (
              <ul className="divide-y divide-slate-100">{reports.map((r) => <li key={r.internship_id} className="flex items-center gap-3 px-5 py-3 text-sm"><span className="flex-1">{r.student_name} · {fmtDateTime(r.submitted_at)}</span><Button size="sm" variant="soft" to={`/mentor/interns/${r.internship_id}?tab=report`}>Review</Button></li>)}</ul>
            ))}
            <TaskDrawer key={view} id={view} onClose={() => setView(null)} onChanged={state.reload} onEdit={() => setView(null)} />
          </Card>
        )}
      </Loadable>
    </>
  )
}

// ====================================================================== leave queue

export function MentorLeave() {
  const state = useApi('/mentor/leave')
  return (
    <>
      <PageHeader title="Leave requests" subtitle="Approve or reject leave in the intern's workspace. Requests longer than your limit go to HR." />
      <Loadable state={state}>
        {({ requests, limit }) => (
          <Card padded={false} subtitle={`Your approval limit: ${limit} day(s) per request`} title="All requests">
            {requests.length === 0 ? <EmptyState icon={Plane} title="No leave requests" /> : (
              <ul className="divide-y divide-slate-100">
                {requests.map((l) => (
                  <li key={l.id} className="flex flex-wrap items-center gap-3 px-5 py-3">
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-slate-900">{l.student_name} · {LEAVE_TYPE[l.type]} · {l.days} day(s)</p>
                      <p className="text-xs text-slate-500">{fmtDate(l.from_date)}{l.to_date !== l.from_date && ` – ${fmtDate(l.to_date)}`} · {l.reason}</p>
                      {l.file && <a className="text-xs link" href={fileUrl(l.file.id)} target="_blank" rel="noreferrer">{l.file.name}</a>}
                    </div>
                    <WsBadge status={l.status} />
                    <Button size="sm" variant={l.status === 'pending' ? 'primary' : 'ghost'} to={`/mentor/interns/${l.internship_id}?tab=leave`}>{l.status === 'pending' ? 'Decide' : 'Open'}</Button>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )}
      </Loadable>
    </>
  )
}

// ====================================================================== profile & availability

export function MentorProfile() {
  const state = useApi('/mentor/profile')
  const { refresh } = useAuth()
  return (
    <>
      <PageHeader title="My mentor profile" subtitle="Your availability decides whether your backup mentor covers your interns." />
      <Loadable state={state}>{({ profile }) => <ProfileForm p={profile} onSaved={() => { state.reload(); refresh() }} />}</Loadable>
    </>
  )
}

function ProfileForm({ p, onSaved }) {
  const [f, setF] = useState({ designation: p.designation || '', skills: p.skills, availability: p.availability, unavailable_until: p.unavailable_until || '' })
  const [busy, run] = useAction()
  return (
    <div className="grid gap-6 lg:grid-cols-3">
      <Card title="Details" className="lg:col-span-2">
        <div className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Name" value={p.name} disabled hint="HR manages your name and email." />
            <Input label="Email" value={p.email} disabled />
            <Input label="Designation" value={f.designation} onChange={(e) => setF({ ...f, designation: e.target.value })} />
            <Input label="Department" value={p.department || '—'} disabled />
          </div>
          <TagInput label="Skills" value={f.skills} onChange={(skills) => setF({ ...f, skills })} hint="Used to match you with interns." />
          <div className="grid gap-4 sm:grid-cols-2">
            <Select label="Availability" value={f.availability} onChange={(e) => setF({ ...f, availability: e.target.value })}>
              <option value="available">Available</option><option value="on_leave">On leave</option><option value="unavailable">Unavailable</option>
            </Select>
            {f.availability !== 'available' && <Input type="date" label="Back on" min={todayStr()} value={f.unavailable_until} onChange={(e) => setF({ ...f, unavailable_until: e.target.value })} />}
          </div>
          {f.availability !== 'available' && <Alert tone="amber" title="Out of office">Your backup mentor will see your interns' reviews and leave requests until you return.</Alert>}
          <Button loading={busy} onClick={() => run(() => api.put('/mentor/profile', f)).then((r) => r && onSaved())}>Save</Button>
        </div>
      </Card>
      <Card title="Workload">
        <p className="text-3xl font-semibold text-slate-900">{p.load} <span className="text-base font-normal text-slate-500">/ {p.max_interns}</span></p>
        <p className="text-sm text-slate-500">active interns (HR sets your maximum)</p>
        <p className="mt-4 text-sm text-slate-600">{p.company_name}</p>
      </Card>
    </div>
  )
}
