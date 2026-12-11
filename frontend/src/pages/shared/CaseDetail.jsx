import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { ArrowLeft, ArrowUpRight, CheckCircle2, Gavel, MessageSquare, Paperclip, Undo2 } from 'lucide-react'
import { api, fileUrl, useApi } from '../../lib/api'
import { fmtDate, fmtDateTime, statusLabel } from '../../lib/format'
import { useAuth } from '../../context/AuthContext'
import { Alert, Avatar, Badge, Button, Card, Checkbox, ConfirmDialog, DefinitionList, Input, Loadable, Modal, Select, Textarea, cx, useAction } from '../../components/ui'
import { CaseBadge } from '../../components/comm/cases'
import { OUTCOME_TONE } from '../../components/comm/caseMeta'
import { RECOMMEND } from '../../components/internship/shared'

const ROLE = { student: 'Intern', mentor: 'Mentor', company: 'HR', admin: 'Admin', system: 'System' }

function ResolveModal({ open, onClose, c, outcomes, onDone }) {
  const [form, setForm] = useState({ outcome: '', decision: '', reopen_evaluation: false })
  const [busy, run] = useAction()
  const submit = async () => {
    const r = await run(() => api.post(`/cases/${c.id}/resolve`, form))
    if (r) { onClose(); onDone() }
  }
  const final = c.viewer === 'admin'
  return (
    <Modal open={open} onClose={onClose} title={c.kind === 'dispute' ? 'Decide this dispute' : 'Close this report'}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button variant="success" icon={CheckCircle2} onClick={submit} loading={busy}>Record decision</Button></>}>
      <div className="space-y-4">
        {final && c.kind === 'dispute' && <Alert tone="amber" title="This decision is final">It is logged on the internship record and cannot be appealed.</Alert>}
        {!final && <Alert tone="blue">The intern can appeal your decision to the admin within the dispute window.</Alert>}
        <Select label="Outcome" required value={form.outcome} onChange={(e) => setForm({ ...form, outcome: e.target.value })}>
          <option value="">Choose…</option>
          {outcomes.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
        </Select>
        <Textarea label="Decision and reasons" required rows={5} value={form.decision} onChange={(e) => setForm({ ...form, decision: e.target.value })} hint="Shared with everyone on the case." />
        {c.can_reopen_evaluation && form.outcome && form.outcome !== 'rejected' && (
          <Checkbox label="Return the evaluation to the mentor for revision" hint="The released evaluation goes back to the mentor, who edits and resubmits it for HR approval."
            checked={form.reopen_evaluation} onChange={(e) => setForm({ ...form, reopen_evaluation: e.target.checked })} />
        )}
        {c.kind === 'issue' && <p className="text-xs text-slate-500">Need to act on the placement? Open the internship and use Hold, End early or Terminate from its Completion tab; take down a posting from Posting moderation.</p>}
      </div>
    </Modal>
  )
}

