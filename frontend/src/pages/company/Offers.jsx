import { useState } from 'react'
import { Handshake } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate, fmtDateTime, money, todayStr } from '../../lib/format'
import { Button, Card, ConfirmDialog, EmptyState, Loadable, PageHeader, StatusBadge } from '../../components/ui'
import DataTable from '../../components/DataTable'
import { OfferModal } from '../../components/CompanyDialogs'

export default function Offers() {
  const state = useApi('/company/offers')
  const [dialog, setDialog] = useState(null)
  return (
    <>
      <PageHeader title="Offers" subtitle="Issue offers to selected candidates and track responses." />
      <Loadable state={state}>
        {(d) => (
          <div className="space-y-6">
            {d.ready.length > 0 && (
              <Card title="Ready for an offer" subtitle="Selected candidates without an offer yet." padded={false}>
                <ul className="divide-y divide-slate-100">
                  {d.ready.map((r) => (
                    <li key={r.application_id} className="flex flex-wrap items-center gap-3 px-5 py-3">
                      <span className="min-w-0 flex-1"><span className="block text-sm font-medium text-slate-900">{r.student_name}</span><span className="text-xs text-slate-500">{r.posting_title}</span></span>
                      <Button size="sm" variant="success" icon={Handshake} onClick={() => setDialog({ type: 'issue', r })}>Issue offer</Button>
                    </li>
                  ))}
                </ul>
              </Card>
            )}
            <DataTable filename="offers" rows={d.offers} empty={<EmptyState icon={Handshake} title="No offers yet" text="Select a candidate after their interview, then issue an offer." />}
              columns={[
                { key: 'student_name', header: 'Candidate', render: (o) => <div><p className="font-medium text-slate-900">{o.student_name}</p><p className="text-xs text-slate-500">{o.posting_title}</p></div> },
                { key: 'start_date', header: 'Dates', render: (o) => `${fmtDate(o.start_date)} – ${fmtDate(o.end_date)}` },
                { key: 'stipend_amount', header: 'Stipend', render: (o) => money(o.stipend_amount) },
                { key: 'acceptance_deadline', header: 'Respond by', render: (o) => o.status === 'issued' ? fmtDateTime(o.acceptance_deadline) : o.responded_at ? `Replied ${fmtDate(o.responded_at)}` : '—' },
                { key: 'status', header: 'Status', render: (o) => <div><StatusBadge status={o.status} />{o.response_reason && <p className="mt-1 max-w-[14rem] truncate text-xs text-slate-500" title={o.response_reason}>{o.response_reason}</p>}</div>, csv: (o) => o.status },
                { key: 'actions', header: '', sort: false, csv: false, render: (o) => (
                  o.status === 'issued' ? <Button size="sm" variant="danger-soft" onClick={() => setDialog({ type: 'withdraw', o })}>Withdraw</Button>
                    : o.status === 'accepted' && o.start_date > todayStr() ? <Button size="sm" variant="ghost" onClick={() => setDialog({ type: 'revoke', o })}>Revoke</Button> : null
                ) },
              ]} />
          </div>
        )}
      </Loadable>
      {dialog?.type === 'issue' && <OfferModal application={dialog.r} defaultDays={state.data?.default_days} onClose={() => setDialog(null)} onDone={() => { setDialog(null); state.reload() }} />}
      <ConfirmDialog open={dialog?.type === 'withdraw'} onClose={() => setDialog(null)} title="Withdraw this offer?" tone="danger" confirmLabel="Withdraw offer" requireReason reasonLabel="Reason (shared with the student)"
        message="The student can no longer accept it. The seat becomes free."
        onConfirm={async (reason) => { const r = await api.post(`/company/offers/${dialog.o.id}/withdraw`, { reason }); state.reload(); return r }} />
      <ConfirmDialog open={dialog?.type === 'revoke'} onClose={() => setDialog(null)} title="Revoke an accepted offer?" tone="danger" confirmLabel="Revoke offer" requireReason reasonLabel="Reason (shared with the student and the administrator)"
        message="This cancels the internship before it starts. Use only in exceptional cases."
        onConfirm={async (reason) => { const r = await api.post(`/company/offers/${dialog.o.id}/revoke`, { reason }); state.reload(); return r }} />
    </>
  )
}
