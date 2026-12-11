import { useEffect, useState } from 'react'
import { api } from '../lib/api'
import { addDays, fmtDateTime, fromLocalInput, todayStr, toLocalInput } from '../lib/format'
import { Alert, Button, Checkbox, Input, Modal, Select, Textarea, cx, useAction } from './ui'

/** Schedule a new interview, or reschedule an existing one (pass `interview`). */
export function InterviewModal({ applicationId, interview, studentName, onClose, onDone }) {
  const [staff, setStaff] = useState([])
  const [f, setF] = useState(() => ({
    scheduled_at: interview ? toLocalInput(interview.scheduled_at) : '',
    duration_minutes: interview?.duration_minutes || 45,
    mode: interview?.mode || 'online',
    meeting_link: interview?.meeting_link || '',
    venue: interview?.venue || '',
    panel: interview?.panel || [],
  }))
  const [busy, run] = useAction()
  useEffect(() => {
    api.get('/company/staff').then((d) => setStaff(d.staff.filter((s) => s.is_active))).catch(() => {})
  }, [])
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const slots = interview?.reschedule_status === 'requested' ? interview.reschedule_slots : []
  const submit = async (e) => {
    e.preventDefault()
    const body = { ...f, scheduled_at: fromLocalInput(f.scheduled_at) }
    const r = await run(() => (interview ? api.post(`/company/interviews/${interview.id}/reschedule`, body) : api.post('/company/interviews', { ...body, application_id: applicationId })))
    if (r) onDone()
  }
  return (
    <Modal open onClose={onClose} size="lg" title={interview ? 'Reschedule interview' : 'Schedule interview'} subtitle={studentName}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="iv-form" loading={busy}>{interview ? 'Save new time' : 'Send invitation'}</Button></>}>
      <form id="iv-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
        {slots.length > 0 && (
          <Alert className="sm:col-span-2" tone="amber" title="The student suggested these times">
            <div className="mt-2 flex flex-wrap gap-2">
              {slots.map((s) => <button key={s} type="button" onClick={() => setF({ ...f, scheduled_at: toLocalInput(s) })} className="rounded-md bg-white px-2 py-1 text-xs font-medium text-amber-800 ring-1 ring-amber-300 hover:bg-amber-100">{fmtDateTime(s)}</button>)}
            </div>
            {interview.reschedule_reason && <p className="mt-2">Reason: {interview.reschedule_reason}</p>}
          </Alert>
        )}
        <Input label="Date & time" type="datetime-local" required value={f.scheduled_at} onChange={set('scheduled_at')} min={toLocalInput(new Date().toISOString())} />
        <Select label="Duration" value={f.duration_minutes} onChange={set('duration_minutes')}>
          {[15, 30, 45, 60, 90, 120].map((m) => <option key={m} value={m}>{m} minutes</option>)}
        </Select>
        {!interview && (
          <Select label="Mode" value={f.mode} onChange={set('mode')}>
            <option value="online">Online</option><option value="onsite">On-site</option><option value="phone">Phone</option>
          </Select>
        )}
        {!interview && f.mode === 'online' && <Input label="Meeting link" type="url" required value={f.meeting_link} onChange={set('meeting_link')} placeholder="https://meet…" />}
        {!interview && f.mode === 'onsite' && <Input label="Venue" required value={f.venue} onChange={set('venue')} />}
        {!interview && (
          <div className="sm:col-span-2">
            <p className="mb-1.5 text-sm font-medium text-slate-700">Interview panel</p>
            <p className="mb-2 text-xs text-slate-500">Panel members can't be double-booked.</p>
            <div className="flex flex-wrap gap-2">
              {staff.map((s) => {
                const on = f.panel.includes(s.id)
                return (
                  <button key={s.id} type="button" onClick={() => setF({ ...f, panel: on ? f.panel.filter((x) => x !== s.id) : [...f.panel, s.id] })}
                    className={cx('rounded-full px-3 py-1 text-xs font-medium ring-1 ring-inset transition', on ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-slate-700 ring-slate-300 hover:bg-slate-50')}>
                    {s.name}
                  </button>
                )
              })}
              {staff.length === 0 && <span className="text-xs text-slate-400">Add staff under Staff & departments to build a panel.</span>}
            </div>
          </div>
        )}
      </form>
    </Modal>
  )
}

export function OutcomeModal({ interview, onClose, onDone }) {
  const [f, setF] = useState({ outcome: 'attended', result: 'pass', score: '', notes: '' })
  const [busy, run] = useAction()
  const submit = async (e) => {
    e.preventDefault()
    const r = await run(() => api.post(`/company/interviews/${interview.id}/outcome`, f))
    if (r) onDone()
  }
  return (
    <Modal open onClose={onClose} title="Record interview outcome" subtitle={`${interview.student_name || ''} · ${fmtDateTime(interview.scheduled_at)}`}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="oc-form" loading={busy}>Save outcome</Button></>}>
      <form id="oc-form" onSubmit={submit} className="space-y-4">
        <div className="grid grid-cols-2 gap-2">
          {[['attended', 'Attended'], ['no_show', 'Did not attend']].map(([k, l]) => (
            <button key={k} type="button" onClick={() => setF({ ...f, outcome: k })} className={cx('rounded-lg px-3 py-2.5 text-sm font-medium ring-1 ring-inset', f.outcome === k ? (k === 'no_show' ? 'bg-rose-50 text-rose-700 ring-rose-300' : 'bg-brand-50 text-brand-700 ring-brand-300') : 'ring-slate-200 text-slate-600 hover:bg-slate-50')}>{l}</button>
          ))}
        </div>
        {f.outcome === 'attended' ? (
          <>
            <div className="grid gap-4 sm:grid-cols-2">
              <Select label="Result" value={f.result} onChange={(e) => setF({ ...f, result: e.target.value })}>
                <option value="pass">Pass</option><option value="hold">On hold</option><option value="fail">Fail</option>
              </Select>
              <Input label="Score (1–10)" type="number" min="1" max="10" value={f.score} onChange={(e) => setF({ ...f, score: e.target.value })} />
            </div>
            <Textarea label="Notes" rows={4} value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} hint="Internal. Not shared with the student." />
          </>
        ) : (
          <Alert tone="amber">The student is notified and their no-show count increases. You can schedule one more interview or reject the application.</Alert>
        )}
      </form>
    </Modal>
  )
}

