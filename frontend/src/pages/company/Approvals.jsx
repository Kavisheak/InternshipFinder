import { useState } from 'react'
import { Award, CheckCircle2, ClipboardCheck, Inbox, Plane } from 'lucide-react'
import { api, fileUrl, useApi } from '../../lib/api'
import { fmtDate, fmtDateTime } from '../../lib/format'
import { Badge, Button, Card, ConfirmDialog, EmptyState, Loadable, PageHeader, StatusBadge, Tabs } from '../../components/ui'
import { LEAVE_TYPE, RECOMMEND } from '../../components/internship/shared'

const REQ = { extension: 'Extension request', resignation: 'Resignation', document: 'Document request', recommend_completion: 'Mentor recommends completion',
  recommend_extension: 'Mentor recommends extension', recommend_termination: 'Mentor recommends termination' }
const DOCS = { stipend_letter: 'Stipend letter', reference_letter: 'Reference letter', experience_letter: 'Experience letter' }

export default function Approvals() {
  const state = useApi('/company/approvals')
  const [tab, setTab] = useState('leave')
  const [dlg, setDlg] = useState(null)
  return (
    <>
      <PageHeader title="Approvals" subtitle="Everything waiting for an HR decision." />
      <Loadable state={state}>
        {(d) => (
          <Card padded={false}>
            <Tabs className="px-5" value={tab} onChange={setTab} tabs={[
              { key: 'leave', label: 'Leave', count: d.leave.length }, { key: 'requests', label: 'Requests', count: d.requests.length },
              { key: 'evaluations', label: 'Evaluations', count: d.evaluations.length }, { key: 'completions', label: 'Completion & certificates', count: d.completions.length }]} />
            {tab === 'leave' && (d.leave.length === 0 ? <EmptyState icon={Plane} title="No escalated leave" /> : (
              <ul className="divide-y divide-slate-100">
                {d.leave.map((l) => (
                  <li key={l.id} className="flex flex-wrap items-center gap-3 px-5 py-4">
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-slate-900">{l.student_name} · {LEAVE_TYPE[l.type]} leave · {l.days} day(s)</p>
                      <p className="text-xs text-slate-500">{fmtDate(l.from_date)}{l.to_date !== l.from_date && ` – ${fmtDate(l.to_date)}`} · requested {fmtDateTime(l.created_at)}</p>
                      <p className="mt-1 text-sm text-slate-600">{l.reason}</p>
                      {l.file && <a className="text-xs link" href={fileUrl(l.file.id)} target="_blank" rel="noreferrer">{l.file.name}</a>}
                    </div>
                    <Button size="sm" variant="success" onClick={() => setDlg({ kind: 'leave', id: l.id, d: 'approve', title: `Approve leave for ${l.student_name}` })}>Approve</Button>
                    <Button size="sm" variant="danger-soft" onClick={() => setDlg({ kind: 'leave', id: l.id, d: 'reject', title: `Reject leave for ${l.student_name}` })}>Reject</Button>
                  </li>
                ))}
              </ul>
            ))}
            {tab === 'requests' && (d.requests.length === 0 ? <EmptyState icon={Inbox} title="No open requests" /> : (
              <ul className="divide-y divide-slate-100">
                {d.requests.map((r) => (
                  <li key={r.id} className="flex flex-wrap items-center gap-3 px-5 py-4">
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-slate-900">{REQ[r.type]} · {r.student_name}</p>
                      <p className="text-xs text-slate-500">By {r.requested_by} ({r.requested_role}) · {fmtDateTime(r.created_at)}</p>
                      {r.proposed_date && <p className="text-sm text-slate-700">Date: {fmtDate(r.proposed_date)}</p>}
                      {r.document_type && <p className="text-sm text-slate-700">{DOCS[r.document_type]}</p>}
                      <p className="mt-1 text-sm text-slate-600">{r.reason}</p>
                    </div>
                    <Button size="sm" variant="ghost" to={`/company/interns/${r.internship_id}?tab=requests`}>Open</Button>
                    <Button size="sm" variant="success" onClick={() => setDlg({ kind: 'request', id: r.id, d: 'approve', title: `Approve: ${REQ[r.type]}` })}>Approve</Button>
                    <Button size="sm" variant="danger-soft" onClick={() => setDlg({ kind: 'request', id: r.id, d: 'reject', title: `Reject: ${REQ[r.type]}` })}>Reject</Button>
                  </li>
                ))}
              </ul>
            ))}
            {tab === 'evaluations' && (d.evaluations.length === 0 ? <EmptyState icon={ClipboardCheck} title="No evaluations to approve" /> : (
              <ul className="divide-y divide-slate-100">
                {d.evaluations.map((e) => (
                  <li key={e.id} className="flex flex-wrap items-center gap-3 px-5 py-4">
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-slate-900">{e.type === 'mentor_mid' ? 'Mid-term' : 'Final'} evaluation · {e.student_name}</p>
                      <p className="text-xs text-slate-500">Average {e.average} / 5 · {RECOMMEND[e.recommendation]} · submitted {fmtDateTime(e.submitted_at)}</p>
                    </div>
                    <Button size="sm" variant="soft" to={`/company/interns/${e.internship_id}?tab=evaluations`}>Review</Button>
                  </li>
                ))}
              </ul>
            ))}
            {tab === 'completions' && (d.completions.length === 0 ? <EmptyState icon={Award} title="Nothing to close" /> : (
              <ul className="divide-y divide-slate-100">
                {d.completions.map((c) => (
                  <li key={c.internship_id} className="flex flex-wrap items-center gap-3 px-5 py-4">
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-slate-900">{c.student_name}</p>
                      <p className="text-xs text-slate-500">Ended {fmtDate(c.end_date)}</p>
                    </div>
                    <StatusBadge status={c.status} />
                    {c.status === 'pending_completion' && (c.checklist_met ? <Badge tone="green"><CheckCircle2 className="h-3 w-3" />Checklist met</Badge> : <Badge tone="amber">Checklist incomplete</Badge>)}
                    <Button size="sm" variant="soft" to={`/company/interns/${c.internship_id}?tab=${c.status === 'completed' ? 'certificate' : 'completion'}`}>{c.status === 'completed' ? 'Issue certificate' : 'Review completion'}</Button>
                  </li>
                ))}
              </ul>
            ))}
          </Card>
        )}
      </Loadable>
      <ConfirmDialog open={!!dlg} onClose={() => setDlg(null)} title={dlg?.title} confirmLabel={dlg?.d === 'approve' ? 'Approve' : 'Reject'} tone={dlg?.d === 'reject' ? 'danger' : 'primary'}
        reason requireReason={dlg?.d === 'reject'}
        onConfirm={async (reason) => {
          const r = await api.post(dlg.kind === 'leave' ? `/leave/${dlg.id}/decide` : `/requests/${dlg.id}/decide`, { decision: dlg.d, reason })
          state.reload()
          return r
        }} />
    </>
  )
}
