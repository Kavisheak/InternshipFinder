import { useState } from 'react'
import { ClipboardCheck, Lock, MessageSquare, Plus } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate, fmtDateTime, todayStr } from '../../lib/format'
import { Alert, Badge, Button, Card, Checkbox, ConfirmDialog, EmptyState, Input, Loadable, Modal, Select, Textarea, cx, useAction } from '../ui'
import { RECOMMEND, Stars, WsBadge, useWs } from './shared'

// ====================================================================== feedback & notes

export function FeedbackTab() {
  const { i } = useWs()
  const state = useApi(`/internships/${i.id}/feedback`)
  const [open, setOpen] = useState(false)
  const canWrite = ['mentor', 'company'].includes(i.viewer)
  return (
    <Loadable state={state}>
      {({ notes }) => (
        <Card padded={false} title="Feedback & notes" subtitle={i.viewer === 'student' ? 'Weekly feedback and meeting notes your mentor shared with you.' : 'Private notes are never shown to the intern.'}
          actions={canWrite && <Button icon={Plus} onClick={() => setOpen(true)}>Add</Button>}>
          {notes.length === 0 ? <EmptyState icon={MessageSquare} title="No feedback yet" /> : (
            <ul className="divide-y divide-slate-100">
              {notes.map((n) => (
                <li key={n.id} className="px-5 py-4">
                  <div className="flex flex-wrap items-center gap-2">
                    <p className="text-sm font-semibold text-slate-900">
                      {n.kind === 'weekly' ? `Weekly feedback · week of ${fmtDate(n.week_start)}` : n.kind === 'meeting' ? `Meeting · ${fmtDate(n.meeting_date)}` : 'Private note'}
                    </p>
                    {n.kind === 'note' && <Badge tone="gray"><Lock className="h-3 w-3" />Private</Badge>}
                    {n.kind !== 'note' && !n.shared && <Badge tone="amber">Not shared</Badge>}
                    <span className="ml-auto text-xs text-slate-400">{n.author} · {fmtDateTime(n.created_at)}</span>
                  </div>
                  <dl className="mt-2 grid gap-3 text-sm sm:grid-cols-3">
                    {[['Strengths', n.strengths], ['To improve', n.improvements], ['Goals', n.goals]].filter(([, v]) => v).map(([k, v]) => (
                      <div key={k}><dt className="text-xs font-medium text-slate-500">{k}</dt><dd className="whitespace-pre-line text-slate-700">{v}</dd></div>
                    ))}
                  </dl>
                  {n.notes && <p className="mt-2 whitespace-pre-line text-sm text-slate-700">{n.notes}</p>}
                  {n.action_items && <p className="mt-2 text-sm text-slate-700"><span className="font-medium">Action items:</span> {n.action_items}</p>}
                </li>
              ))}
            </ul>
          )}
          <FeedbackModal open={open} onClose={() => setOpen(false)} onDone={state.reload} />
        </Card>
      )}
    </Loadable>
  )
}

