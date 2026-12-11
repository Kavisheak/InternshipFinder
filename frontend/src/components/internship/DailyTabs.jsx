import { useState } from 'react'
import { AlertTriangle, CalendarDays, CheckCircle2, Circle, Clock, FileText, LogIn, LogOut, Mail, MapPin, Plus, Upload, UserCog, Wallet } from 'lucide-react'
import { api, fileUrl, useApi } from '../../lib/api'
import { fmtDate, fmtDateTime, fmtTime, money, statusLabel, todayStr } from '../../lib/format'
import { Alert, Avatar, Badge, Button, Card, Checkbox, ConfirmDialog, EmptyState, Input, Loadable, Modal, ProgressBar, Select, Textarea, Timeline, cx, useAction } from '../ui'
import { LEAVE_TYPE, Metric, RiskBadge, WsBadge, toForm, useWs } from './shared'

// ====================================================================== overview

/** Start confirmation, changed start date and carry-over notices (spec F, G). */
function StartNotices() {
  const { i, reload } = useWs()
  const [busy, run] = useAction()
  const student = i.viewer === 'student'
  const needsConfirm = ['active', 'extended', 'onboarding'].includes(i.status) && !i.start_confirmed_at && i.start_date <= todayStr()
  return (
    <>
      {i.start_change_pending && (student
        ? <Alert tone="amber" icon={CalendarDays} title="Your start date changed" action={<Button size="sm" loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/start-date/ack`)).then((r) => r && reload())}>I acknowledge</Button>}>
            New dates: {fmtDate(i.start_date)} – {fmtDate(i.end_date)}. Please confirm you have seen this.
          </Alert>
        : <Alert tone="amber" icon={CalendarDays} title="Waiting for the intern to acknowledge the new start date" />)}
      {needsConfirm && (student
        ? <Alert tone="blue" icon={CheckCircle2} title="Have you started your internship?" action={<Button size="sm" loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/confirm-start`)).then((r) => r && reload())}>Yes, I have started</Button>}>
            Confirm your first day so your company and mentor know you have joined.
          </Alert>
        : <Alert tone="amber" icon={AlertTriangle} title="The intern has not confirmed their start yet" />)}
      {i.carried_days > 0 && <Alert tone="blue" title={`${i.carried_days} day${i.carried_days === 1 ? '' : 's'} carried over`}>Days completed in an earlier placement that was interrupted count towards attendance here.</Alert>}
      {i.interrupted && <Alert tone="amber" title="This placement was interrupted">The InternFinder team ended it because the company could not continue. Completed days carry over to the next placement.</Alert>}
      {i.manual && !student && <p className="text-xs text-slate-500">Manual placement created by the InternFinder admin.</p>}
    </>
  )
}

