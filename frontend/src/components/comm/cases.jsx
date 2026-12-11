import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { AlertOctagon, ChevronRight, Flag, Gavel, ShieldAlert } from 'lucide-react'
import { api } from '../../lib/api'
import { fmtDate, fmtRelative, todayStr } from '../../lib/format'
import { Alert, Badge, Button, EmptyState, Input, Modal, Select, Textarea, cx, useAction } from '../ui'
import { CASE_STATUS, OUTCOME_TONE, caseLink } from './caseMeta'

export function CaseBadge({ status }) {
  const [label, tone] = CASE_STATUS[status] || [status, 'gray']
  return <Badge tone={tone}>{label}</Badge>
}

/** Compact list of cases (used in the workspace tab and "My reports"). */
export function CaseList({ cases, role, empty }) {
  if (!cases.length) return empty || <EmptyState icon={Gavel} title="Nothing here" text="No disputes or reports." />
  return (
    <ul className="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
      {cases.map((c) => (
        <li key={c.id}>
          <Link to={caseLink(role, c)} className="flex items-center gap-4 px-5 py-4 hover:bg-slate-50">
            <div className={cx('flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', c.kind === 'dispute' ? 'bg-violet-50 text-violet-600' : 'bg-rose-50 text-rose-600')}>
              {c.kind === 'dispute' ? <Gavel className="h-5 w-5" /> : <ShieldAlert className="h-5 w-5" />}
            </div>
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-medium text-slate-900">{c.title}</p>
              <p className="truncate text-xs text-slate-500">
                {c.kind === 'dispute' ? 'Dispute' : 'Confidential report'} · {c.category_label} · raised {fmtRelative(c.created_at)}
                {c.status === 'open' && c.respond_by && ` · HR responds by ${fmtDate(c.respond_by)}`}
              </p>
            </div>
            {c.overdue && <Badge tone="red">Overdue</Badge>}
            {c.outcome && <Badge tone={OUTCOME_TONE[c.outcome]}>{c.outcome_label}</Badge>}
            <CaseBadge status={c.status} />
            <ChevronRight className="h-4 w-4 text-slate-300" />
          </Link>
        </li>
      ))}
    </ul>
  )
}

/** Intern raises a dispute about an evaluation, an attendance day or a termination. */
export function DisputeModal({ open, onClose, internshipId, disputable, windowDays, onDone, initial }) {
  const [form, setForm] = useState({})
  const [file, setFile] = useState(null)
  const [busy, run] = useAction()
  useEffect(() => {
    if (open) {
      setForm({ category: initial?.category || (disputable.evaluations.length ? 'evaluation' : 'attendance'), evaluation_id: disputable.evaluations[0]?.id || '', subject_date: initial?.subject_date || '', description: '' })
      setFile(null)
    }
  }, [open, disputable, initial])
  const set = (k) => (e) => setForm((f) => ({ ...f, [k]: e.target.value }))
  const submit = async () => {
    const fd = new FormData()
    Object.entries(form).forEach(([k, v]) => v !== '' && v !== null && fd.append(k, v))
    if (file) fd.append('file', file)
    const r = await run(() => api.post(`/internships/${internshipId}/disputes`, fd))
    if (r) { onClose(); onDone?.(r) }
  }
  const noEval = form.category === 'evaluation' && !disputable.evaluations.length
  const noTerm = form.category === 'termination' && !disputable.termination
  return (
    <Modal open={open} onClose={onClose} title="Raise a dispute" subtitle={`HR must respond within the set number of working days, or it goes to the admin. Evaluations and terminations can be disputed within ${windowDays} days.`}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button onClick={submit} loading={busy} disabled={noEval || noTerm}>Send dispute</Button></>}>
      <div className="space-y-4">
        <Select label="What are you disputing?" required value={form.category || ''} onChange={set('category')}>
          <option value="evaluation">A mentor evaluation</option>
          <option value="attendance">An attendance record</option>
          <option value="termination">My termination</option>
        </Select>
        {form.category === 'evaluation' && (noEval
          ? <Alert tone="amber">No released evaluation can be disputed right now (the {windowDays}-day window has passed or nothing is released yet).</Alert>
          : <Select label="Evaluation" required value={form.evaluation_id} onChange={set('evaluation_id')}>
              {disputable.evaluations.map((e) => <option key={e.id} value={e.id}>{e.label} (until {fmtDate(e.until)})</option>)}
            </Select>)}
        {form.category === 'attendance' && <Input type="date" label="Day" required min={disputable.attendance_from} max={todayStr()} value={form.subject_date} onChange={set('subject_date')} />}
        {noTerm && <Alert tone="amber">Only a termination within the last {windowDays} days can be disputed.</Alert>}
        <Textarea label="What happened, and what outcome do you want?" required rows={5} value={form.description} onChange={set('description')} hint="At least 20 characters. Be specific: dates, people, evidence." />
        <Input type="file" label="Evidence (optional)" accept=".pdf,.docx,.jpg,.jpeg,.png,.webp" onChange={(e) => setFile(e.target.files?.[0] || null)} />
      </div>
    </Modal>
  )
}

/** Confidential problem report: about an internship (from the workspace) or a posting. */
export function ReportProblemModal({ open, onClose, internshipId, postingId, categories, title = 'Report a problem', onDone }) {
  const [form, setForm] = useState({})
  const [file, setFile] = useState(null)
  const [busy, run] = useAction()
  useEffect(() => {
    if (open) { setForm({ category: categories[0]?.value || 'other', description: '', title: '' }); setFile(null) }
  }, [open, categories])
  const set = (k) => (e) => setForm((f) => ({ ...f, [k]: e.target.value }))
  const submit = async () => {
    const fd = new FormData()
    Object.entries(form).forEach(([k, v]) => v && fd.append(k, v))
    if (internshipId) fd.append('internship_id', internshipId)
    if (postingId) fd.append('posting_id', postingId)
    if (file) fd.append('file', file)
    const r = await run(() => api.post('/cases', fd))
    if (r) { onClose(); onDone?.(r) }
  }
  return (
    <Modal open={open} onClose={onClose} title={title}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button variant="danger" icon={Flag} onClick={submit} loading={busy}>Send report</Button></>}>
      <div className="space-y-4">
        <Alert tone="blue" icon={AlertOctagon} title="Confidential">Only you and the InternFinder admin team can see this report. If anyone is in immediate danger, contact local emergency services first.</Alert>
        <Select label="Type of problem" required value={form.category || ''} onChange={set('category')}>
          {categories.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
        </Select>
        {!internshipId && !postingId && <Input label="Subject" required value={form.title} onChange={set('title')} />}
        <Textarea label="Describe what happened" required rows={5} value={form.description} onChange={set('description')} hint="At least 20 characters." />
        <Input type="file" label="Evidence (optional)" accept=".pdf,.docx,.jpg,.jpeg,.png,.webp" onChange={(e) => setFile(e.target.files?.[0] || null)} />
      </div>
    </Modal>
  )
}
