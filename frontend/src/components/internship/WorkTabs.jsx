import { useEffect, useMemo, useState } from 'react'
import { AlertTriangle, CheckCheck, ClipboardList, ExternalLink, FileText, Flag, Pencil, Play, Plus, Send, Trash2, X } from 'lucide-react'
import { api, drafts, fileUrl, useApi } from '../../lib/api'
import { fmtDate, fmtDateTime, todayStr } from '../../lib/format'
import { Alert, Badge, Button, Card, Checkbox, ConfirmDialog, EmptyState, Input, Loadable, Modal, Select, Tabs, Textarea, Timeline, cx, useAction } from '../ui'
import { CATEGORY, PRIORITY_TONE, Stars, WsBadge, toForm, useWs, wsLabel } from './shared'

// ====================================================================== task form (used here and by the mentor planner)

const EMPTY_TASK = { title: '', description: '', category: 'development', priority: 'medium', scheduled_date: todayStr(), due_date: todayStr(), est_hours: '', acceptance_criteria: '', links: '', mandatory: true, submission_type: 'none', repeat: 'none', repeat_until: '' }

export function TaskFormModal({ open, onClose, onDone, interns, task, defaults }) {
  const editing = !!task
  const [f, setF] = useState(EMPTY_TASK)
  const [ids, setIds] = useState([])
  const [busy, run] = useAction()
  const [warnings, setWarnings] = useState([])
  useEffect(() => {
    if (!open) return
    setWarnings([])
    if (task) setF({ ...EMPTY_TASK, ...task, links: (task.links || []).join('\n'), est_hours: task.est_hours ?? '' })
    else setF({ ...EMPTY_TASK, ...(defaults || {}) })
    setIds(defaults?.internship_ids || (interns?.length === 1 ? [interns[0].id] : []))
  }, [open, task, defaults, interns])
  const set = (k) => (e) => setF({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })
  const save = () =>
    run(async () => {
      const body = { ...f, links: f.links, mandatory: f.mandatory ? 1 : 0 }
      const r = editing ? await api.put(`/tasks/${task.id}`, { ...body, _version: task.version }) : await api.post('/mentor/tasks', { ...body, internship_ids: ids })
      return r
    }).then((r) => {
      if (!r) return
      if (r.warnings?.length) setWarnings(r.warnings)
      onDone?.()
      if (!r.warnings?.length) onClose()
    })
  return (
    <Modal open={open} onClose={onClose} size="lg" title={editing ? 'Edit task' : 'New task'}
      footer={<><Button variant="secondary" onClick={onClose}>{warnings.length ? 'Close' : 'Cancel'}</Button><Button loading={busy} onClick={save}>{editing ? 'Save changes' : 'Create task'}</Button></>}>
      <div className="space-y-4">
        {warnings.length > 0 && <Alert tone="amber" title="Saved, but check the workload">{warnings.join(' ')}</Alert>}
        {!editing && interns && interns.length > 1 && (
          <div>
            <p className="mb-1.5 text-sm font-medium text-slate-700">Assign to</p>
            <div className="flex flex-wrap gap-2">
              {interns.filter((x) => x.can_plan !== false).map((x) => (
                <label key={x.id} className={cx('cursor-pointer rounded-lg px-3 py-1.5 text-sm ring-1', ids.includes(x.id) ? 'bg-brand-50 text-brand-700 ring-brand-300' : 'text-slate-600 ring-slate-200')}>
                  <input type="checkbox" className="sr-only" checked={ids.includes(x.id)} onChange={() => setIds(ids.includes(x.id) ? ids.filter((y) => y !== x.id) : [...ids, x.id])} />
                  {x.student_name}
                </label>
              ))}
            </div>
          </div>
        )}
        <Input label="Title" required value={f.title} onChange={set('title')} />
        <Textarea label="Description" rows={3} value={f.description || ''} onChange={set('description')} />
        <div className="grid gap-4 sm:grid-cols-3">
          <Select label="Category" value={f.category} onChange={set('category')}>{Object.entries(CATEGORY).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
          <Select label="Priority" value={f.priority} onChange={set('priority')}>{['high', 'medium', 'low'].map((k) => <option key={k} value={k}>{k[0].toUpperCase() + k.slice(1)}</option>)}</Select>
          <Input label="Estimated hours" type="number" min="0.5" max="24" step="0.5" value={f.est_hours} onChange={set('est_hours')} />
        </div>
        <div className="grid gap-4 sm:grid-cols-2">
          <Input label="Scheduled date" type="date" required value={f.scheduled_date} onChange={(e) => setF({ ...f, scheduled_date: e.target.value, due_date: f.due_date < e.target.value ? e.target.value : f.due_date })} />
          <Input label="Due date" type="date" required min={f.scheduled_date} value={f.due_date} onChange={set('due_date')} />
        </div>
        {!editing && (
          <div className="grid gap-4 sm:grid-cols-2">
            <Select label="Repeat" value={f.repeat} onChange={set('repeat')}><option value="none">Does not repeat</option><option value="daily">Every working day</option><option value="weekly">Weekly</option></Select>
            {f.repeat !== 'none' && <Input label="Repeat until" type="date" required min={f.scheduled_date} value={f.repeat_until} onChange={set('repeat_until')} />}
          </div>
        )}
        <Textarea label="Acceptance criteria" rows={2} value={f.acceptance_criteria || ''} onChange={set('acceptance_criteria')} hint="What 'done' looks like." />
        <Textarea label="Resource links" rows={2} value={f.links} onChange={set('links')} hint="One URL per line." />
        <div className="grid gap-4 sm:grid-cols-2">
          <Select label="Submission" value={f.submission_type} onChange={set('submission_type')}><option value="none">No submission needed</option><option value="file">File upload</option><option value="link">Link (e.g. pull request)</option><option value="text">Written answer</option></Select>
          <Checkbox className="sm:mt-7" label="Mandatory" checked={!!f.mandatory} onChange={set('mandatory')} />
        </div>
        <p className="text-xs text-slate-500">Weekends, company holidays and approved leave are blocked automatically.</p>
      </div>
    </Modal>
  )
}

// ====================================================================== tasks tab

export function TasksTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/tasks`)
  const [filter, setFilter] = useState('open')
  const [view, setView] = useState(null)
  const [form, setForm] = useState(null)
  const after = () => { state.reload(); reloadWs() }
  return (
    <Loadable state={state}>
      {({ tasks, can_plan }) => {
        const groups = {
          open: tasks.filter((t) => ['scheduled', 'in_progress', 'revision_requested'].includes(t.status)),
          review: tasks.filter((t) => t.status === 'submitted'),
          done: tasks.filter((t) => t.status === 'approved'),
          cancelled: tasks.filter((t) => t.status === 'cancelled'),
        }
        const list = groups[filter]
        return (
          <Card padded={false} title="Tasks" actions={can_plan && <Button icon={Plus} onClick={() => setForm({ defaults: { internship_ids: [i.id] } })}>New task</Button>}>
            <Tabs className="px-5" value={filter} onChange={setFilter} tabs={[
              { key: 'open', label: 'To do', count: groups.open.length }, { key: 'review', label: 'In review', count: groups.review.length },
              { key: 'done', label: 'Approved', count: groups.done.length }, { key: 'cancelled', label: 'Cancelled', count: groups.cancelled.length }]} />
            {list.length === 0 ? <EmptyState icon={ClipboardList} title="Nothing here" text={filter === 'open' && i.viewer === 'student' ? 'Your mentor has not scheduled new tasks.' : undefined} /> : (
              <ul className="divide-y divide-slate-100">
                {list.map((t) => (
                  <li key={t.id}>
                    <button type="button" onClick={() => setView(t.id)} className="flex w-full flex-wrap items-center gap-3 px-5 py-3.5 text-left hover:bg-slate-50">
                      <div className="min-w-0 flex-1">
                        <p className="text-sm font-medium text-slate-900">{t.title}</p>
                        <p className="text-xs text-slate-500">{CATEGORY[t.category]} · {fmtDate(t.scheduled_date)} → due {fmtDate(t.due_date)}{t.est_hours ? ` · ${t.est_hours}h` : ''}</p>
                      </div>
                      {t.is_blocked && <Badge tone="red"><Flag className="h-3 w-3" />Blocked</Badge>}
                      {t.overdue && <Badge tone="red">Overdue</Badge>}
                      {t.is_late && <Badge tone="amber">Late</Badge>}
                      <Badge tone={PRIORITY_TONE[t.priority]}>{t.priority}</Badge>
                      {t.rating && <Stars value={t.rating} size="sm" />}
                      <WsBadge status={t.status} />
                    </button>
                  </li>
                ))}
              </ul>
            )}
            <TaskDrawer key={view} id={view} onClose={() => setView(null)} onChanged={after} onEdit={(t) => { setView(null); setForm({ task: t }) }} />
            <TaskFormModal open={!!form} onClose={() => setForm(null)} onDone={after} task={form?.task} defaults={form?.defaults} interns={[{ id: i.id, student_name: i.student.name }]} />
          </Card>
        )
      }}
    </Loadable>
  )
}

export function TaskDrawer({ id, onClose, onChanged, onEdit }) {
  const state = useApi(id ? `/tasks/${id}` : null)
  const [busy, run] = useAction()
  const [sub, setSub] = useState({ text: '', link: '', file: null })
  const [review, setReview] = useState({ rating: 0, comment: '', due_date: '' })
  const [block, setBlock] = useState('')
  const [cancel, setCancel] = useState(false)
  useEffect(() => { setSub({ text: '', link: '', file: null }); setReview({ rating: 0, comment: '', due_date: '' }); setBlock('') }, [id])
  const t = state.data?.task
  const act = (path, body, close) => run(() => api.post(`/tasks/${id}/${path}`, body)).then((r) => { if (r) { onChanged(); if (close) onClose(); else state.reload() } })
  const v = t?.viewer
  const open = t && ['scheduled', 'in_progress', 'revision_requested'].includes(t.status)
  return (
    <Modal open={!!id} onClose={onClose} size="lg" title={t?.title || 'Task'} subtitle={t && `${CATEGORY[t.category]} · due ${fmtDate(t.due_date)}`}>
      {!t ? <div className="py-10 text-center text-sm text-slate-400">Loading…</div> : (
        <div className="space-y-5">
          <div className="flex flex-wrap items-center gap-2">
            <WsBadge status={t.status} /><Badge tone={PRIORITY_TONE[t.priority]}>{t.priority} priority</Badge>
            {t.mandatory && <Badge tone="indigo">Mandatory</Badge>}{t.overdue && <Badge tone="red">Overdue</Badge>}{t.is_late && <Badge tone="amber">Submitted late</Badge>}
            {t.revision_count > 0 && <Badge>{t.revision_count} revision{t.revision_count > 1 ? 's' : ''}</Badge>}
            {v === 'mentor' && open && <Button size="sm" variant="ghost" icon={Pencil} className="ml-auto" onClick={() => onEdit(t)}>Edit</Button>}
          </div>
          {t.description && <p className="whitespace-pre-line text-sm text-slate-700">{t.description}</p>}
          {t.acceptance_criteria && <div className="rounded-lg bg-slate-50 p-3 text-sm"><p className="text-xs font-semibold uppercase text-slate-500">Acceptance criteria</p><p className="mt-1 whitespace-pre-line text-slate-700">{t.acceptance_criteria}</p></div>}
          {t.links.length > 0 && <ul className="space-y-1">{t.links.map((l) => <li key={l}><a href={l} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 text-sm link"><ExternalLink className="h-3.5 w-3.5" />{l}</a></li>)}</ul>}
          {t.is_blocked && <Alert tone="red" icon={Flag} title="Intern is blocked">{t.blocked_reason}</Alert>}
          {t.review_comment && <Alert tone={t.status === 'approved' ? 'green' : 'amber'} title={t.status === 'approved' ? 'Mentor feedback' : 'Revision requested'}>{t.review_comment}</Alert>}

          {(t.submitted_at || t.submission_text || t.submission_link || t.submission_file) && (
            <div className="rounded-lg border border-slate-200 p-3 text-sm">
              <p className="text-xs font-semibold uppercase text-slate-500">Submission {t.submitted_at && `· ${fmtDateTime(t.submitted_at)}`}</p>
              {t.submission_text && <p className="mt-1 whitespace-pre-line text-slate-700">{t.submission_text}</p>}
              {t.submission_link && <a href={t.submission_link} target="_blank" rel="noreferrer noopener" className="mt-1 inline-flex items-center gap-1 link"><ExternalLink className="h-3.5 w-3.5" />{t.submission_link}</a>}
              {t.submission_file && <a href={fileUrl(t.submission_file)} target="_blank" rel="noreferrer" className="mt-1 inline-flex items-center gap-1 link"><FileText className="h-3.5 w-3.5" />Submitted file</a>}
            </div>
          )}

          {v === 'student' && open && (
            <div className="space-y-3 rounded-xl border border-brand-100 bg-brand-50/40 p-4">
              {t.status === 'scheduled' && <Button size="sm" variant="soft" icon={Play} loading={busy} onClick={() => act('start')}>Start task</Button>}
              {t.submission_type === 'text' && <Textarea label="Your answer" rows={3} value={sub.text} onChange={(e) => setSub({ ...sub, text: e.target.value })} />}
              {t.submission_type === 'link' && <Input label="Link to your work" placeholder="https://" value={sub.link} onChange={(e) => setSub({ ...sub, link: e.target.value })} />}
              {t.submission_type === 'file' && <Input type="file" label="Your file" onChange={(e) => setSub({ ...sub, file: e.target.files[0] || null })} />}
              {t.submission_type === 'none' && <Textarea label="Notes (optional)" rows={2} value={sub.text} onChange={(e) => setSub({ ...sub, text: e.target.value })} />}
              <div className="flex flex-wrap gap-2">
                <Button icon={Send} loading={busy} onClick={() => act('submit', toForm(sub), true)}>Submit for review</Button>
                {!t.is_blocked ? (
                  <div className="flex flex-1 gap-2"><Input className="flex-1" placeholder="What is blocking you?" value={block} onChange={(e) => setBlock(e.target.value)} /><Button variant="secondary" icon={Flag} loading={busy} onClick={() => act('block', { blocked: true, reason: block })}>Flag blocked</Button></div>
                ) : <Button variant="secondary" loading={busy} onClick={() => act('block', { blocked: false })}>Mark unblocked</Button>}
              </div>
            </div>
          )}

          {v === 'mentor' && t.status === 'submitted' && (
            <div className="space-y-3 rounded-xl border border-brand-100 bg-brand-50/40 p-4">
              <p className="text-sm font-medium text-slate-800">Review</p>
              <Stars value={review.rating} onChange={(rating) => setReview({ ...review, rating })} />
              <Textarea label="Comment" rows={3} value={review.comment} onChange={(e) => setReview({ ...review, comment: e.target.value })} hint="Required when asking for a revision." />
              <Input type="date" label="New due date (for revisions, optional)" value={review.due_date} min={todayStr()} onChange={(e) => setReview({ ...review, due_date: e.target.value })} />
              <div className="flex gap-2">
                <Button variant="success" icon={CheckCheck} loading={busy} onClick={() => act('review', { decision: 'approve', rating: review.rating, comment: review.comment }, true)}>Approve</Button>
                <Button variant="secondary" loading={busy} onClick={() => act('review', { decision: 'revise', comment: review.comment, due_date: review.due_date }, true)}>Request revision</Button>
              </div>
            </div>
          )}
          {v === 'mentor' && (open || t.status === 'submitted') && <Button variant="danger-soft" size="sm" icon={Trash2} onClick={() => setCancel(true)}>Cancel task</Button>}

          <div>
            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">History</p>
            <Timeline items={t.history.map((h) => ({ title: h.from === h.to ? (h.note || 'Updated') : wsLabel(h.to), text: [h.from !== h.to && h.note, h.by].filter(Boolean).join(' · '), at: fmtDateTime(h.at) }))} />
          </div>
          <ConfirmDialog open={cancel} onClose={() => setCancel(false)} title="Cancel this task?" confirmLabel="Cancel task" tone="danger" requireReason
            onConfirm={async (reason) => { const r = await api.post(`/tasks/${id}/cancel`, { reason }); onChanged(); onClose(); return r }} />
        </div>
      )}
    </Modal>
  )
}

// ====================================================================== daily logs

export function LogsTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/logs`)
  const [open, setOpen] = useState(null)
  return (
    <Loadable state={state}>
      {({ days, grace_days }) => (
        <Card padded={false} title="Daily logs" subtitle={`Logs can be submitted up to ${grace_days} days late; after that the day counts as missed.`}>
          {days.length === 0 ? <EmptyState icon={FileText} title="No log days yet" text="A log is due for every working day once the internship starts." /> : (
            <ul className="divide-y divide-slate-100">
              {days.map((d) => (
                <li key={d.date}>
                  <button type="button" onClick={() => setOpen(d)} className="flex w-full flex-wrap items-center gap-3 px-5 py-3 text-left hover:bg-slate-50">
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-slate-900">{fmtDate(d.date)}</p>
                      <p className="truncate text-xs text-slate-500">{d.log?.summary || (d.state === 'missed' ? 'No log submitted' : d.can_edit ? `Due by ${fmtDate(d.deadline)}` : '')}</p>
                    </div>
                    {d.log && <span className="text-xs text-slate-500">{d.log.total_hours}h</span>}
                    {d.log?.is_late && <Badge tone="amber">Late</Badge>}
                    {d.log?.auto_approved && <Badge>Auto-approved</Badge>}
                    <WsBadge status={d.log ? d.log.status : d.state} />
                    {d.can_edit && <Badge tone="blue"><Pencil className="h-3 w-3" />{d.log ? 'Edit' : 'Write'}</Badge>}
                  </button>
                </li>
              ))}
            </ul>
          )}
          <LogModal key={open?.date} day={open} onClose={() => setOpen(null)} onDone={() => { state.reload(); reloadWs() }} />
        </Card>
      )}
    </Loadable>
  )
}

