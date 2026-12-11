import { useMemo } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { ArrowLeft } from 'lucide-react'
import { useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Avatar, CompanyLogo, Loadable, StatusBadge, Tabs } from '../ui'
import { WsContext, RiskBadge } from './shared'
import { AttendanceTab, LeaveTab, OnboardingTab, OverviewTab } from './DailyTabs'
import { LogsTab, TasksTab } from './WorkTabs'
import { EvaluationsTab, FeedbackTab } from './ReviewTabs'
import { CertificateTab, CompletionTab, ReportTab, RequestsTab } from './ClosingTabs'
import { DisputesTab, MessagesTab } from './CommTabs'

const RUNNING = ['onboarding', 'active', 'on_hold', 'extended', 'pending_completion', 'completed', 'certified', 'incomplete', 'resigned', 'terminated']
const STARTED = ['active', 'on_hold', 'extended', 'pending_completion', 'completed', 'certified', 'incomplete', 'resigned', 'terminated']
const ENDED = ['completed', 'certified', 'incomplete', 'resigned', 'terminated']

function tabsFor(i) {
  const v = i.viewer
  const m = i.metrics
  const t = [{ key: 'overview', label: 'Overview' }]
  if (RUNNING.includes(i.status) && (i.show_onboarding || v !== 'student')) t.push({ key: 'onboarding', label: 'Onboarding', count: (i.show_onboarding && i.onboarding_open) || undefined })
  if (STARTED.includes(i.status)) t.push({ key: 'attendance', label: 'Attendance' })
  if (RUNNING.includes(i.status)) t.push({ key: 'leave', label: 'Leave' })
  if (RUNNING.includes(i.status)) t.push({ key: 'tasks', label: 'Tasks', count: v === 'mentor' ? m.tasks_to_review || undefined : undefined })
  if (STARTED.includes(i.status)) t.push({ key: 'logs', label: 'Daily logs' })
  if (RUNNING.includes(i.status)) t.push({ key: 'feedback', label: 'Feedback' })
  if (STARTED.includes(i.status)) t.push({ key: 'evaluations', label: 'Evaluations' })
  if (STARTED.includes(i.status)) t.push({ key: 'report', label: 'Final report' })
  if ((RUNNING.includes(i.status) || (i.status === 'awaiting_mentor' && v === 'student')) && v !== 'admin') t.push({ key: 'requests', label: 'Requests' })
  if (RUNNING.includes(i.status)) t.push({ key: 'messages', label: 'Messages', count: i.unread_messages || undefined })
  if (RUNNING.includes(i.status)) t.push({ key: 'disputes', label: 'Disputes', count: i.open_disputes || undefined })
  if (v !== 'mentor' && (v !== 'student' || ['pending_completion', ...ENDED].includes(i.status)) && (RUNNING.includes(i.status) || (i.status === 'awaiting_mentor' && v !== 'student')))
    t.push({ key: 'completion', label: i.status === 'awaiting_mentor' || i.status === 'onboarding' ? 'Actions' : 'Completion' })
  if (ENDED.includes(i.status) || i.certificate) t.push({ key: 'certificate', label: v === 'student' ? 'Certificate' : 'Certificate' })
  return t
}

const TAB = { overview: OverviewTab, onboarding: OnboardingTab, attendance: AttendanceTab, leave: LeaveTab, tasks: TasksTab, logs: LogsTab, feedback: FeedbackTab,
  evaluations: EvaluationsTab, report: ReportTab, requests: RequestsTab, completion: CompletionTab, certificate: CertificateTab,
  messages: MessagesTab, disputes: DisputesTab }

/** The full internship workspace. `back` is an optional { to, label } link for staff views. */
export default function Workspace({ id, back }) {
  const state = useApi(`/internships/${id}`)
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') || 'overview'
  const go = (k) => setParams(k === 'overview' ? {} : { tab: k }, { replace: false })
  const ctx = useMemo(() => (state.data ? { i: state.data.internship, viewer: state.data.internship.viewer, reload: state.reload } : null), [state.data, state.reload])

  return (
    <Loadable state={state}>
      {() => {
        const i = ctx.i
        const tabs = tabsFor(i)
        const active = tabs.some((t) => t.key === tab) ? tab : 'overview'
        const Body = TAB[active]
        const staff = i.viewer !== 'student'
        return (
          <WsContext.Provider value={ctx}>
            <div className="mb-6">
              {back && <Link to={back.to} className="mb-3 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-brand-700 print:hidden"><ArrowLeft className="h-4 w-4" />{back.label}</Link>}
              <div className="flex flex-wrap items-center gap-4 print:hidden">
                {staff ? <Avatar name={i.student.name} size="lg" /> : <CompanyLogo name={i.company_name} fileId={i.company_logo} size="lg" />}
                <div className="min-w-0 flex-1">
                  <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{staff ? i.student.name : i.title}</h1>
                  <p className="text-sm text-slate-500">
                    {staff ? `${i.title} · ${i.student.university || i.student.email}` : `${i.company_name}${i.department ? ` · ${i.department}` : ''}`} · {fmtDate(i.start_date)} – {fmtDate(i.end_date)}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  {staff && STARTED.includes(i.status) && !ENDED.includes(i.status) && <RiskBadge risk={i.metrics.risk} />}
                  <StatusBadge status={i.status} />
                </div>
              </div>
            </div>
            <Tabs className="mb-6 print:hidden" tabs={tabs} value={active} onChange={go} />
            <Body go={go} />
          </WsContext.Provider>
        )
      }}
    </Loadable>
  )
}