function FeedbackModal({ open, onClose, onDone }) {
  const { i } = useWs()
  const [f, setF] = useState({ kind: i.viewer === 'mentor' ? 'weekly' : 'note', week_start: todayStr(), meeting_date: todayStr(), strengths: '', improvements: '', goals: '', notes: '', action_items: '', shared: true })
  const [busy, run] = useAction()
  const set = (k) => (e) => setF({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })
  return (
    <Modal open={open} onClose={onClose} size="lg" title="Add feedback"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/feedback`, f)).then((r) => { if (r) { onDone(); onClose() } })}>Save</Button></>}>
      <div className="space-y-4">
        <Select label="Type" value={f.kind} onChange={set('kind')}>
          {i.viewer === 'mentor' && <option value="weekly">Weekly feedback</option>}
          {i.viewer === 'mentor' && <option value="meeting">One-to-one meeting notes</option>}
          <option value="note">Private note (not shown to the intern)</option>
        </Select>
        {f.kind === 'weekly' && (
          <>
            <Input type="date" label="Any day in the week" value={f.week_start} onChange={set('week_start')} />
            <Textarea label="Strengths" rows={2} value={f.strengths} onChange={set('strengths')} />
            <Textarea label="Areas to improve" rows={2} value={f.improvements} onChange={set('improvements')} />
            <Textarea label="Goals for next week" rows={2} value={f.goals} onChange={set('goals')} />
          </>
        )}
        {f.kind === 'meeting' && <Input type="date" label="Meeting date" value={f.meeting_date} onChange={set('meeting_date')} />}
        {f.kind !== 'weekly' && <Textarea label="Notes" required rows={4} value={f.notes} onChange={set('notes')} />}
        {f.kind === 'meeting' && <Textarea label="Action items" rows={2} value={f.action_items} onChange={set('action_items')} />}
        {f.kind !== 'note' && <Checkbox label="Share with the intern" checked={f.shared} onChange={set('shared')} />}
      </div>
    </Modal>
  )
}

// ====================================================================== evaluations

const EVAL_LABEL = { mentor_mid: 'Mentor mid-term evaluation', mentor_final: 'Mentor final evaluation', self_mid: 'Mid-term self-assessment', self_final: 'Final self-assessment' }

export function EvaluationsTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/evaluations`)
  const [edit, setEdit] = useState(null)
  const [decide, setDecide] = useState(null)
  const after = () => { state.reload(); reloadWs() }
  const types = i.viewer === 'student' ? ['self_mid', 'mentor_mid', 'self_final', 'mentor_final'] : ['mentor_mid', 'self_mid', 'mentor_final', 'self_final']
  return (
    <Loadable state={state}>
      {(d) => (
        <div className="space-y-6">
          {d.score && (
            <Card title="Final score (so far)" subtitle={d.score.complete ? 'All parts are in.' : 'Some parts are still missing.'}>
              <div className="flex flex-wrap items-center gap-6">
                <div><p className="text-4xl font-bold text-slate-900">{d.score.score}</p><p className="text-sm font-medium text-brand-700">{d.score.grade}</p></div>
                <div className="grid flex-1 gap-2 sm:grid-cols-3">
                  {d.score.parts.map((p) => (
                    <div key={p.label} className="rounded-lg bg-slate-50 p-3 text-sm"><p className="text-xs text-slate-500">{p.label} ({p.weight}%)</p><p className="font-medium text-slate-800">{p.value}</p><p className="text-xs text-slate-500">{p.points} pts</p></div>
                  ))}
                </div>
              </div>
            </Card>
          )}
          <div className="grid gap-4 md:grid-cols-2">
            {types.map((type) => {
              const e = d.evaluations[type]
              const mentor = type.startsWith('mentor')
              const win = d.windows[type.endsWith('mid') ? 'mid' : 'final']
              const mine = (mentor && i.viewer === 'mentor') || (!mentor && i.viewer === 'student')
              const canEdit = mine && win.open && (!e || ['draft', 'returned'].includes(e.status)) && ['active', 'extended', 'on_hold', 'pending_completion'].includes(i.status)
              return (
                <Card key={type} title={EVAL_LABEL[type]} actions={e && <WsBadge status={e.status} />}>
                  {e && e.status !== 'draft' ? (
                    <div className="space-y-3">
                      <div className="flex items-center gap-3"><Stars value={Math.round(e.average)} size="sm" /><span className="text-sm font-medium text-slate-800">{e.average} / 5</span>{e.recommendation && <Badge tone="indigo">{RECOMMEND[e.recommendation]}</Badge>}</div>
                      {e.hr_comment && <Alert tone={e.status === 'returned' ? 'amber' : 'blue'} title="HR comment">{e.hr_comment}</Alert>}
                      <Button size="sm" variant="secondary" onClick={() => setEdit({ type, e, readOnly: !canEdit })}>{canEdit ? 'Revise' : 'View'}</Button>
                      {e.status === 'submitted' && mentor && ['company', 'admin'].includes(i.viewer) && (
                        <div className="flex gap-2 border-t border-slate-100 pt-3">
                          <Button size="sm" variant="success" onClick={() => setDecide({ e, d: 'approve' })}>Approve & release</Button>
                          <Button size="sm" variant="secondary" onClick={() => setDecide({ e, d: 'return' })}>Return to mentor</Button>
                        </div>
                      )}
                    </div>
                  ) : canEdit ? (
                    <div className="space-y-3"><p className="text-sm text-slate-600">{e ? 'Draft saved.' : 'Open now.'}</p><Button size="sm" icon={ClipboardCheck} onClick={() => setEdit({ type, e })}>{e ? 'Continue' : 'Start'}</Button></div>
                  ) : (
                    <p className="text-sm text-slate-500">{!win.open ? `Opens ${fmtDate(win.opens)}.` : mentor && i.viewer === 'student' ? 'Visible once your mentor submits it and HR approves it.' : 'Not submitted yet.'}</p>
                  )}
                </Card>
              )
            })}
          </div>
          <EvalModal ctx={edit} criteria={d.criteria} prefill={d.prefill} onClose={() => setEdit(null)} onDone={after} />
          <ConfirmDialog open={!!decide} onClose={() => setDecide(null)} title={decide?.d === 'approve' ? 'Approve evaluation' : 'Return evaluation'}
            message={decide?.d === 'approve' ? 'The intern will be able to see this evaluation.' : 'The mentor can revise and resubmit it.'}
            confirmLabel={decide?.d === 'approve' ? 'Approve' : 'Return'} reason reasonLabel="Comment" requireReason={decide?.d === 'return'}
            onConfirm={async (comment) => { const r = await api.post(`/evaluations/${decide.e.id}/decide`, { decision: decide.d, comment }); after(); return r }} />
        </div>
      )}
    </Loadable>
  )
}

