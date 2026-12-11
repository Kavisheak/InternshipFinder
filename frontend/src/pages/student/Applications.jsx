import { useState } from 'react'
import { Link } from 'react-router-dom'
import { CalendarClock, ChevronDown, FileText, Handshake } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDateTime, fmtRelative, MODE_LABEL, statusLabel } from '../../lib/format'
import { Alert, Button, Card, CompanyLogo, ConfirmDialog, EmptyState, Loadable, PageHeader, StatusBadge, Tabs, Timeline, cx } from '../../components/ui'

const ACTIVE = ['submitted', 'under_review', 'shortlisted', 'interview_scheduled', 'no_show', 'interviewed', 'waitlisted', 'selected', 'offer_issued']
const STEPS = ['submitted', 'under_review', 'shortlisted', 'interview_scheduled', 'selected', 'offer_issued', 'offer_accepted']
const STEP_LABEL = ['Applied', 'Review', 'Shortlist', 'Interview', 'Selected', 'Offer', 'Accepted']

function Progress({ app }) {
  const reached = new Set(app.history.map((h) => h.to))
  if (reached.has('interviewed')) reached.add('interview_scheduled')
  const closed = ['rejected', 'withdrawn', 'auto_closed', 'offer_declined', 'offer_expired', 'offer_withdrawn', 'offer_revoked'].includes(app.status)
  return (
    <div className="flex items-center gap-1">
      {STEPS.map((s, i) => (
        <div key={s} className="flex flex-1 flex-col items-center gap-1">
          <div className={cx('h-1.5 w-full rounded-full', reached.has(s) ? (closed ? 'bg-slate-300' : 'bg-brand-500') : 'bg-slate-100')} />
          <span className={cx('hidden text-[10px] sm:block', reached.has(s) ? 'text-slate-600' : 'text-slate-400')}>{STEP_LABEL[i]}</span>
        </div>
      ))}
    </div>
  )
}

function ApplicationCard({ app, onWithdraw }) {
  const [open, setOpen] = useState(false)
  return (
    <Card padded={false}>
      <div className="p-5">
        <div className="flex flex-wrap items-start gap-4">
          <CompanyLogo name={app.company_name} fileId={app.company_logo} />
          <div className="min-w-0 flex-1">
            <Link to={`/student/postings/${app.posting_id}`} className="font-semibold text-slate-900 hover:text-brand-700">{app.posting_title}</Link>
            <p className="text-sm text-slate-500">{app.company_name} · {MODE_LABEL[app.mode]}{app.location ? ` · ${app.location}` : ''}</p>
            <p className="mt-1 text-xs text-slate-400">Applied {fmtRelative(app.applied_at)}</p>
          </div>
          <StatusBadge status={app.status} />
        </div>
        <div className="mt-4"><Progress app={app} /></div>
        {app.status === 'rejected' && app.rejection_reason && <Alert className="mt-4" tone="red" title="Feedback from the company">{app.rejection_reason}</Alert>}
        {app.interview && app.interview.status === 'scheduled' && (
          <Alert className="mt-4" tone="blue" icon={CalendarClock} title={`Interview ${fmtDateTime(app.interview.scheduled_at)}`} action={<Button size="sm" variant="secondary" to="/student/interviews">Details</Button>}>
            {MODE_LABEL[app.interview.mode]} · {app.interview.student_confirmed ? 'You confirmed attendance' : 'Please confirm your attendance'}
          </Alert>
        )}
        {app.posting_changed && app.can_withdraw && (
          <Alert className="mt-4" tone="amber" title="The company changed this posting">Check the new details. You can withdraw without penalty{app.status === 'offer_issued' ? ', even with an offer' : ''}.</Alert>
        )}
        {app.status === 'offer_issued' && (
          <Alert className="mt-4" tone="green" icon={Handshake} title="You received an offer" action={<Button size="sm" variant="success" to="/student/offers">Review offer</Button>}>
            Respond before {fmtDateTime(app.offer?.acceptance_deadline)}
          </Alert>
        )}
      </div>
      <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-5 py-3">
        <button type="button" onClick={() => setOpen((o) => !o)} className="inline-flex items-center gap-1 text-sm font-medium text-slate-600 hover:text-slate-900">
          <ChevronDown className={cx('h-4 w-4 transition', open && 'rotate-180')} />{open ? 'Hide' : 'Show'} history
        </button>
        {app.can_withdraw && <Button size="sm" variant="danger-soft" onClick={() => onWithdraw(app)}>Withdraw</Button>}
      </div>
      {open && (
        <div className="border-t border-slate-100 px-5 py-4">
          <Timeline items={app.history.map((h) => ({ title: statusLabel(h.to), text: h.reason && !['Opened by HR'].includes(h.reason) ? h.reason : null, at: fmtDateTime(h.at) }))} />
          {app.cover_letter && (<><p className="mt-5 text-xs font-medium uppercase tracking-wide text-slate-500">Your cover letter</p><p className="prose-text mt-1">{app.cover_letter}</p></>)}
          {app.answers.map((a, i) => (<div key={i} className="mt-3"><p className="text-xs font-medium text-slate-500">{a.question}</p><p className="prose-text">{a.answer}</p></div>))}
        </div>
      )}
    </Card>
  )
}

export default function Applications() {
  const state = useApi('/student/applications')
  const [tab, setTab] = useState('active')
  const [withdrawing, setWithdrawing] = useState(null)
  return (
    <>
      <PageHeader title="My applications" subtitle="Follow every application from submission to offer." actions={<Button to="/student/browse" variant="soft">Find more internships</Button>} />
      <Loadable state={state}>
        {(d) => {
          const groups = {
            active: d.applications.filter((a) => ACTIVE.includes(a.status)),
            accepted: d.applications.filter((a) => a.status === 'offer_accepted'),
            closed: d.applications.filter((a) => !ACTIVE.includes(a.status) && a.status !== 'offer_accepted'),
            all: d.applications,
          }
          const list = groups[tab]
          return (
            <>
              <Tabs className="mb-5" value={tab} onChange={setTab} tabs={[
                { key: 'active', label: 'Active', count: groups.active.length },
                { key: 'accepted', label: 'Accepted', count: groups.accepted.length },
                { key: 'closed', label: 'Closed', count: groups.closed.length },
                { key: 'all', label: 'All', count: groups.all.length },
              ]} />
              {list.length === 0 ? <Card><EmptyState icon={FileText} title="No applications here" text={tab === 'active' ? 'Applications you send appear here.' : undefined} action={tab === 'active' && <Button to="/student/browse">Browse internships</Button>} /></Card>
                : <div className="space-y-4">{list.map((a) => <ApplicationCard key={a.id} app={a} onWithdraw={setWithdrawing} />)}</div>}
            </>
          )
        }}
      </Loadable>
      <ConfirmDialog open={Boolean(withdrawing)} onClose={() => setWithdrawing(null)} title="Withdraw application?" tone="danger" confirmLabel="Withdraw" reason reasonLabel="Reason (optional)"
        message={withdrawing && <>You are withdrawing from <b>{withdrawing.posting_title}</b> at {withdrawing.company_name}. You cannot apply to this posting again.</>}
        onConfirm={async (reason) => { const r = await api.post(`/student/applications/${withdrawing.id}/withdraw`, { reason }); state.reload(); return r }} />
    </>
  )
}
