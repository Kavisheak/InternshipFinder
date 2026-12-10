import { GraduationCap } from 'lucide-react'
import { useApi } from '../../lib/api'
import { Button, Card, EmptyState, Loadable, PageHeader } from '../../components/ui'
import Workspace from '../../components/internship/Workspace'

export default function Internship() {
  const state = useApi('/student/internship')
  return (
    <Loadable state={state}>
      {({ internship }) =>
        internship ? <Workspace id={internship.id} /> : (
          <>
            <PageHeader title="My internship" subtitle="Everything about your placement in one place." />
            <Card><EmptyState icon={GraduationCap} title="No internship yet" text="Once you accept an offer, your internship workspace appears here." action={<Button to="/student/browse">Browse internships</Button>} /></Card>
          </>
        )
      }
    </Loadable>
  )
}