function EvalModal({ ctx, criteria, prefill, onClose, onDone }) {
  const { i } = useWs()
  const [busy, run] = useAction()
  const e = ctx?.e
  const mentor = ctx?.type.startsWith('mentor')
  const init = () => ({
    scores: criteria.map((c) => ({ criterion: c, score: e?.scores?.find((s) => s.criterion === c)?.score ?? null, comment: e?.scores?.find((s) => s.criterion === c)?.comment ?? '' })),
    overall_comment: e?.overall_comment || '', recommendation: e?.recommendation || '',
  })
  const [f, setF] = useState(init)
  const [key, setKey] = useState(null)
  if (ctx && key !== ctx.type + (e?.id || '')) { setKey(ctx.type + (e?.id || '')); setF(init()) }
  const ro = ctx?.readOnly
  const setS = (idx, k, v) => setF({ ...f, scores: f.scores.map((s, j) => (j === idx ? { ...s, [k]: v } : s)) })
  const save = (submit) => run(() => api.put(`/internships/${i.id}/evaluations/${ctx.type}`, { ...f, submit, _version: e?.version })).then((r) => { if (r) { onDone(); onClose() } })
  return (
    <Modal open={!!ctx} onClose={onClose} size="xl" title={ctx && EVAL_LABEL[ctx.type]} subtitle={ro ? 'Read only' : 'Score each criterion from 1 (poor) to 5 (excellent).'}
      footer={!ro && <><Button variant="secondary" loading={busy} onClick={() => save(false)}>Save draft</Button><Button loading={busy} onClick={() => save(true)}>Submit</Button></>}>
      {ctx && (
        <div className="space-y-5">
          {mentor && prefill && (
            <div className="grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-3 text-xs text-slate-600 sm:grid-cols-5">
              <span>Attendance <b className="block text-sm text-slate-800">{prefill.attendance_percent}%</b></span>
              <span>Tasks on time <b className="block text-sm text-slate-800">{prefill.tasks_on_time_percent}%</b></span>
              <span>Avg. task rating <b className="block text-sm text-slate-800">{prefill.avg_task_rating ?? '—'}</b></span>
              <span>Daily logs <b className="block text-sm text-slate-800">{prefill.log_percent}%</b></span>
              <span>Revisions <b className="block text-sm text-slate-800">{prefill.task_revisions}</b></span>
            </div>
          )}
          <ul className="divide-y divide-slate-100">
            {f.scores.map((s, idx) => (
              <li key={s.criterion} className="grid gap-2 py-3 sm:grid-cols-[180px_auto_1fr] sm:items-center">
                <p className="text-sm font-medium text-slate-800">{s.criterion}</p>
                <Stars value={s.score} onChange={ro ? undefined : (v) => setS(idx, 'score', v)} />
                <input disabled={ro} className={cx('h-9 rounded-lg border-0 px-3 text-sm ring-1 ring-inset ring-slate-300', ro && 'bg-slate-50')} placeholder={mentor ? 'Comment (required)' : 'Comment (optional)'} value={s.comment} onChange={(ev) => setS(idx, 'comment', ev.target.value)} />
              </li>
            ))}
          </ul>
          <Textarea label="Overall comment" rows={3} disabled={ro} value={f.overall_comment} onChange={(ev) => setF({ ...f, overall_comment: ev.target.value })} />
          {mentor && (
            <Select label="Recommendation" required disabled={ro} value={f.recommendation} onChange={(ev) => setF({ ...f, recommendation: ev.target.value })}>
              <option value="">Choose…</option>{Object.entries(RECOMMEND).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </Select>
          )}
          {!ro && <p className="text-xs text-slate-500">Once submitted, an evaluation is locked{mentor ? ' until HR returns it' : ''}.</p>}
        </div>
      )}
    </Modal>
  )
}
