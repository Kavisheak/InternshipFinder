/* eslint-disable react-refresh/only-export-components */
import { useEffect, useState } from 'react'
import QRCode from 'qrcode'
import { Award, CheckCircle2, Circle, FileText, GraduationCap, Inbox, Printer, Plus, RotateCcw, ShieldX, Upload } from 'lucide-react'
import { api, fileUrl, useApi } from '../../lib/api'
import { fmtDate, fmtDateTime, todayStr } from '../../lib/format'
import { Alert, Badge, Button, Card, Checkbox, ConfirmDialog, EmptyState, Input, Loadable, Modal, Select, Textarea, cx, useAction } from '../ui'
import { Stars, WsBadge, toForm, useWs } from './shared'

// ====================================================================== final report & survey

export function ReportTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/report`)
  const [busy, run] = useAction()
  const [f, setF] = useState({ file: null, presentation: null, notes: '' })
  const [rev, setRev] = useState({ rating: 0, comment: '' })
  const [sv, setSv] = useState({ company_rating: 0, mentor_rating: 0, learning_rating: 0, would_recommend: true, comments: '' })
  const after = () => { state.reload(); reloadWs() }
  return (
    <Loadable state={state}>
      {({ window: win, can_upload, report: r, survey }) => (
        <div className="grid gap-6 lg:grid-cols-2">
          <Card title="Final report" actions={r && <WsBadge status={r.status} />}>
            {!win.open && !r && <p className="text-sm text-slate-500">The final report opens on {fmtDate(win.opens)} (the last 10 working days).</p>}
            {r && (
              <div className="space-y-2 text-sm">
                <a href={fileUrl(r.file.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 link"><FileText className="h-4 w-4" />{r.file.name}</a>
                {r.presentation && <a href={fileUrl(r.presentation.id)} target="_blank" rel="noreferrer" className="flex items-center gap-2 link"><FileText className="h-4 w-4" />{r.presentation.name}</a>}
                <p className="text-xs text-slate-500">Submitted {fmtDateTime(r.submitted_at)}</p>
                {r.notes && <p className="text-slate-700">{r.notes}</p>}
                {r.rating && <div className="flex items-center gap-2"><Stars value={r.rating} size="sm" /><span className="text-slate-600">by {r.reviewer}</span></div>}
                {r.review_comment && <Alert tone={r.status === 'returned' ? 'amber' : 'green'} title="Mentor comment">{r.review_comment}</Alert>}
              </div>
            )}
            {can_upload && (
              <div className="mt-4 space-y-3 border-t border-slate-100 pt-4">
                <Input type="file" label={r ? 'Upload a new version' : 'Report (PDF or Word)'} required accept=".pdf,.doc,.docx" onChange={(e) => setF({ ...f, file: e.target.files[0] || null })} />
                <Input type="file" label="Presentation (optional)" onChange={(e) => setF({ ...f, presentation: e.target.files[0] || null })} />
                <Textarea label="Notes for your mentor" rows={2} value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} />
                <Button icon={Upload} loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/report`, toForm(f))).then((x) => x && after())}>Upload report</Button>
              </div>
            )}
            {i.viewer === 'mentor' && r?.status === 'submitted' && (
              <div className="mt-4 space-y-3 border-t border-slate-100 pt-4">
                <Stars value={rev.rating} onChange={(rating) => setRev({ ...rev, rating })} />
                <Textarea label="Comment" rows={3} value={rev.comment} onChange={(e) => setRev({ ...rev, comment: e.target.value })} />
                <div className="flex gap-2">
                  <Button variant="success" loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/report/review`, { decision: 'approve', ...rev })).then((x) => x && after())}>Approve</Button>
                  <Button variant="secondary" loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/report/review`, { decision: 'return', ...rev })).then((x) => x && after())}>Return</Button>
                </div>
              </div>
            )}
          </Card>
          <Card title="Feedback survey" subtitle={i.viewer === 'student' ? 'Tell us about your internship. Your mentor does not see your answers.' : undefined}>
            {survey ? (
              survey.company_rating ? (
                <div className="space-y-2 text-sm">
                  {[['Company', survey.company_rating], ['Mentor', survey.mentor_rating], ['Learning', survey.learning_rating]].map(([k, v]) => <div key={k} className="flex items-center justify-between"><span className="text-slate-600">{k}</span><Stars value={v} size="sm" /></div>)}
                  <p className="text-slate-600">Would recommend: <b>{survey.would_recommend ? 'Yes' : 'No'}</b></p>
                  {survey.comments && <p className="text-slate-700">“{survey.comments}”</p>}
                </div>
              ) : <p className="flex items-center gap-2 text-sm text-emerald-700"><CheckCircle2 className="h-4 w-4" />Submitted</p>
            ) : i.viewer === 'student' && win.open && ['active', 'extended', 'pending_completion'].includes(i.status) ? (
              <div className="space-y-3">
                {[['company_rating', 'The company'], ['mentor_rating', 'My mentor'], ['learning_rating', 'What I learned']].map(([k, l]) => (
                  <div key={k} className="flex items-center justify-between"><span className="text-sm text-slate-700">{l}</span><Stars value={sv[k]} onChange={(v) => setSv({ ...sv, [k]: v })} /></div>
                ))}
                <Checkbox label="I would recommend this internship to other students" checked={sv.would_recommend} onChange={(e) => setSv({ ...sv, would_recommend: e.target.checked })} />
                <Textarea label="Comments" rows={3} value={sv.comments} onChange={(e) => setSv({ ...sv, comments: e.target.value })} />
                <Button loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/survey`, sv)).then((x) => x && after())}>Submit survey</Button>
              </div>
            ) : <p className="text-sm text-slate-500">{win.open ? 'Not submitted yet.' : `Opens on ${fmtDate(win.opens)}.`}</p>}
          </Card>
        </div>
      )}
    </Loadable>
  )
}

// ====================================================================== requests

const REQ_TYPES = {
  student: [['extension', 'Extend my internship'], ['resignation', 'Resign'], ['attendance_correction', 'Correct my attendance'], ['document', 'Request a document'], ['cancellation', 'Cancel before the start']],
  mentor: [['recommend_completion', 'Recommend completion'], ['recommend_extension', 'Recommend extension'], ['recommend_termination', 'Recommend termination']],
}
const DOCS = { stipend_letter: 'Stipend letter', reference_letter: 'Reference letter', experience_letter: 'Experience letter' }

export function RequestsTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/requests`)
  const [open, setOpen] = useState(false)
  const [decide, setDecide] = useState(null)
  const [busy, run] = useAction()
  const after = () => { state.reload(); reloadWs() }
  // Which requests make sense at this stage (the server checks the same rules).
  const beforeStart = ['awaiting_mentor', 'onboarding'].includes(i.status)
  const stageOk = (k) => (k === 'cancellation' ? beforeStart : k === 'document' ? i.status !== 'awaiting_mentor' : ['active', 'extended', 'on_hold', 'pending_completion'].includes(i.status))
  const types = REQ_TYPES[i.viewer]?.filter(([k]) => stageOk(k))
  return (
    <Loadable state={state}>
      {({ requests }) => (
        <Card padded={false} title={i.viewer === 'mentor' ? 'Requests & recommendations' : 'Requests'} actions={types?.length > 0 && <Button icon={Plus} onClick={() => setOpen(true)}>New request</Button>}>
          {requests.length === 0 ? <EmptyState icon={Inbox} title="No requests" /> : (
            <ul className="divide-y divide-slate-100">
              {requests.map((r) => (
                <li key={r.id} className="flex flex-wrap items-start gap-3 px-5 py-4">
                  <div className="min-w-0 flex-1">
                    <p className="text-sm font-medium text-slate-900">{r.label} <WsBadge status={r.status} className="ml-1" /></p>
                    <p className="text-xs text-slate-500">By {r.requested_by} · {fmtDateTime(r.created_at)}</p>
                    {r.proposed_date && <p className="text-sm text-slate-700">{r.type === 'attendance_correction' ? `Day: ${fmtDate(r.proposed_date)} → ${r.attendance_status}` : `Date: ${fmtDate(r.proposed_date)}`}</p>}
                    {r.document_type && <p className="text-sm text-slate-700">{DOCS[r.document_type]}</p>}
                    <p className="mt-1 text-sm text-slate-600">{r.reason}</p>
                    {r.decision_reason && <p className="mt-1 text-xs text-slate-500">Decision: {r.decision_reason}{r.decided_by ? ` (${r.decided_by})` : ''}</p>}
                  </div>
                  <div className="flex gap-2">
                    {r.can_decide && <Button size="sm" variant="success" onClick={() => setDecide({ r, d: 'approve' })}>Approve</Button>}
                    {r.can_decide && <Button size="sm" variant="danger-soft" onClick={() => setDecide({ r, d: 'reject' })}>Reject</Button>}
                    {r.can_cancel && <Button size="sm" variant="ghost" loading={busy} onClick={() => run(() => api.post(`/requests/${r.id}/cancel`)).then((x) => x && after())}>Cancel</Button>}
                  </div>
                </li>
              ))}
            </ul>
          )}
          {types?.length > 0 && <RequestModal open={open} onClose={() => setOpen(false)} types={types} onDone={after} />}
          <ConfirmDialog open={!!decide} onClose={() => setDecide(null)} title={decide && `${decide.d === 'approve' ? 'Approve' : 'Reject'}: ${decide.r.label}`}
            message={decide?.d === 'approve' && ['extension', 'recommend_extension', 'resignation', 'recommend_termination'].includes(decide.r.type) ? 'This changes the internship status straight away.' : undefined}
            confirmLabel={decide?.d === 'approve' ? 'Approve' : 'Reject'} tone={decide?.d === 'reject' ? 'danger' : 'primary'} reason requireReason={decide?.d === 'reject'}
            onConfirm={async (reason) => { const x = await api.post(`/requests/${decide.r.id}/decide`, { decision: decide.d, reason }); after(); return x }} />
        </Card>
      )}
    </Loadable>
  )
}

