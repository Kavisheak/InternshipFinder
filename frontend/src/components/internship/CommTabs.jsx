import { useState } from 'react'
import { Flag, Gavel } from 'lucide-react'
import { useApi } from '../../lib/api'
import { Button, Card, EmptyState, Loadable } from '../ui'
import { CaseList, DisputeModal, ReportProblemModal } from '../comm/cases'
import { MessagesTab as Chat } from '../../pages/shared/Messages'
import { useWs } from './shared'

export function MessagesTab() {
  const { i } = useWs()
  return <Chat internshipId={i.id} />
}

/** Disputes on this internship, plus the viewer's own confidential reports about it. */
export function DisputesTab() {
  const { i, viewer, reload: reloadWs } = useWs()
  const state = useApi(`/internships/${i.id}/disputes`)
  const [dispute, setDispute] = useState(false)
  const [report, setReport] = useState(false)
  const done = () => { state.reload(); reloadWs() }
  return (
    <Loadable state={state}>
      {(d) => (
        <div className="space-y-6">
          <Card
            title="Disputes and reports"
            subtitle={viewer === 'student'
              ? `Disagree with an evaluation, an attendance record or a termination? Raise a dispute. HR responds first; you can appeal their decision to the admin within ${d.window_days} days.`
              : viewer === 'admin' ? 'All disputes on this internship and any problem reports about it.' : 'Disputes raised by the intern. Confidential problem reports are only visible to the admin.'}
            actions={<>
              {d.can_dispute && <Button icon={Gavel} onClick={() => setDispute(true)}>Raise a dispute</Button>}
              {d.can_report && <Button variant="danger-soft" icon={Flag} onClick={() => setReport(true)}>Report a problem</Button>}
            </>}
          >
            <CaseList cases={d.cases} role={viewer === 'student' ? 'student' : viewer}
              empty={<EmptyState icon={Gavel} title="No disputes" text={viewer === 'student' ? 'Nothing is under dispute.' : 'The intern has not raised any disputes.'} />} />
          </Card>
          <DisputeModal open={dispute} onClose={() => setDispute(false)} internshipId={i.id} disputable={d.disputable} windowDays={d.window_days} onDone={done} />
          <ReportProblemModal open={report} onClose={() => setReport(false)} internshipId={i.id} categories={d.issue_categories} onDone={done} />
        </div>
      )}
    </Loadable>
  )
}
