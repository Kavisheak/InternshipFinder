import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Badge, Loadable, PageHeader, StatusBadge, Tabs } from '../../components/ui'
import DataTable from '../../components/DataTable'

export default function AdminInternships() {
  const state = useApi('/admin/internships')
  const [tab, setTab] = useState('all')
  const navigate = useNavigate()
  return (
    <>
      <PageHeader title="Internships" subtitle="All placements across companies. Click a row to open it." />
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
                  { key: 'mentor_name', header: 'Mentor', render: (i) => i.mentor_name || (i.days_waiting > 7 ? <Badge tone="red">Waiting {i.days_waiting} days</Badge> : <span className="text-slate-400">Not assigned</span>) },
                  { key: 'start_date', header: 'Start', render: (i) => fmtDate(i.start_date) },
                  { key: 'end_date', header: 'End', render: (i) => fmtDate(i.end_date) },
                  { key: 'status', header: 'Status', render: (i) => <StatusBadge status={i.status} /> },
                ]} />
            </>
          )
        }}
      </Loadable>
    </>
  )
}
