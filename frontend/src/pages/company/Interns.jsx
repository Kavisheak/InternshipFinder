import { GraduationCap } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Button, EmptyState, Loadable, PageHeader, StatusBadge } from '../../components/ui'
import { RiskBadge } from '../../components/internship/shared'
import DataTable from '../../components/DataTable'

export default function Interns() {
  const state = useApi('/company/internships?metrics=1')
  const navigate = useNavigate()
  return (
    <>
      <PageHeader title="Interns" subtitle="Everyone who accepted an offer at your company. Click a row to open the intern's workspace." />
      <Loadable state={state}>
        {(d) => (
          <DataTable filename="interns" rows={d.internships} onRowClick={(i) => navigate(`/company/interns/${i.id}`)}
            empty={<EmptyState icon={GraduationCap} title="No interns yet" text="Interns appear here when a student accepts your offer." />}
            columns={[
              { key: 'student_name', header: 'Intern', render: (i) => <div><p className="font-medium text-slate-900">{i.student_name}</p><p className="text-xs text-slate-500">{i.student_email}</p></div> },
              { key: 'posting_title', header: 'Posting', render: (i) => <div><p>{i.posting_title}</p><p className="text-xs text-slate-500">{i.department}</p></div> },
              { key: 'mentor', header: 'Mentor', render: (i) => i.mentor ? i.mentor.name : <Button size="sm" variant="soft" to="/company/mentors" onClick={(e) => e.stopPropagation()}>Assign</Button>, sort: (i) => i.mentor?.name, csv: (i) => i.mentor?.name },
              { key: 'dates', header: 'Dates', render: (i) => <span className="whitespace-nowrap text-xs">{fmtDate(i.start_date)} – {fmtDate(i.end_date)}</span>, sort: (i) => i.start_date, csv: (i) => `${i.start_date} - ${i.end_date}` },
              { key: 'attendance', header: 'Attendance', render: (i) => (i.metrics ? `${i.metrics.attendance_percent}%` : '—'), sort: (i) => i.metrics?.attendance_percent ?? -1, csv: (i) => i.metrics?.attendance_percent },
              { key: 'tasks', header: 'Tasks', render: (i) => (i.metrics ? `${i.metrics.task_percent}%` : '—'), sort: (i) => i.metrics?.task_percent ?? -1, csv: (i) => i.metrics?.task_percent },
              { key: 'risk', header: 'Health', render: (i) => (i.metrics && ['active', 'extended'].includes(i.status) ? <RiskBadge risk={i.metrics.risk} /> : i.final_score != null ? <span className="text-sm">Score {i.final_score}</span> : '—'), sort: (i) => ({ red: 3, amber: 2, green: 1 })[i.metrics?.risk] ?? 0, csv: (i) => i.metrics?.risk },
              { key: 'status', header: 'Status', render: (i) => <StatusBadge status={i.status} /> },
            ]} />
        )}
      </Loadable>
    </>
  )
}
