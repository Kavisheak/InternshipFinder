import { useState } from 'react'
import { FileCheck2 } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate, money, MODE_LABEL } from '../../lib/format'
import { Button, ConfirmDialog, DefinitionList, EmptyState, Loadable, Modal, PageHeader, StatusBadge, Tabs } from '../../components/ui'
import { SkillChips } from '../../components/PostingCard'
import DataTable from '../../components/DataTable'

export default function Moderation() {
  const state = useApi('/admin/postings')
  const [tab, setTab] = useState('pending_review')
  const [view, setView] = useState(null)
  const [act, setAct] = useState(null)
  return (
    <>
      <PageHeader title="Posting moderation" subtitle="Approve postings (when moderation is on) and take down postings that break the rules." />
      <Loadable state={state}>
        {(d) => {
          const groups = { pending_review: d.postings.filter((p) => p.status === 'pending_review'), live: d.postings.filter((p) => ['published', 'paused'].includes(p.status)), all: d.postings }
          return (
            <>
              <Tabs className="mb-4" value={tab} onChange={setTab} tabs={[{ key: 'pending_review', label: 'Awaiting approval', count: groups.pending_review.length }, { key: 'live', label: 'Live', count: groups.live.length }, { key: 'all', label: 'All', count: groups.all.length }]} />
              <DataTable filename="postings" rows={groups[tab]} onRowClick={setView} empty={<EmptyState icon={FileCheck2} title="Nothing to review" />}
                columns={[
                  { key: 'title', header: 'Posting', render: (p) => <div><p className="font-medium text-slate-900">{p.title}</p><p className="text-xs text-slate-500">{p.company_name}</p></div> },
                  { key: 'mode', header: 'Mode', render: (p) => MODE_LABEL[p.mode] },
                  { key: 'seats', header: 'Seats' },
                  { key: 'applications', header: 'Applicants' },
                  { key: 'deadline', header: 'Deadline', render: (p) => fmtDate(p.deadline) },
                  { key: 'status', header: 'Status', render: (p) => <StatusBadge status={p.status} /> },
                ]} />
            </>
          )
        }}
      </Loadable>
      {view && (
        <Modal open onClose={() => setView(null)} size="lg" title={view.title} subtitle={view.company_name}
          footer={<>
            {view.status === 'pending_review' && <><Button variant="secondary" onClick={() => setAct({ p: view, decision: 'return' })}>Return for changes</Button><Button variant="success" onClick={() => setAct({ p: view, decision: 'approve' })}>Approve & publish</Button></>}
            {['published', 'paused'].includes(view.status) && <Button variant="secondary" onClick={() => setAct({ p: view, decision: 'close' })}>Take down</Button>}
            {['published', 'paused'].includes(view.status) && <Button variant="danger-soft" onClick={() => setAct({ p: view, decision: 'close', prohibited: true })}>Take down: prohibited content</Button>}
          </>}>
          <div className="mb-4"><StatusBadge status={view.status} /></div>
          <p className="prose-text">{view.description}</p>
          <div className="my-5"><SkillChips skills={view.required_skills} max={30} /></div>
          <DefinitionList items={[['Seats', view.seats], ['Mode', `${MODE_LABEL[view.mode]}${view.location ? ` · ${view.location}` : ''}`], ['Stipend', money(view.stipend_amount)], ['Duration', view.duration_weeks ? `${view.duration_weeks} weeks` : null], ['Deadline', fmtDate(view.deadline)], ['Start', fmtDate(view.start_date)]]} />
          {view.screening_questions.length > 0 && <><p className="mt-5 text-xs font-medium uppercase tracking-wide text-slate-500">Screening questions</p><ul className="mt-1 list-disc pl-5 text-sm">{view.screening_questions.map((q) => <li key={q}>{q}</li>)}</ul></>}
        </Modal>
      )}
      <ConfirmDialog open={Boolean(act)} onClose={() => setAct(null)} title={act ? (act.prohibited ? 'Take down for prohibited content?' : { approve: 'Approve this posting?', return: 'Return for changes?', close: 'Take down this posting?' }[act.decision]) : ''}
        message={act?.prohibited ? 'The company gets a formal warning. A second warning flags the company for review. Open applications are closed.' : act?.decision === 'close' ? 'Open applications are closed and the students told.' : undefined}
        confirmLabel={act ? { approve: 'Approve', return: 'Return', close: 'Take down' }[act.decision] : ''} tone={act?.decision === 'approve' ? 'success' : act?.decision === 'close' ? 'danger' : 'primary'}
        requireReason={act?.decision !== 'approve'} reasonLabel="Comment for the company"
        onConfirm={async (reason) => { const r = await api.post(`/admin/postings/${act.p.id}/review`, { decision: act.decision, reason, prohibited: !!act.prohibited }); setView(null); state.reload(); return r }} />
    </>
  )
}