/** One dispute or problem report: details, the timeline, comments and the available actions. */
export default function CaseDetail({ back }) {
  const { id } = useParams()
  const { user } = useAuth()
  const state = useApi(`/cases/${id}`)
  const [comment, setComment] = useState('')
  const [file, setFile] = useState(null)
  const [resolve, setResolve] = useState(false)
  const [escalate, setEscalate] = useState(false)
  const [withdraw, setWithdraw] = useState(false)
  const [busy, run] = useAction()

  const post = async (e) => {
    e.preventDefault()
    const fd = new FormData()
    fd.append('body', comment)
    if (file) fd.append('file', file)
    const r = await run(() => api.post(`/cases/${id}/comment`, fd))
    if (r) { setComment(''); setFile(null); state.reload() }
  }

  const workspace = (c) => {
    if (!c.internship_id) return null
    if (user.role === 'admin') return `/admin/internships/${c.internship_id}`
    if (user.role === 'company') return `/company/interns/${c.internship_id}`
    if (user.role === 'mentor') return `/mentor/interns/${c.internship_id}`
    return '/student/internship'
  }

  return (
    <Loadable state={state}>
      {(d) => {
        const c = d.case
        const ws = workspace(c)
        return (
          <>
            <Link to={back.to} className="mb-3 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-brand-700"><ArrowLeft className="h-4 w-4" />{back.label}</Link>
            <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
              <div>
                <div className="mb-1 flex flex-wrap items-center gap-2">
                  <Badge tone={c.kind === 'dispute' ? 'violet' : 'red'}>{c.kind === 'dispute' ? 'Dispute' : 'Confidential report'}</Badge>
                  <Badge>{c.category_label}</Badge>
                  <CaseBadge status={c.status} />
                  {c.overdue && <Badge tone="red">Response overdue</Badge>}
                </div>
                <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{c.title}</h1>
                <p className="text-sm text-slate-500">Raised by {c.raised_by} ({ROLE[c.raised_role]}) on {fmtDateTime(c.created_at)}</p>
              </div>
              <div className="flex flex-wrap gap-2">
                {c.can_resolve && <Button variant="success" icon={Gavel} onClick={() => setResolve(true)}>{c.viewer === 'admin' ? 'Decide (final)' : 'Decide'}</Button>}
                {c.can_escalate && <Button variant="secondary" icon={ArrowUpRight} onClick={() => setEscalate(true)}>{c.is_appeal ? 'Appeal to the admin' : 'Escalate to the admin'}</Button>}
                {c.can_withdraw && <Button variant="ghost" icon={Undo2} onClick={() => setWithdraw(true)}>Withdraw</Button>}
              </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-3">
              <div className="space-y-6 lg:col-span-2">
                {c.outcome && (
                  <Alert tone={OUTCOME_TONE[c.outcome] === 'red' ? 'red' : OUTCOME_TONE[c.outcome] === 'gray' ? 'blue' : 'green'} icon={Gavel}
                    title={`${c.outcome_label} · decided by ${c.resolved_role === 'admin' ? 'the admin (final)' : 'HR'} on ${fmtDate(c.resolved_at)}`}>
                    <p className="whitespace-pre-wrap">{c.decision}</p>
                    {c.is_appeal && <p className="mt-2 text-xs">You can appeal this decision to the admin within the dispute window.</p>}
                  </Alert>
                )}
                <Card title="Details">
                  <p className="whitespace-pre-wrap text-sm text-slate-700">{c.description}</p>
                  {c.file && <a href={fileUrl(c.file)} target="_blank" rel="noreferrer" className="mt-3 inline-flex items-center gap-1.5 text-sm text-brand-700 hover:underline"><Paperclip className="h-4 w-4" />Attached evidence</a>}
                  {c.evaluation && (
                    <div className="mt-4 rounded-lg border border-slate-200 p-4">
                      <p className="mb-2 text-sm font-medium text-slate-900">Disputed evaluation: {c.evaluation.type === 'mentor_mid' ? 'mid-term' : 'final'} · average {c.evaluation.average ?? '—'} / 5 · {RECOMMEND[c.evaluation.recommendation] || '—'} · {statusLabel(c.evaluation.status)}</p>
                      <ul className="grid gap-1 text-sm text-slate-600 sm:grid-cols-2">
                        {c.evaluation.scores.map((s) => <li key={s.criterion} className="flex justify-between gap-2"><span>{s.criterion}</span><span className="font-medium">{s.score ?? '—'}</span></li>)}
                      </ul>
                    </div>
                  )}
                  {c.attendance && (
                    <div className="mt-4 rounded-lg border border-slate-200 p-4 text-sm text-slate-700">
                      Recorded attendance on <b>{fmtDate(c.attendance.date)}</b>: <b>{statusLabel(c.attendance.status)}</b>
                      {c.attendance.check_in_at && ` · in ${fmtDateTime(c.attendance.check_in_at)}`}{c.attendance.note && ` · “${c.attendance.note}”`}
                    </div>
                  )}
                </Card>

                <Card title="Timeline" bodyClassName="p-0">
                  <ul className="divide-y divide-slate-100">
                    {d.events.map((e) => (
                      <li key={e.id} className={cx('flex gap-3 px-5 py-4', e.type === 'status' && 'bg-slate-50/60')}>
                        {e.type === 'status' ? <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-200 text-slate-600"><Gavel className="h-4 w-4" /></div> : <Avatar name={e.by} size="sm" />}
                        <div className="min-w-0 flex-1">
                          <p className="text-xs text-slate-500"><span className="font-medium text-slate-800">{e.by}</span> · {ROLE[e.role] || e.role} · {fmtDateTime(e.created_at)}</p>
                          <p className={cx('mt-0.5 whitespace-pre-wrap text-sm', e.type === 'status' ? 'text-slate-600' : 'text-slate-800')}>{e.body}</p>
                          {e.file && <a href={fileUrl(e.file.id)} target="_blank" rel="noreferrer" className="mt-1 inline-flex items-center gap-1 text-xs text-brand-700 hover:underline"><Paperclip className="h-3.5 w-3.5" />{e.file.name}</a>}
                        </div>
                      </li>
                    ))}
                  </ul>
                  {c.can_comment ? (
                    <form onSubmit={post} className="space-y-3 border-t border-slate-100 p-5">
                      <Textarea label="Add a comment" rows={3} value={comment} onChange={(e) => setComment(e.target.value)} />
                      <div className="flex flex-wrap items-end justify-between gap-3">
                        <Input type="file" label="Attachment (optional)" accept=".pdf,.docx,.jpg,.jpeg,.png,.webp" onChange={(e) => setFile(e.target.files?.[0] || null)} className="max-w-xs" />
                        <Button type="submit" icon={MessageSquare} loading={busy} disabled={!comment.trim()}>Post comment</Button>
                      </div>
                    </form>
                  ) : <p className="border-t border-slate-100 p-4 text-center text-sm text-slate-500">This case is closed.</p>}
                </Card>
              </div>

              <Card title="Summary">
                <DefinitionList cols={1} items={[
                  ['Status', <CaseBadge status={c.status} />],
                  ['Handled by', c.handler === 'admin' ? 'InternFinder admin' : `${c.company_name || 'Company'} HR`],
                  c.respond_by && c.handler === 'company' && ['HR responds by', fmtDate(c.respond_by)],
                  c.internship_title && ['Internship', ws ? <Link to={ws} className="text-brand-700 hover:underline">{c.internship_title}</Link> : c.internship_title],
                  c.student_name && ['Intern', c.student_name],
                  c.company_name && ['Company', c.company_name],
                  c.posting_title && ['Posting', c.posting_title],
                  c.subject_date && ['Day', fmtDate(c.subject_date)],
                  c.escalated_at && ['Escalated', `${fmtDate(c.escalated_at)}${c.escalation_reason ? ` — ${c.escalation_reason}` : ''}`],
                ].filter(Boolean)} />
              </Card>
            </div>

            <ResolveModal key={resolve ? 'open' : 'closed'} open={resolve} onClose={() => setResolve(false)} c={c} outcomes={d.outcomes} onDone={state.reload} />
            <ConfirmDialog open={escalate} onClose={() => setEscalate(false)} title={c.is_appeal ? 'Appeal to the admin?' : 'Escalate to the admin?'}
              message={c.is_appeal ? 'The admin reviews the dispute and HR’s decision. Their decision is final.' : 'The admin takes over this dispute and decides it.'}
              requireReason reasonLabel={c.is_appeal ? 'Why do you disagree with HR’s decision?' : 'Why are you escalating?'} confirmLabel={c.is_appeal ? 'Send appeal' : 'Escalate'}
              onConfirm={async (reason) => { const r = await api.post(`/cases/${c.id}/escalate`, { reason }); state.reload(); return r }} />
            <ConfirmDialog open={withdraw} onClose={() => setWithdraw(false)} title="Withdraw this case?" message="It will be closed and no decision will be made." tone="danger" confirmLabel="Withdraw"
              onConfirm={async () => { const r = await api.post(`/cases/${c.id}/withdraw`); state.reload(); return r }} />
          </>
        )
      }}
    </Loadable>
  )
}
