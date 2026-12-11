import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Plus } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate, todayStr } from '../../lib/format'
import { Alert, Badge, Button, Input, Loadable, Modal, PageHeader, Select, StatusBadge, Tabs, Textarea, useAction } from '../../components/ui'
import DataTable from '../../components/DataTable'

/**
 * Manual placement (spec D): a student found an internship outside the platform, or is being reassigned after an
 * interrupted placement (spec G), carrying over the completed days.
 */
function PlacementModal({ open, onClose, onDone }) {
  const opts = useApi('/admin/placements/options')
  const blank = { student_id: '', company_id: '', title: '', start_date: '', end_date: '', stipend_amount: '', carry_from: '', verification: '' }
  const [f, setF] = useState(blank)
  const [busy, run] = useAction()
  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value, ...(k === 'student_id' ? { carry_from: '' } : {}) }))
  const close = () => { setF(blank); onClose() }
  const carry = (opts.data?.interrupted || []).filter((x) => String(x.student_id) === String(f.student_id))
  return (
    <Modal open={open} onClose={close} title="Add a placement" size="lg"
      footer={<><Button variant="secondary" onClick={close}>Cancel</Button>
        <Button loading={busy} onClick={() => run(() => api.post('/admin/placements', { ...f, carry_from: f.carry_from || null })).then((r) => { if (r) { onDone(r.id); close() } })}>Create placement</Button></>}>
      <Loadable state={opts}>
        {(o) => (
          <div className="space-y-4">
            <p className="text-sm text-slate-600">Use this when a student found an internship outside InternFinder, or to place a student again after their placement was interrupted. The company then assigns a mentor as usual.</p>
            <div className="grid gap-4 sm:grid-cols-2">
              <Select label="Student" required value={f.student_id} onChange={set('student_id')}>
                <option value="">Choose…</option>{o.students.map((x) => <option key={x.value} value={x.value}>{x.label} ({x.email})</option>)}
              </Select>
              <Select label="Company" required value={f.company_id} onChange={set('company_id')} hint="Only verified companies are listed.">
                <option value="">Choose…</option>{o.companies.map((x) => <option key={x.value} value={x.value}>{x.label}</option>)}
              </Select>
              <Input label="Role title" required value={f.title} onChange={set('title')} maxLength={190} />
              <Input label="Monthly stipend (LKR)" type="number" min="0" value={f.stipend_amount} onChange={set('stipend_amount')} />
              <Input label="Start date" type="date" required min={todayStr()} value={f.start_date} onChange={set('start_date')} />
              <Input label="End date" type="date" required min={f.start_date || todayStr()} value={f.end_date} onChange={set('end_date')} />
              {carry.length > 0 && (
                <Select label="Carry days over from" value={f.carry_from} onChange={set('carry_from')} hint="Completed days from the interrupted placement count towards attendance.">
                  <option value="">Don't carry over</option>{carry.map((x) => <option key={x.value} value={x.value}>{x.label}</option>)}
                </Select>
              )}
            </div>
            <Textarea label="How was the placement verified?" required rows={2} value={f.verification} onChange={set('verification')} placeholder="e.g. Signed offer letter from the company HR, checked by phone on 10 Dec" />
            {o.students.length === 0 && <Alert tone="amber" title="No students available">Every active student already has a live internship.</Alert>}
          </div>
        )}
      </Loadable>
    </Modal>
  )
}

export default function AdminInternships() {
  const state = useApi('/admin/internships')
  const [tab, setTab] = useState('all')
  const [adding, setAdding] = useState(false)
  const navigate = useNavigate()
  return (
    <>
      <PageHeader title="Internships" subtitle="All placements across companies. Click a row to open it." actions={<Button icon={Plus} onClick={() => setAdding(true)}>Add placement</Button>} />
      <Loadable state={state}>
        {(d) => {
          const g = { all: d.internships, awaiting: d.internships.filter((i) => i.status === 'awaiting_mentor'), live: d.internships.filter((i) => ['onboarding', 'active', 'on_hold', 'extended'].includes(i.status)), ending: d.internships.filter((i) => ['pending_completion', 'completed'].includes(i.status)) }
          return (
            <>
              <Tabs className="mb-4" value={tab} onChange={setTab} tabs={[{ key: 'all', label: 'All', count: g.all.length }, { key: 'awaiting', label: 'Awaiting mentor', count: g.awaiting.length }, { key: 'live', label: 'In progress', count: g.live.length }, { key: 'ending', label: 'Completion', count: g.ending.length }]} />
              <DataTable filename="internships" rows={g[tab]} onRowClick={(i) => navigate(`/admin/internships/${i.id}`)}
                columns={[
                  { key: 'student_name', header: 'Student', render: (i) => <div><p className="font-medium text-slate-900">{i.student_name}</p><p className="text-xs text-slate-500">{i.university}</p></div> },
                  { key: 'company_name', header: 'Company', render: (i) => <div><p>{i.company_name}</p><p className="text-xs text-slate-500">{i.posting_title}</p></div> },
                  { key: 'mentor_name', header: 'Mentor', render: (i) => i.mentor_name || (i.days_waiting > 5 ? <Badge tone="red">Waiting {i.days_waiting} days</Badge> : <span className="text-slate-400">Not assigned</span>) },
                  { key: 'start_date', header: 'Start', render: (i) => fmtDate(i.start_date) },
                  { key: 'end_date', header: 'End', render: (i) => fmtDate(i.end_date) },
                  { key: 'status', header: 'Status', render: (i) => <StatusBadge status={i.status} /> },
                ]} />
            </>
          )
        }}
      </Loadable>
      <PlacementModal open={adding} onClose={() => setAdding(false)} onDone={(id) => navigate(`/admin/internships/${id}`)} />
    </>
  )
}