function LogModal({ day, onClose, onDone }) {
  const { i } = useWs()
  const state = useApi(day ? `/internships/${i.id}/logs/${day.date}` : null)
  const [f, setF] = useState(null)
  const [comment, setComment] = useState('')
  const [busy, run] = useAction()
  const log = state.data?.log
  const tasks = useMemo(() => state.data?.tasks || [], [state.data])
  useEffect(() => {
    if (!state.data) return
    const l = state.data.log
    const draft = day?.can_edit && drafts.get(`log:${i.id}:${day.date}`)
    if (draft) { setF(draft); setComment(''); return }
    setF({
      entries: l?.entries?.length ? l.entries : tasks.slice(0, 3).map((t) => ({ task_id: t.id, description: '', hours: '' })).concat(tasks.length ? [] : [{ task_id: null, description: '', hours: '' }]),
      summary: l?.summary || '', blockers: l?.blockers || '', learnings: l?.learnings || '', plan_tomorrow: l?.plan_tomorrow || '',
    })
    setComment('')
  }, [state.data, tasks]) // eslint-disable-line react-hooks/exhaustive-deps
  const editable = day?.can_edit
  useEffect(() => { if (f && editable) drafts.set(`log:${i.id}:${day.date}`, f) }, [f, editable, i.id, day?.date])
  const total = (f?.entries || []).reduce((s, e) => s + (Number(e.hours) || 0), 0)
  const setE = (idx, k, v) => setF({ ...f, entries: f.entries.map((e, j) => (j === idx ? { ...e, [k]: v } : e)) })
  const save = (submit) => run(() => api.put(`/internships/${i.id}/logs/${day.date}`, { ...f, submit })).then((r) => { if (r) { drafts.clear(`log:${i.id}:${day.date}`); onDone(); onClose() } })
  const review = (decision) => run(() => api.post(`/logs/${log.id}/review`, { decision, comment })).then((r) => { if (r) { onDone(); onClose() } })
  return (
    <Modal open={!!day} onClose={onClose} size="lg" title={day && `Daily log · ${fmtDate(day.date)}`} subtitle={log && wsLabel(log.status)}
      footer={editable && f ? <><Button variant="secondary" loading={busy} onClick={() => save(false)}>Save draft</Button><Button icon={Send} loading={busy} onClick={() => save(true)}>Submit</Button></>
        : i.viewer === 'mentor' && log?.status === 'submitted' ? <><Button variant="secondary" loading={busy} onClick={() => review('return')}>Return</Button><Button variant="success" loading={busy} onClick={() => review('approve')}>Approve</Button></> : null}>
      {!f ? <div className="py-10 text-center text-sm text-slate-400">Loading…</div> : !editable && !log ? <EmptyState icon={FileText} title="No log for this day" /> : (
        <div className="space-y-4">
          {log?.review_comment && <Alert tone={log.status === 'returned' ? 'amber' : 'green'} title="Mentor comment">{log.review_comment}</Alert>}
          <div>
            <div className="mb-2 flex items-center justify-between"><p className="text-sm font-medium text-slate-700">Work entries</p><span className={cx('text-xs', total > 24 ? 'text-rose-600' : 'text-slate-500')}>{total}h total</span></div>
            <div className="space-y-2">
              {f.entries.map((e, idx) => (
                <div key={idx} className="flex flex-wrap gap-2">
                  <select disabled={!editable} className="h-10 w-48 rounded-lg border-0 text-sm ring-1 ring-inset ring-slate-300" value={e.task_id || ''} onChange={(ev) => setE(idx, 'task_id', ev.target.value ? Number(ev.target.value) : null)}>
                    <option value="">General work</option>{tasks.map((t) => <option key={t.id} value={t.id}>{t.title}</option>)}
                  </select>
                  <input disabled={!editable} className="h-10 min-w-[160px] flex-1 rounded-lg border-0 px-3 text-sm ring-1 ring-inset ring-slate-300" placeholder="What did you do?" value={e.description} onChange={(ev) => setE(idx, 'description', ev.target.value)} />
                  <input disabled={!editable} type="number" min="0" max="24" step="0.5" className="h-10 w-20 rounded-lg border-0 px-3 text-sm ring-1 ring-inset ring-slate-300" placeholder="h" value={e.hours} onChange={(ev) => setE(idx, 'hours', ev.target.value)} />
                  {editable && <button type="button" aria-label="Remove entry" className="rounded-lg px-2 text-slate-400 hover:text-rose-600" onClick={() => setF({ ...f, entries: f.entries.filter((_, j) => j !== idx) })}><X className="h-4 w-4" /></button>}
                </div>
              ))}
            </div>
            {editable && <Button size="sm" variant="ghost" icon={Plus} className="mt-2" onClick={() => setF({ ...f, entries: [...f.entries, { task_id: null, description: '', hours: '' }] })}>Add entry</Button>}
          </div>
          <Textarea label="Summary of the day" required rows={3} disabled={!editable} value={f.summary} onChange={(e) => setF({ ...f, summary: e.target.value })} />
          <div className="grid gap-4 sm:grid-cols-2">
            <Textarea label="Blockers" rows={2} disabled={!editable} value={f.blockers} onChange={(e) => setF({ ...f, blockers: e.target.value })} />
            <Textarea label="What I learned" rows={2} disabled={!editable} value={f.learnings} onChange={(e) => setF({ ...f, learnings: e.target.value })} />
          </div>
          <Textarea label="Plan for tomorrow" rows={2} disabled={!editable} value={f.plan_tomorrow} onChange={(e) => setF({ ...f, plan_tomorrow: e.target.value })} />
          {i.viewer === 'mentor' && log?.status === 'submitted' && <Textarea label="Comment (required to return)" rows={2} value={comment} onChange={(e) => setComment(e.target.value)} />}
          {f.blockers && !editable && <Alert tone="amber" icon={AlertTriangle} title="Blockers reported">{f.blockers}</Alert>}
        </div>
      )}
    </Modal>
  )
}
