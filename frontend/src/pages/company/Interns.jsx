import { GraduationCap } from 'lucide-react'
import { useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Button, EmptyState, Loadable, PageHeader, StatusBadge } from '../../components/ui'
import DataTable from '../../components/DataTable'

export default function Interns() {
  const state = useApi('/company/internships')
  return (
    <>
      <PageHeader title="Interns" subtitle="Everyone who accepted an offer at your company." />
      <Loadable state={state}>
        {(d) => (
          <DataTable filename="interns" rows={d.internships} empty={<EmptyState icon={GraduationCap} title="No interns yet" text="Interns appear here when a student accepts your offer." />}
            columns={[
              { key: 'student_name', header: 'Intern', render: (i) => <div><p className="font-medium text-slate-900">{i.student_name}</p><p className="text-xs text-slate-500">{i.student_email}</p></div> },
              { key: 'university', header: 'University' },
              { key: 'posting_title', header: 'Posting', render: (i) => <div><p>{i.posting_title}</p><p className="text-xs text-slate-500">{i.department}</p></div> },
              { key: 'mentor', header: 'Mentor', render: (i) => i.mentor ? i.mentor.name : <Button size="sm" variant="soft" to="/company/mentors">Assign</Button>, sort: (i) => i.mentor?.name, csv: (i) => i.mentor?.name },
              { key: 'start_date', header: 'Start', render: (i) => fmtDate(i.start_date) },
              { key: 'end_date', header: 'End', render: (i) => fmtDate(i.end_date) },
              { key: 'status', header: 'Status', render: (i) => <StatusBadge status={i.status} /> },
            ]} />
        )}
      </Loadable>
    </>
  )
}
