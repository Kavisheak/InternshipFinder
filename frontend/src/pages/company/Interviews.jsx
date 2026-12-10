import { useState } from 'react'
import { Link } from 'react-router-dom'
import { CalendarClock } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDateTime, MODE_LABEL } from '../../lib/format'
import { Badge, Button, ConfirmDialog, EmptyState, Loadable, PageHeader, StatusBadge, Tabs } from '../../components/ui'
import DataTable from '../../components/DataTable'
import { InterviewModal, OutcomeModal } from '../../components/CompanyDialogs'

export default function Interviews() {
  const state = useApi('/company/interviews')
  const [tab, setTab] = useState('upcoming')
  const [dialog, setDialog] = useState(null)
  const done = () => { setDialog(null); state.reload() }
  return (
    <>
      <PageHeader title="Interviews" subtitle="Your interview schedule, reschedule requests and outcomes." />
      <Loadable state={state}>
        {(d) => {
          const now = new Date()
          const g = {
            upcoming: d.interviews.filter((i) => i.status === 'scheduled' && new Date(i.scheduled_at) > now).sort((a, b) => a.scheduled_at.localeCompare(b.scheduled_at)),
            outcome: d.interviews.filter((i) => i.status === 'scheduled' && new Date(i.scheduled_at) <= now),
            requests: d.interviews.filter((i) => i.status === 'scheduled' && i.reschedule_status === 'requested'),
            past: d.interviews.filter((i) => i.status !== 'scheduled'),
          }
          return (
            <>
              <Tabs className="mb-4" value={tab} onChange={setTab} tabs={[
                { key: 'upcoming', label: 'Upcoming', count: g.upcoming.length }, { key: 'outcome', label: 'Needs outcome', count: g.outcome.length },
                { key: 'requests', label: 'Reschedule requests', count: g.requests.length }, { key: 'past', label: 'Past', count: g.past.length },
              ]} />
              <DataTable filename="interviews" rows={g[tab]} empty={<EmptyState icon={CalendarClock} title="Nothing here" text={tab === 'upcoming' ? 'Schedule interviews from a shortlisted application.' : undefined} />}
                columns={[
                  { key: 'student_name', header: 'Candidate', render: (i) => <Link to={`/company/applications/${i.application_id}`} className="font-medium text-slate-900 hover:text-brand-700">{i.student_name}</Link> },
                  { key: 'posting_title', header: 'Posting' },
                  { key: 'scheduled_at', header: 'When', render: (i) => <div><p>{fmtDateTime(i.scheduled_at)}</p><p className="text-xs text-slate-500">{i.duration_minutes} min · {MODE_LABEL[i.mode]}</p></div>, csv: (i) => fmtDateTime(i.scheduled_at) },
                  { key: 'panel_names', header: 'Panel', render: (i) => <span className="text-xs text-slate-600">{i.panel_names || '—'}</span> },
                  { key: 'status', header: 'Status', render: (i) => (
                    <div className="flex flex-wrap gap-1">
                      <StatusBadge status={i.status} />
                      {i.status === 'scheduled' && (i.student_confirmed ? <Badge tone="green">Confirmed</Badge> : <Badge>Unconfirmed</Badge>)}
                      {i.reschedule_status === 'requested' && i.status === 'scheduled' && <Badge tone="amber">Reschedule asked</Badge>}
                    </div>
                  ), csv: (i) => i.status },
                  { key: 'actions', header: '', sort: false, csv: false, render: (i) => i.status !== 'scheduled' ? null : (
                    <div className="flex justify-end gap-1">
                      {new Date(i.scheduled_at) <= now ? <Button size="sm" onClick={() => setDialog({ type: 'outcome', i })}>Record outcome</Button> : (
                        <>
                          <Button size="sm" variant={i.reschedule_status === 'requested' ? 'primary' : 'secondary'} onClick={() => setDialog({ type: 'reschedule', i })}>{i.reschedule_status === 'requested' ? 'Pick new time' : 'Reschedule'}</Button>
                          {i.reschedule_status === 'requested' && <Button size="sm" variant="ghost" onClick={() => setDialog({ type: 'decline', i })}>Decline</Button>}
                          <Button size="sm" variant="ghost" onClick={() => setDialog({ type: 'cancel', i })}>Cancel</Button>
                        </>
                      )}
                    </div>
                  ) },
                ]} />
            </>
          )
        }}
      </Loadable>
      {dialog?.type === 'reschedule' && <InterviewModal interview={dialog.i} studentName={dialog.i.student_name} onClose={() => setDialog(null)} onDone={done} />}
      {dialog?.type === 'outcome' && <OutcomeModal interview={dialog.i} onClose={() => setDialog(null)} onDone={done} />}
      <ConfirmDialog open={dialog?.type === 'cancel'} onClose={() => setDialog(null)} title="Cancel interview?" tone="danger" confirmLabel="Cancel interview" requireReason reasonLabel="Reason (shared with the student)"
        message="The candidate goes back to Shortlisted so you can schedule again."
        onConfirm={async (reason) => { const r = await api.post(`/company/interviews/${dialog.i.id}/cancel`, { reason }); state.reload(); return r }} />
      <ConfirmDialog open={dialog?.type === 'decline'} onClose={() => setDialog(null)} title="Decline reschedule request?" confirmLabel="Decline request" requireReason reasonLabel="Message to the student"
        message="The original interview time stays in place."
        onConfirm={async (reason) => { const r = await api.post(`/company/interviews/${dialog.i.id}/decline-reschedule`, { reason }); state.reload(); return r }} />
    </>
  )
}