export function OfferModal({ application, defaultDays = 7, onClose, onDone }) {
  const start = application.start_date && application.start_date > todayStr() ? application.start_date : addDays(todayStr(), 21)
  const [f, setF] = useState({
    start_date: start,
    end_date: addDays(start, (application.duration_weeks || 12) * 7 - 1),
    stipend_amount: application.stipend_amount ?? '',
    reporting_person: '',
    location: application.location || '',
    acceptance_deadline: addDays(todayStr(), defaultDays),
    terms: 'Working hours 9:00–17:00, Monday to Friday.\nYou will follow company policies on confidentiality and conduct.',
  })
  const [agree, setAgree] = useState(false)
  const [busy, run] = useAction()
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const submit = async (e) => {
    e.preventDefault()
    const r = await run(() => api.post('/company/offers', { ...f, application_id: application.application_id ?? application.id }))
    if (r) onDone()
  }
  return (
    <Modal open onClose={onClose} size="lg" title="Issue offer" subtitle={`${application.student_name} · ${application.posting_title}`}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="of-form" variant="success" disabled={!agree} loading={busy}>Send offer</Button></>}>
      <form id="of-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
        <Input label="Start date" type="date" required min={todayStr()} value={f.start_date} onChange={set('start_date')} />
        <Input label="End date" type="date" required min={f.start_date} value={f.end_date} onChange={set('end_date')} />
        <Input label="Monthly stipend (LKR)" type="number" min="0" value={f.stipend_amount} onChange={set('stipend_amount')} hint="Empty = unpaid" />
        <Input label="Respond by" type="date" required min={todayStr()} max={addDays(f.start_date, -1)} value={f.acceptance_deadline} onChange={set('acceptance_deadline')} hint="The offer expires after this date." />
        <Input label="Reporting to" value={f.reporting_person} onChange={set('reporting_person')} />
        <Input label="Work location" value={f.location} onChange={set('location')} />
        <Textarea className="sm:col-span-2" label="Terms" rows={4} value={f.terms} onChange={set('terms')} />
        <Checkbox className="sm:col-span-2" checked={agree} onChange={(e) => setAgree(e.target.checked)} label="I've checked the details. Send this offer to the student by email and in-app." />
      </form>
    </Modal>
  )
}