export function OverviewTab({ go }) {
  const { i, reload } = useWs()
  const [busy, run] = useAction()
  const [note, setNote] = useState('')
  const m = i.metrics
  const t = i.today
  const student = i.viewer === 'student'
  const working = ['active', 'extended'].includes(i.status)

  return (
    <div className="space-y-6">
      <StartNotices />
      {i.status === 'awaiting_mentor' && <Alert tone="blue" title="The company is assigning a mentor">You'll be notified as soon as a mentor is assigned.</Alert>}
      {i.status === 'onboarding' && <Alert tone="green" title={`Starts on ${fmtDate(i.start_date)}`}>{student ? 'Complete your onboarding checklist before day one.' : 'Prepare the onboarding checklist and plan the first tasks.'}</Alert>}
      {i.status === 'on_hold' && <Alert tone="amber" title="This internship is on hold">Check-in, task scheduling and log deadlines are paused until it resumes.</Alert>}
      {i.status === 'pending_completion' && <Alert tone="blue" title="The internship period has ended">{student ? 'Finish your final report, self-assessment and survey. HR will then review completion.' : 'Review the completion checklist.'}</Alert>}
      {i.certificate && student && i.certificate.status === 'issued' && (
        <Alert tone="green" icon={CheckCircle2} title="Your certificate is ready" action={<Button size="sm" onClick={() => go('certificate')}>View certificate</Button>}>Certificate number {i.certificate.number}</Alert>
      )}

      {student && working && (
        <Card title="Today" subtitle={fmtDate(t.date)}>
          {!t.working_day ? (
            <p className="text-sm text-slate-600">{t.problem || 'No work today.'}</p>
          ) : t.attendance ? (
            <div className="flex flex-wrap items-center gap-4">
              <div className="flex items-center gap-3">
                <div className="flex h-11 w-11 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><CheckCircle2 className="h-6 w-6" /></div>
                <div>
                  <p className="font-medium text-slate-900">Checked in at {fmtTime(t.attendance.check_in_at) || '—'} <WsBadge status={t.attendance.status} className="ml-1" /></p>
                  <p className="text-sm text-slate-500">{t.attendance.check_out_at ? `Checked out at ${fmtTime(t.attendance.check_out_at)}` : 'Remember to check out and submit your daily log.'}</p>
                </div>
              </div>
              <div className="ml-auto flex gap-2">
                {t.can_check_out && <Button variant="secondary" icon={LogOut} loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/checkout`)).then((r) => r && reload())}>Check out</Button>}
                <Button variant="soft" icon={FileText} onClick={() => go('logs')}>{t.log_status ? 'Daily log: ' + statusLabel(t.log_status) : 'Write daily log'}</Button>
              </div>
            </div>
          ) : (
            <div className="flex flex-wrap items-end gap-3">
              <Input className="min-w-[240px] flex-1" label={t.requires_note ? 'What are you working on today?' : 'Note (optional)'} required={t.requires_note} value={note} onChange={(e) => setNote(e.target.value)} placeholder="e.g. Finishing the login API" />
              <Button icon={LogIn} loading={busy} disabled={!t.can_check_in} onClick={() => run(() => api.post(`/internships/${i.id}/checkin`, { note })).then((r) => r && reload())}>Check in</Button>
            </div>
          )}
          {t.tasks.length > 0 && (
            <div className="mt-5 border-t border-slate-100 pt-4">
              <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Tasks for today</p>
              <ul className="space-y-1.5">
                {t.tasks.map((x) => (
                  <li key={x.id} className="flex items-center gap-2 text-sm">
                    <Circle className="h-3.5 w-3.5 text-brand-400" />
                    <button type="button" className="text-left text-slate-800 hover:text-brand-700" onClick={() => go('tasks')}>{x.title}</button>
                    <WsBadge status={x.status} />
                    {x.due_date < t.date && <Badge tone="red">Overdue</Badge>}
                  </li>
                ))}
              </ul>
            </div>
          )}
        </Card>
      )}

      {!['awaiting_mentor', 'onboarding', 'cancelled'].includes(i.status) && (
        <div>
          <div className="mb-3 flex items-center gap-2">
            <h3 className="text-sm font-semibold text-slate-900">Progress</h3>
            {!student && <RiskBadge risk={m.risk} />}
          </div>
          <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
            <Metric label="Attendance" value={m.attendance_percent} min={m.min_attendance_percent} hint={`Minimum ${m.min_attendance_percent}%`} />
            <Metric label="Tasks approved" value={m.task_percent} hint={`${m.tasks_approved} of ${m.tasks_total}`} />
            <Metric label="Daily logs" value={m.log_percent} hint={`${m.logs_submitted} of ${m.required_days} days`} />
            <Metric label="Avg. task rating" value={m.avg_task_rating} suffix=" / 5" hint={m.tasks_overdue ? `${m.tasks_overdue} overdue` : 'None overdue'} />
          </div>
          {!student && m.risk_reasons?.length > 0 && (
            <Alert className="mt-3" tone={m.risk === 'red' ? 'red' : 'amber'} icon={AlertTriangle} title="Watch out">{m.risk_reasons.join(' · ')}</Alert>
          )}
        </div>
      )}

      <div className="grid gap-6 lg:grid-cols-3">
        <Card title={student ? 'Your mentor' : 'People'}>
          {i.mentor ? (
            <div className="space-y-4">
              {!student && (
                <div className="flex items-center gap-3">
                  <Avatar name={i.student.name} />
                  <div className="min-w-0"><p className="font-medium text-slate-900">{i.student.name}</p><p className="truncate text-sm text-slate-500">{i.student.university}</p></div>
                </div>
              )}
              <div className="flex items-center gap-3">
                <Avatar name={i.mentor.name} />
                <div className="min-w-0">
                  <p className="font-medium text-slate-900">{i.mentor.name} {!student && <span className="text-xs font-normal text-slate-500">(mentor)</span>}</p>
                  <p className="text-sm text-slate-500">{i.mentor.designation}</p>
                  {i.mentor.availability !== 'available' && <WsBadge status={i.mentor.availability} />}
                </div>
              </div>
              <a href={`mailto:${i.mentor.email}`} className="inline-flex items-center gap-2 text-sm link"><Mail className="h-4 w-4" />{i.mentor.email}</a>
              {i.backup_mentor && <p className="border-t border-slate-100 pt-3 text-sm text-slate-600">Backup mentor: <span className="font-medium text-slate-800">{i.backup_mentor.name}</span></p>}
            </div>
          ) : <EmptyState icon={UserCog} title="No mentor yet" className="py-6" />}
        </Card>
        <Card title="Placement details" className="lg:col-span-2">
          <div className="grid gap-4 sm:grid-cols-2">
            {[[CalendarDays, 'Dates', `${fmtDate(i.start_date)} – ${fmtDate(i.end_date)}${i.original_end_date ? ` (originally ${fmtDate(i.original_end_date)})` : ''}`],
              [Wallet, 'Stipend', money(i.stipend_amount)], [MapPin, 'Location', i.location || i.company_address || '—'], [Clock, 'Report to', i.reporting_person || '—']].map(([Icon, k, v]) => (
              <div key={k} className="flex items-start gap-3"><Icon className="mt-0.5 h-4 w-4 text-brand-500" /><div><p className="text-xs text-slate-500">{k}</p><p className="text-sm font-medium text-slate-800">{v}</p></div></div>
            ))}
          </div>
          <div className="mt-6">
            <div className="flex justify-between text-sm"><span className="text-slate-600">Time elapsed</span><span className="text-slate-500">{i.days_elapsed} of {i.days_total} days</span></div>
            <ProgressBar className="mt-2" value={(i.days_elapsed / i.days_total) * 100} tone="bg-brand-500" />
          </div>
          {i.final_score !== null && <p className="mt-4 text-sm text-slate-700">Final score: <span className="font-semibold">{i.final_score}</span></p>}
          {i.outcome_reason && <p className="mt-2 text-sm text-slate-600">Outcome note: {i.outcome_reason}</p>}
        </Card>
      </div>

      <Card title="History">
        <Timeline items={i.history.map((h) => ({ title: statusLabel(h.to), text: [h.reason, h.by].filter(Boolean).join(' · '), at: fmtDateTime(h.at) }))} />
      </Card>
    </div>
  )
}

// ====================================================================== onboarding

export function OnboardingTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/onboarding`)
  const [busy, run] = useAction()
  const upload = (item, file) => run(() => api.post(`/internships/${i.id}/onboarding/${item.id}`, toForm({ file }))).then((r) => r && (state.reload(), reloadWs()))
  const toggle = (item) => run(() => api.post(`/internships/${i.id}/onboarding/${item.id}`)).then((r) => r && (state.reload(), reloadWs()))
  return (
    <Loadable state={state}>
      {({ items }) => {
        const done = items.filter((x) => x.done).length
        const missing = items.filter((x) => x.owner === 'student' && x.kind === 'upload' && !x.done).length
        return (
          <div className="space-y-6">
          <StartNotices />
          {missing > 0 && i.status === 'onboarding' && <Alert tone="amber" title="Required documents">The internship cannot start until the intern uploads {missing === 1 ? 'the last document' : `${missing} documents`}.</Alert>}
          <Card title="Onboarding checklist" subtitle={`${done} of ${items.length} done`}>
            <ProgressBar value={(done / Math.max(1, items.length)) * 100} className="mb-5" />
            <ul className="divide-y divide-slate-100">
              {items.map((x) => {
                const mine = (x.owner === 'student' && i.viewer === 'student') || (x.owner === 'company' && ['company', 'mentor'].includes(i.viewer))
                return (
                  <li key={x.id} className="flex flex-wrap items-center gap-3 py-3">
                    {x.done ? <CheckCircle2 className="h-5 w-5 text-emerald-500" /> : <Circle className="h-5 w-5 text-slate-300" />}
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-slate-900">{x.title} <Badge tone={x.owner === 'student' ? 'blue' : 'violet'} className="ml-1">{x.owner === 'student' ? 'Intern' : 'Company'}</Badge></p>
                      {x.description && <p className="text-xs text-slate-500">{x.description}</p>}
                      {x.file && <a className="text-xs link" href={fileUrl(x.file.id)} target="_blank" rel="noreferrer">{x.file.name}</a>}
                      {x.done && <p className="text-xs text-slate-400">Done {fmtDateTime(x.done_at)}{x.done_by ? ` by ${x.done_by}` : ''}</p>}
                    </div>
                    {mine && x.kind === 'upload' && (
                      <label className={cx('inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg px-3 text-xs font-medium', x.done ? 'bg-white text-slate-700 ring-1 ring-slate-300' : 'bg-brand-600 text-white')}>
                        <Upload className="h-3.5 w-3.5" />{x.done ? 'Replace' : 'Upload'}
                        <input type="file" className="sr-only" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" disabled={busy} onChange={(e) => e.target.files[0] && upload(x, e.target.files[0])} />
                      </label>
                    )}
                    {mine && x.kind === 'tick' && <Button size="sm" variant={x.done ? 'secondary' : 'primary'} loading={busy} onClick={() => toggle(x)}>{x.done ? 'Undo' : 'Mark done'}</Button>}
                  </li>
                )
              })}
            </ul>
          </Card>
          </div>
        )
      }}
    </Loadable>
  )
}

// ====================================================================== attendance

export function AttendanceTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/attendance`)
  const [fix, setFix] = useState(null)
  const canFix = ['mentor', 'company', 'admin'].includes(i.viewer)
  return (
    <Loadable state={state}>
      {({ days, summary }) => (
        <div className="space-y-6">
          <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
            <Metric label="Attendance" value={summary.attendance_percent} min={summary.min_percent} hint={`Minimum ${summary.min_percent}%`} />
            {['present', 'late', 'absent', 'on_leave'].map((k) => <Metric key={k} label={statusLabel(k) === k ? k : ({ present: 'Present', late: 'Late', absent: 'Absent', on_leave: 'On leave' }[k])} value={summary.counts[k] || 0} suffix="" />)}
          </div>
          <Card title="Daily record" subtitle={`Check-in after ${summary.late_after} counts as late.${canFix && i.viewer === 'mentor' ? ` You can correct the last ${summary.correction_days} days; older changes need HR.` : ''}`} padded={false}>
            {days.length === 0 ? <EmptyState icon={CalendarDays} title="No attendance yet" text="Days appear here once the internship starts." /> : (
              <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                  <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr><th className="px-5 py-2.5">Date</th><th className="px-3 py-2.5">Status</th><th className="px-3 py-2.5">In</th><th className="px-3 py-2.5">Out</th><th className="px-3 py-2.5">Note</th>{canFix && <th className="px-5 py-2.5" />}</tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {days.map((d) => (
                      <tr key={d.date} className={cx(['weekend', 'holiday'].includes(d.status) && 'bg-slate-50/60 text-slate-400')}>
                        <td className="whitespace-nowrap px-5 py-2.5">{fmtDate(d.date)}</td>
                        <td className="px-3 py-2.5"><WsBadge status={d.status} />{d.holiday && <span className="ml-2 text-xs">{d.holiday}</span>}</td>
                        <td className="px-3 py-2.5">{fmtTime(d.check_in_at)}</td>
                        <td className="px-3 py-2.5">{fmtTime(d.check_out_at)}</td>
                        <td className="max-w-xs px-3 py-2.5 text-slate-600">{d.note}{d.source === 'correction' && <span className="block text-xs text-amber-700">Corrected by {d.corrected_by}: {d.correction_reason}</span>}</td>
                        {canFix && <td className="px-5 py-2.5 text-right">{!['weekend', 'holiday', 'pending'].includes(d.status) && <Button size="sm" variant="ghost" onClick={() => setFix(d)}>Correct</Button>}</td>}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>
          <CorrectModal day={fix} onClose={() => setFix(null)} onDone={() => { state.reload(); reloadWs() }} id={i.id} />
        </div>
      )}
    </Loadable>
  )
}

function CorrectModal({ day, onClose, onDone, id }) {
  const [status, setStatus] = useState('present')
  const [reason, setReason] = useState('')
  const [busy, run] = useAction()
  return (
    <Modal open={!!day} onClose={onClose} title="Correct attendance" subtitle={day && fmtDate(day.date)} size="sm"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={busy} onClick={() => run(() => api.post(`/internships/${id}/attendance/correct`, { date: day.date, status, reason })).then((r) => { if (r) { onDone(); onClose(); setReason('') } })}>Save</Button></>}>
      <div className="space-y-4">
        <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)}>
          {['present', 'late', 'half_day', 'absent', 'wfh'].map((s) => <option key={s} value={s}>{{ present: 'Present', late: 'Late', half_day: 'Half day', absent: 'Absent', wfh: 'Work from home' }[s]}</option>)}
        </Select>
        <Textarea label="Reason" required rows={3} value={reason} onChange={(e) => setReason(e.target.value)} />
      </div>
    </Modal>
  )
}

// ====================================================================== leave

export function LeaveTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/leave`)
  const [open, setOpen] = useState(false)
  const [decide, setDecide] = useState(null)
  const [busy, run] = useAction()
  const canRequest = i.viewer === 'student' && ['onboarding', 'active', 'extended'].includes(i.status)
  const after = () => { state.reload(); reloadWs() }
  return (
    <Loadable state={state}>
      {({ balance, requests }) => (
        <div className="space-y-6">
          <div className="grid grid-cols-3 gap-3">
            <Metric label="Leave allowance" value={balance.allowance} suffix=" days" />
            <Metric label="Used" value={balance.used} suffix=" days" />
            <Metric label="Remaining" value={balance.remaining} suffix=" days" hint={`Mentor can approve up to ${balance.mentor_limit} days; longer leave goes to HR.`} />
          </div>
          <Card title="Leave requests" actions={canRequest && <Button icon={Plus} onClick={() => setOpen(true)}>Request leave</Button>} padded={false}>
            {requests.length === 0 ? <EmptyState icon={CalendarDays} title="No leave requests" /> : (
              <ul className="divide-y divide-slate-100">
                {requests.map((l) => {
                  const mentorCan = i.viewer === 'mentor' && l.status === 'pending'
                  const hrCan = ['company', 'admin'].includes(i.viewer) && ['pending', 'escalated'].includes(l.status)
                  return (
                    <li key={l.id} className="flex flex-wrap items-start gap-3 px-5 py-4">
                      <div className="min-w-0 flex-1">
                        <p className="text-sm font-medium text-slate-900">{LEAVE_TYPE[l.type]} leave · {l.half_day ? 'Half day' : `${l.days} day${l.days === 1 ? '' : 's'}`} <WsBadge status={l.status} className="ml-1" /></p>
                        <p className="text-sm text-slate-600">{fmtDate(l.from_date)}{l.to_date !== l.from_date && ` – ${fmtDate(l.to_date)}`}</p>
                        <p className="mt-1 text-sm text-slate-600">{l.reason}</p>
                        {l.file && <a className="text-xs link" href={fileUrl(l.file.id)} target="_blank" rel="noreferrer">{l.file.name}</a>}
                        {l.decision_reason && <p className="mt-1 text-xs text-slate-500">Decision: {l.decision_reason}{l.decided_by ? ` (${l.decided_by})` : ''}</p>}
                      </div>
                      <div className="flex gap-2">
                        {(mentorCan || hrCan) && <Button size="sm" variant="success" onClick={() => setDecide({ l, d: 'approve' })}>Approve</Button>}
                        {(mentorCan || hrCan) && <Button size="sm" variant="danger-soft" onClick={() => setDecide({ l, d: 'reject' })}>Reject</Button>}
                        {mentorCan && <Button size="sm" variant="secondary" onClick={() => setDecide({ l, d: 'escalate' })}>Send to HR</Button>}
                        {l.can_cancel && <Button size="sm" variant="ghost" loading={busy} onClick={() => run(() => api.post(`/leave/${l.id}/cancel`)).then((r) => r && after())}>Cancel</Button>}
                      </div>
                    </li>
                  )
                })}
              </ul>
            )}
          </Card>
          <LeaveModal open={open} onClose={() => setOpen(false)} i={i} onDone={after} />
          <ConfirmDialog open={!!decide} onClose={() => setDecide(null)}
            title={decide && { approve: 'Approve leave', reject: 'Reject leave', escalate: 'Send to HR' }[decide.d]}
            confirmLabel={decide && { approve: 'Approve', reject: 'Reject', escalate: 'Send to HR' }[decide.d]}
            tone={decide?.d === 'reject' ? 'danger' : 'primary'} reason requireReason={decide?.d === 'reject'}
            onConfirm={async (reason) => { const r = await api.post(`/leave/${decide.l.id}/decide`, { decision: decide.d, reason }); after(); return r }} />
        </div>
      )}
    </Loadable>
  )
}

function LeaveModal({ open, onClose, i, onDone }) {
  const [f, setF] = useState({ type: 'personal', from_date: todayStr(), to_date: todayStr(), half_day: false, reason: '' })
  const [file, setFile] = useState(null)
  const [busy, run] = useAction()
  const set = (k) => (e) => setF({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })
  const submit = () => run(() => api.post(`/internships/${i.id}/leave`, toForm({ ...f, half_day: f.half_day ? 1 : '', file }))).then((r) => { if (r) { onDone(); onClose() } })
  return (
    <Modal open={open} onClose={onClose} title="Request leave" footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={busy} onClick={submit}>Send request</Button></>}>
      <div className="space-y-4">
        <Select label="Type" value={f.type} onChange={set('type')}>{Object.entries(LEAVE_TYPE).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
        <div className="grid gap-4 sm:grid-cols-2">
          <Input type="date" label="From" value={f.from_date} min={i.start_date} max={i.end_date} onChange={set('from_date')} />
          <Input type="date" label="To" value={f.to_date} min={f.from_date} max={i.end_date} onChange={set('to_date')} />
        </div>
        {f.from_date === f.to_date && <Checkbox label="Half day" checked={f.half_day} onChange={set('half_day')} />}
        <Textarea label="Reason" required rows={3} value={f.reason} onChange={set('reason')} />
        <Input type="file" label="Supporting document" hint={f.type === 'sick' ? 'Required for sick leave longer than 2 days (medical certificate).' : 'Optional'} accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" onChange={(e) => setFile(e.target.files[0] || null)} />
        <p className="text-xs text-slate-500">Past dates are allowed only for sick or emergency leave, within 2 days.</p>
      </div>
    </Modal>
  )
}
