import { useState } from 'react'
import { CalendarClock, CheckCircle2, ExternalLink, MapPin, Phone, Video } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, useApi } from '../../lib/api'
import { fmtDateTime, fromLocalInput, MODE_LABEL } from '../../lib/format'
import { Alert, Badge, Button, Card, EmptyState, Input, Loadable, Modal, PageHeader, StatusBadge, Textarea, useAction } from '../../components/ui'

const ICON = { online: Video, onsite: MapPin, phone: Phone }

function RescheduleModal({ interview, onClose, onDone }) {
  const [reason, setReason] = useState('')
  const [slots, setSlots] = useState(['', '', ''])
  const [busy, run] = useAction()
  const submit = async (e) => {
    e.preventDefault()
    const chosen = slots.filter(Boolean).map(fromLocalInput)
    if (!chosen.length) return toast.error('Propose at least one alternative time.')
    const r = await run(() => api.post(`/student/interviews/${interview.id}/reschedule`, { reason, slots: chosen }))
    if (r) onDone()
  }
  return (
    <Modal open onClose={onClose} title="Request a new time" subtitle="You can ask once, at least 24 hours before the interview."
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="rs-form" loading={busy}>Send request</Button></>}>
      <form id="rs-form" onSubmit={submit} className="space-y-4">
        <Textarea label="Reason" required rows={3} value={reason} onChange={(e) => setReason(e.target.value)} />
        <div>
          <p className="mb-1.5 text-sm font-medium text-slate-700">Suggest up to 3 times that work for you</p>
          <div className="space-y-2">
            {slots.map((s, i) => <Input key={i} type="datetime-local" aria-label={`Option ${i + 1}`} value={s} onChange={(e) => setSlots(slots.map((x, j) => (j === i ? e.target.value : x)))} />)}
          </div>
        </div>
      </form>
    </Modal>
  )
}

function InterviewCard({ i, onConfirm, onReschedule }) {
  const Icon = ICON[i.mode] || CalendarClock
  const upcoming = i.status === 'scheduled'
  const hoursLeft = (new Date(i.scheduled_at) - Date.now()) / 36e5
  const canReschedule = upcoming && i.reschedule_count === 0 && i.reschedule_status === 'none' && hoursLeft >= 24
  return (
    <Card>
      <div className="flex flex-wrap items-start gap-4">
        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600"><Icon className="h-6 w-6" /></div>
        <div className="min-w-0 flex-1">
          <p className="font-semibold text-slate-900">{i.posting_title}</p>
          <p className="text-sm text-slate-500">{i.company_name}</p>
          <p className="mt-2 text-sm font-medium text-brand-700">{fmtDateTime(i.scheduled_at)} · {i.duration_minutes} min</p>
          <p className="mt-1 text-sm text-slate-600">
            {MODE_LABEL[i.mode]}
            {i.mode === 'online' && i.meeting_link && upcoming && <> · <a href={i.meeting_link} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 link">Join meeting <ExternalLink className="h-3.5 w-3.5" /></a></>}
            {i.mode === 'onsite' && i.venue && <> · {i.venue}</>}
          </p>
        </div>
        <div className="flex flex-col items-end gap-2">
          <StatusBadge status={i.status} />
          {upcoming && i.student_confirmed && <Badge tone="green"><CheckCircle2 className="h-3 w-3" />Confirmed</Badge>}
        </div>
      </div>
      {i.reschedule_status === 'requested' && <Alert className="mt-4" tone="amber" title="Reschedule requested">Waiting for the company to respond.</Alert>}
      {i.reschedule_status === 'declined' && upcoming && <Alert className="mt-4" tone="red" title="Reschedule declined">The original time stands.</Alert>}
      {i.reschedule_status === 'accepted' && upcoming && <Alert className="mt-4" tone="green" title="New time confirmed by the company" />}
      {i.status === 'cancelled' && i.cancel_reason && <p className="mt-3 text-sm text-slate-500">Cancelled: {i.cancel_reason}</p>}
      {upcoming && (
        <div className="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
          {!i.student_confirmed && <Button size="sm" icon={CheckCircle2} onClick={() => onConfirm(i)}>Confirm attendance</Button>}
          {canReschedule && <Button size="sm" variant="secondary" onClick={() => onReschedule(i)}>Request a new time</Button>}
          {!canReschedule && i.reschedule_status === 'none' && <p className="self-center text-xs text-slate-500">{hoursLeft < 24 ? 'Reschedule requests close 24 hours before the interview.' : ''}</p>}
        </div>
      )}
    </Card>
  )
}

export default function StudentInterviews() {
  const state = useApi('/student/interviews')
  const [rs, setRs] = useState(null)
  const [, run] = useAction()
  const confirm = async (i) => {
    if (await run(() => api.post(`/student/interviews/${i.id}/confirm`))) state.reload()
  }
  return (
    <>
      <PageHeader title="Interviews" subtitle="Your interview schedule. Confirm attendance so the company knows you'll be there." />
      <Loadable state={state}>
        {(d) => {
          const up = d.interviews.filter((i) => i.status === 'scheduled').sort((a, b) => a.scheduled_at.localeCompare(b.scheduled_at))
          const past = d.interviews.filter((i) => i.status !== 'scheduled')
          if (!d.interviews.length) return <Card><EmptyState icon={CalendarClock} title="No interviews yet" text="When a company invites you to an interview it will show up here." /></Card>
          return (
            <div className="space-y-8">
              <section>
                <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Upcoming ({up.length})</h2>
                {up.length ? <div className="grid gap-4 lg:grid-cols-2">{up.map((i) => <InterviewCard key={i.id} i={i} onConfirm={confirm} onReschedule={setRs} />)}</div>
                  : <Card><p className="text-sm text-slate-500">No upcoming interviews.</p></Card>}
              </section>
              {past.length > 0 && (
                <section>
                  <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Past</h2>
                  <div className="grid gap-4 lg:grid-cols-2">{past.map((i) => <InterviewCard key={i.id} i={i} />)}</div>
                </section>
              )}
            </div>
          )
        }}
      </Loadable>
      {rs && <RescheduleModal interview={rs} onClose={() => setRs(null)} onDone={() => { setRs(null); state.reload() }} />}
    </>
  )
}
