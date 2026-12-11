import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { CalendarDays, Handshake, MapPin, UserRound, Wallet } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { fmtDate, fmtDateTime, money } from '../../lib/format'
import { Alert, Button, Card, Checkbox, ConfirmDialog, DefinitionList, EmptyState, Loadable, Modal, PageHeader, StatusBadge, useAction } from '../../components/ui'

function AcceptModal({ offer, onClose, onDone }) {
  const [preview, setPreview] = useState(null)
  const [agree, setAgree] = useState(false)
  const [busy, run] = useAction()
  useEffect(() => {
    api.get(`/student/offers/${offer.id}/accept-preview`).then((d) => setPreview(d.will_close)).catch(() => setPreview([]))
  }, [offer.id])
  const accept = async () => {
    const r = await run(() => api.post(`/student/offers/${offer.id}/accept`, { agree }))
    if (r) onDone()
  }
  return (
    <Modal open onClose={onClose} title="Accept this offer?" subtitle={`${offer.posting_title} at ${offer.company_name}`}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button variant="success" disabled={!agree || preview === null} loading={busy} onClick={accept}>Accept offer</Button></>}>
      <div className="space-y-4">
        <DefinitionList items={[['Start', fmtDate(offer.start_date)], ['End', fmtDate(offer.end_date)], ['Stipend', money(offer.stipend_amount)], ['Location', offer.location]]} />
        {preview?.length > 0 && (
          <Alert tone="amber" title="Accepting will close your other applications">
            <ul className="mt-1 list-disc pl-5">{preview.map((p) => <li key={p.id}>{p.posting_title} at {p.company_name}{p.status === 'offer_issued' ? ' (this offer will be declined)' : ''}</li>)}</ul>
          </Alert>
        )}
        <Checkbox checked={agree} onChange={(e) => setAgree(e.target.checked)} label="I have read and accept the offer terms." hint="This acts as your digital acceptance. It is recorded with the time and your IP address." />
      </div>
    </Modal>
  )
}

export default function StudentOffers() {
  const state = useApi('/student/offers')
  const { refresh } = useAuth()
  const navigate = useNavigate()
  const [accepting, setAccepting] = useState(null)
  const [declining, setDeclining] = useState(null)
  return (
    <>
      <PageHeader title="Offers" subtitle="Review and respond to internship offers." />
      <Loadable state={state}>
        {(d) => d.offers.length === 0 ? <Card><EmptyState icon={Handshake} title="No offers yet" text="When a company selects you, your offer letter will appear here." /></Card> : (
          <div className="space-y-4">
            {d.offers.map((o) => (
              <Card key={o.id} className={o.status === 'issued' ? 'ring-2 ring-emerald-200' : ''}>
                <div className="flex flex-wrap items-start justify-between gap-4">
                  <div>
                    <p className="text-lg font-semibold text-slate-900">{o.posting_title}</p>
                    <p className="text-sm text-slate-500">{o.company_name} · offered {fmtDate(o.created_at)}</p>
                  </div>
                  <StatusBadge status={o.status} />
                </div>
                <div className="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                  {[[CalendarDays, 'Dates', `${fmtDate(o.start_date)} – ${fmtDate(o.end_date)}`], [Wallet, 'Stipend', money(o.stipend_amount)], [MapPin, 'Location', o.location || '—'], [UserRound, 'Report to', o.reporting_person || '—']].map(([Icon, k, v]) => (
                    <div key={k} className="flex items-start gap-3 rounded-lg bg-slate-50 p-3">
                      <Icon className="mt-0.5 h-4 w-4 text-brand-500" />
                      <div><p className="text-xs text-slate-500">{k}</p><p className="text-sm font-medium text-slate-800">{v}</p></div>
                    </div>
                  ))}
                </div>
                {o.terms && <div className="mt-4"><p className="text-xs font-medium uppercase tracking-wide text-slate-500">Terms</p><p className="prose-text mt-1">{o.terms}</p></div>}
                {o.response_reason && o.status !== 'issued' && <p className="mt-3 text-sm text-slate-500">Note: {o.response_reason}</p>}
                {o.status === 'issued' && (
                  <div className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                    <p className="text-sm text-amber-700">Respond by {fmtDateTime(o.acceptance_deadline)}</p>
                    <div className="flex gap-2">
                      <Button variant="secondary" onClick={() => setDeclining(o)}>Decline</Button>
                      <Button variant="success" icon={Handshake} onClick={() => setAccepting(o)}>Accept offer</Button>
                    </div>
                  </div>
                )}
                {o.status === 'accepted' && <div className="mt-5 border-t border-slate-100 pt-4"><Button variant="soft" to="/student/internship">Go to my internship</Button></div>}
              </Card>
            ))}
          </div>
        )}
      </Loadable>
      {accepting && <AcceptModal offer={accepting} onClose={() => setAccepting(null)} onDone={async () => { setAccepting(null); await refresh(); navigate('/student/internship') }} />}
      <ConfirmDialog open={Boolean(declining)} onClose={() => setDeclining(null)} title="Decline this offer?" tone="danger" confirmLabel="Decline offer" reason reasonLabel="Reason (optional, shared with the company)"
        message={declining && <>You are declining <b>{declining.posting_title}</b> at {declining.company_name}. This cannot be undone.</>}
        onConfirm={async (reason) => { const r = await api.post(`/student/offers/${declining.id}/decline`, { reason }); state.reload(); return r }} />
    </>
  )
}