function RequestModal({ open, onClose, types, onDone }) {
  const { i } = useWs()
  const [f, setF] = useState({ type: types[0][0], proposed_date: '', attendance_status: 'present', document_type: 'stipend_letter', reason: '' })
  const [busy, run] = useAction()
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const needsDate = ['extension', 'recommend_extension', 'resignation', 'attendance_correction'].includes(f.type)
  return (
    <Modal open={open} onClose={onClose} title="New request"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/requests`, f)).then((x) => { if (x) { onDone(); onClose() } })}>Send</Button></>}>
      <div className="space-y-4">
        <Select label="Request" value={f.type} onChange={set('type')}>{types.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
        {needsDate && <Input type="date" required value={f.proposed_date} onChange={set('proposed_date')}
          label={{ extension: 'New end date', recommend_extension: 'New end date', resignation: 'Last working day', attendance_correction: 'Day to correct' }[f.type]}
          min={f.type.includes('extension') ? i.end_date : f.type === 'resignation' ? todayStr() : i.start_date} max={f.type === 'attendance_correction' ? todayStr() : undefined} />}
        {f.type === 'attendance_correction' && <Select label="It should be" value={f.attendance_status} onChange={set('attendance_status')}><option value="present">Present</option><option value="late">Late</option><option value="half_day">Half day</option><option value="wfh">Work from home</option></Select>}
        {f.type === 'document' && <Select label="Document" value={f.document_type} onChange={set('document_type')}>{Object.entries(DOCS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>}
        <Textarea label="Reason" required rows={3} value={f.reason} onChange={set('reason')} />
        {f.type === 'resignation' && <Alert tone="amber" title="Resigning ends your internship">If HR approves, you will receive a participation letter instead of a completion certificate.</Alert>}
        {f.type === 'cancellation' && <Alert tone="amber" title="Cancelling gives up this placement">The InternFinder admin decides. If approved, the placement is cancelled and the seat goes to another student.</Alert>}
      </div>
    </Modal>
  )
}

// ====================================================================== completion & HR actions

const ACTIONS = {
  hold: { label: 'Put on hold', from: ['active', 'extended'], reason: true },
  resume: { label: 'Resume', from: ['on_hold'] },
  extend: { label: 'Extend', from: ['active', 'extended', 'pending_completion'], reason: true, date: true },
  end_early: { label: 'End early', from: ['active', 'extended'], reason: true },
  complete: { label: 'Approve completion', from: ['pending_completion'] },
  incomplete: { label: 'Mark incomplete', from: ['pending_completion'], reason: true, danger: true },
  terminate: { label: 'Terminate', from: ['active', 'on_hold', 'extended', 'pending_completion'], reason: true, danger: true },
  change_start: { label: 'Change start date', from: ['awaiting_mentor', 'onboarding'], reason: true, startDate: true },
  cancel: { label: 'Cancel placement', from: ['awaiting_mentor', 'onboarding'], reason: true, danger: true, admin: true },
  interrupt: { label: 'Interrupt (company closed)', from: ['active', 'on_hold', 'extended'], reason: true, danger: true, admin: true },
}

export function CompletionTab({ go }) {
  const { i, reload } = useWs()
  const [act, setAct] = useState(null)
  const hr = ['company', 'admin'].includes(i.viewer)
  const c = i.checklist
  return (
    <div className="space-y-6">
      {c ? (
        <Card title="Completion checklist" subtitle={c.all_met ? 'Every requirement is met.' : 'Requirements still open are shown in grey.'}>
          <ul className="space-y-3">
            {c.items.map((x) => (
              <li key={x.key} className="flex items-center gap-3 text-sm">
                {x.met ? <CheckCircle2 className="h-5 w-5 text-emerald-500" /> : <Circle className="h-5 w-5 text-slate-300" />}
                <span className={cx('flex-1', x.met ? 'text-slate-800' : 'text-slate-500')}>{x.label}</span>
                {x.detail && <span className="text-xs text-slate-500">{x.detail}</span>}
              </li>
            ))}
          </ul>
        </Card>
      ) : <Card><p className="text-sm text-slate-500">The checklist appears once the internship is running.</p></Card>}
      {i.score && (
        <Card title="Final score">
          <div className="flex flex-wrap items-center gap-6">
            <div><p className="text-4xl font-bold text-slate-900">{i.final_score ?? i.score.score}</p><p className="text-sm font-medium text-brand-700">{i.score.grade}</p></div>
            <div className="grid flex-1 gap-2 sm:grid-cols-3">{i.score.parts.map((p) => <div key={p.label} className="rounded-lg bg-slate-50 p-3 text-sm"><p className="text-xs text-slate-500">{p.label} ({p.weight}%)</p><p className="font-medium text-slate-800">{p.value}</p></div>)}</div>
          </div>
        </Card>
      )}
      {hr && (
        <Card title="HR actions" subtitle="Each action is recorded in the history and the audit log.">
          <div className="flex flex-wrap gap-2">
            {Object.entries(ACTIONS).filter(([, a]) => a.from.includes(i.status) && (!a.admin || i.viewer === 'admin')).map(([k, a]) => (
              <Button key={k} variant={a.danger ? 'danger-soft' : k === 'complete' ? 'success' : 'secondary'} onClick={() => setAct(k)}>{a.label}</Button>
            ))}
            {['completed', 'incomplete', 'resigned', 'terminated', 'certified'].includes(i.status) && <Button icon={Award} onClick={() => go('certificate')}>Certificate</Button>}
          </div>
          {!Object.values(ACTIONS).some((a) => a.from.includes(i.status)) && !['completed', 'certified'].includes(i.status) && <p className="text-sm text-slate-500">No actions available in this status.</p>}
        </Card>
      )}
      <ActionModal action={act} onClose={() => setAct(null)} onDone={reload} />
    </div>
  )
}

function ActionModal({ action, onClose, onDone }) {
  const { i } = useWs()
  const [reason, setReason] = useState('')
  const [endDate, setEndDate] = useState('')
  const [startDate, setStartDate] = useState('')
  const [busy, run] = useAction()
  const [needOverride, setNeedOverride] = useState(false)
  useEffect(() => { setReason(''); setEndDate(''); setStartDate(''); setNeedOverride(false) }, [action])
  const a = ACTIONS[action]
  const submit = () =>
    run(async () => {
      try {
        return await api.post(`/internships/${i.id}/action`, { action, reason, end_date: endDate, start_date: startDate })
      } catch (e) {
        if (e.data?.code === 'checklist') setNeedOverride(true)
        throw e
      }
    }).then((r) => { if (r) { onDone(); onClose() } })
  return (
    <Modal open={!!action} onClose={onClose} size="sm" title={a?.label}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button variant={a?.danger ? 'danger' : 'primary'} loading={busy} onClick={submit}>{a?.label}</Button></>}>
      {a && (
        <div className="space-y-4">
          {action === 'complete' && !i.checklist?.all_met && <Alert tone="amber" title="Not every requirement is met">You can still approve completion with an override reason, which is recorded in the audit log.</Alert>}
          {action === 'resume' && <p className="text-sm text-slate-600">The end date moves forward by the number of days the internship was on hold.</p>}
          {a.date && <Input type="date" label="New end date" required min={i.end_date} value={endDate} onChange={(e) => setEndDate(e.target.value)} />}
          {a.startDate && <Input type="date" label="New start date" required min={todayStr()} value={startDate} onChange={(e) => setStartDate(e.target.value)} hint="The end date and any planned tasks move by the same number of days. The intern is asked to acknowledge." />}
          {action === 'terminate' && i.viewer === 'company' && <p className="text-sm text-slate-600">The InternFinder admin reviews every termination within 3 working days.</p>}
          {action === 'interrupt' && <p className="text-sm text-slate-600">Use this when the company has shut down or stopped responding. The days the intern completed are kept, so you can place them with another company and carry the days over.</p>}
          {(a.reason || action === 'resume' || (action === 'complete' && (!i.checklist?.all_met || needOverride))) && (
            <Textarea label={action === 'complete' ? 'Override reason' : 'Reason'} required={a.reason || action === 'complete'} rows={3} value={reason} onChange={(e) => setReason(e.target.value)} />
          )}
          {a.danger && <p className="text-sm text-rose-700">This cannot be undone. The intern and mentor are notified.</p>}
        </div>
      )}
    </Modal>
  )
}

// ====================================================================== certificate

export const verifyUrl = (number) => `${window.location.origin}/verify/${number}`

export function CertificateView({ cert }) {
  const [qr, setQr] = useState(null)
  const d = cert.data
  useEffect(() => {
    QRCode.toDataURL(verifyUrl(cert.number), { margin: 1, width: 180, color: { dark: '#0c4a6e' } }).then(setQr).catch(() => setQr(null))
  }, [cert.number])
  const completion = cert.kind === 'completion'
  return (
    <div className="certificate relative mx-auto aspect-[1.414] w-full max-w-4xl overflow-hidden rounded-xl border-[10px] border-double border-brand-200 bg-white p-[4%] text-center shadow-card print:shadow-none">
      <div className="absolute inset-0 bg-[radial-gradient(circle_at_top,#e0f2fe,transparent_60%)]" />
      <div className="relative flex h-full flex-col">
        <div className="flex items-center justify-center gap-2 text-brand-700"><GraduationCap className="h-6 w-6" /><span className="text-sm font-semibold tracking-wide">{d.company_name}</span></div>
        <p className="mt-[3%] text-[clamp(18px,3.2vw,34px)] font-bold uppercase tracking-[0.2em] text-slate-900">{completion ? 'Certificate of Completion' : 'Letter of Participation'}</p>
        <p className="mt-[2%] text-sm text-slate-500">This is to certify that</p>
        <p className="mt-[1.5%] font-serif text-[clamp(22px,4vw,44px)] italic text-brand-800">{d.student_name}</p>
        {d.university && <p className="text-sm text-slate-500">{d.university}</p>}
        <p className="mx-auto mt-[2%] max-w-2xl text-[clamp(12px,1.5vw,16px)] leading-relaxed text-slate-700">
          {completion ? 'has successfully completed an internship as ' : 'took part in an internship as '}
          <b>{d.title}</b>{d.department ? ` in the ${d.department} department` : ''} at <b>{d.company_name}</b> from <b>{fmtDate(d.start_date)}</b> to <b>{fmtDate(d.end_date)}</b>
          {d.total_hours ? `, logging ${d.total_hours} hours of work` : ''}.
          {completion && d.grade && <> Overall result: <b>{d.grade}</b>.</>}
          {!completion && d.outcome && <> Outcome: {d.outcome}.</>}
        </p>
        <div className="mt-auto flex items-end justify-between gap-4 pt-4 text-left">
          <div className="text-xs text-slate-600">
            <div className="mb-1 w-40 border-b border-slate-400" />
            <p className="font-medium text-slate-800">{d.mentor_name || '—'}</p><p>{d.mentor_designation || 'Mentor'}</p>
          </div>
          <div className="text-center">
            {qr && <img src={qr} alt="QR code to verify this certificate" className="mx-auto h-20 w-20" />}
            <p className="mt-1 font-mono text-[11px] text-slate-700">{cert.number}</p>
            <p className="text-[10px] text-slate-400">Issued {fmtDate(cert.issued_at || d.issue_date)}</p>
          </div>
          <div className="text-right text-xs text-slate-600">
            <div className="mb-1 ml-auto w-40 border-b border-slate-400" />
            <p className="font-medium text-slate-800">{d.signatory_name || '—'}</p><p>{d.signatory_title}</p>
          </div>
        </div>
        {cert.status !== 'issued' && <div className="pointer-events-none absolute inset-0 flex items-center justify-center"><span className="-rotate-12 rounded-xl border-4 border-rose-400/60 px-6 py-2 text-5xl font-black uppercase tracking-widest text-rose-400/60">{cert.status === 'generated' ? 'Preview' : cert.status}</span></div>}
      </div>
    </div>
  )
}

export function CertificateTab() {
  const { i, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/certificates`)
  const [sel, setSel] = useState(null)
  const [busy, run] = useAction()
  const [dlg, setDlg] = useState(null)
  const [name, setName] = useState('')
  const after = () => { state.reload(); reloadWs() }
  return (
    <Loadable state={state}>
      {({ certificates, can_generate, kind }) => {
        const cur = certificates.find((c) => c.id === sel) || certificates.find((c) => ['issued', 'generated'].includes(c.status)) || certificates[0]
        const hr = ['company', 'admin'].includes(i.viewer)
        return (
          <div className="space-y-6">
            {can_generate && (
              <Alert tone="blue" icon={Award} title={kind === 'completion' ? 'Ready for a certificate' : 'A participation letter can be issued'}
                action={<Button loading={busy} onClick={() => run(() => api.post(`/internships/${i.id}/certificates/generate`)).then((r) => r && (setSel(r.id), after()))}>{certificates.some((c) => c.status === 'generated') ? 'Regenerate preview' : 'Generate'}</Button>}>
                Generate a preview first. Issuing is final: the intern is notified and the number becomes publicly verifiable.
              </Alert>
            )}
            {!cur ? <Card><EmptyState icon={Award} title="No certificate yet" text={i.viewer === 'student' ? 'Your certificate appears here once HR issues it.' : 'Certificates are generated after completion is approved.'} /></Card> : (
              <>
                <div className="flex flex-wrap items-center gap-2 print:hidden">
                  <WsBadge status={cur.status} />
                  <span className="font-mono text-sm text-slate-600">{cur.number}</span>
                  {cur.version > 1 && <Badge>Version {cur.version}</Badge>}
                  <div className="ml-auto flex flex-wrap gap-2">
                    {cur.status === 'issued' && <Button variant="secondary" icon={Printer} onClick={() => window.print()}>Download / print</Button>}
                    {cur.status === 'issued' && <Button variant="secondary" to={`/verify/${cur.number}`} target="_blank">Verification page</Button>}
                    {hr && cur.status === 'generated' && i.viewer === 'company' && <Button variant="success" icon={Award} onClick={() => setDlg('issue')}>Issue</Button>}
                    {hr && cur.status === 'issued' && <Button variant="secondary" icon={RotateCcw} onClick={() => { setName(cur.data.student_name); setDlg('reissue') }}>Reissue</Button>}
                    {hr && cur.status === 'issued' && <Button variant="danger-soft" icon={ShieldX} onClick={() => setDlg('revoke')}>Revoke</Button>}
                  </div>
                </div>
                {cur.status === 'revoked' && <Alert tone="red" title="This certificate was revoked">{cur.revoke_reason}</Alert>}
                {cur.reissue_reason && <Alert tone="blue" title="Reissued">{cur.reissue_reason}</Alert>}
                <div className="print-area"><CertificateView cert={cur} /></div>
                {hr && cur.status === 'issued' && <p className="text-xs text-slate-500 print:hidden">Verified {cur.verify_count} time{cur.verify_count === 1 ? '' : 's'}{cur.last_verified_at ? `, last ${fmtDateTime(cur.last_verified_at)}` : ''}.</p>}
                {certificates.length > 1 && (
                  <Card title="All versions" padded={false} className="print:hidden">
                    <ul className="divide-y divide-slate-100">
                      {certificates.map((c) => (
                        <li key={c.id}><button type="button" onClick={() => setSel(c.id)} className={cx('flex w-full items-center gap-3 px-5 py-3 text-left text-sm hover:bg-slate-50', c.id === cur.id && 'bg-brand-50/50')}>
                          <span className="font-mono">{c.number}</span><span className="text-slate-500">v{c.version}</span><WsBadge status={c.status} /><span className="ml-auto text-xs text-slate-400">{fmtDateTime(c.issued_at || c.created_at)}</span>
                        </button></li>
                      ))}
                    </ul>
                  </Card>
                )}
              </>
            )}
            <ConfirmDialog open={dlg === 'issue'} onClose={() => setDlg(null)} title="Issue certificate?" confirmLabel="Issue" tone="success"
              message="Check the preview first. Once issued, the intern is notified and the certificate number can be verified publicly."
              onConfirm={async () => { const r = await api.post(`/certificates/${cur.id}/issue`); after(); return r }} />
            <ConfirmDialog open={dlg === 'revoke'} onClose={() => setDlg(null)} title="Revoke certificate?" confirmLabel="Revoke" tone="danger" requireReason
              message="The verification page will show this certificate as revoked."
              onConfirm={async (reason) => { const r = await api.post(`/certificates/${cur.id}/revoke`, { reason }); after(); return r }} />
            <ConfirmDialog open={dlg === 'reissue'} onClose={() => setDlg(null)} title="Reissue certificate" confirmLabel="Reissue" requireReason reasonLabel="Why is it being reissued?"
              message="A new number is created and the current one is marked as superseded."
              onConfirm={async (reason) => { const r = await api.post(`/certificates/${cur.id}/reissue`, { reason, student_name: name }); setSel(r.id); after(); return r }}>
              <Input className="mt-4" label="Name on the certificate" value={name} onChange={(e) => setName(e.target.value)} />
            </ConfirmDialog>
          </div>
        )
      }}
    </Loadable>
  )
}

