import { useCallback, useEffect, useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import toast from 'react-hot-toast'
import { Flag } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate, fmtRelative } from '../../lib/format'
import { useAuth } from '../../context/AuthContext'
import { Badge, Button, Loadable, PageHeader, Select } from '../../components/ui'
import DataTable from '../../components/DataTable'
import { CaseBadge, CaseList, ReportProblemModal } from '../../components/comm/cases'
import { OUTCOME_TONE, caseLink } from '../../components/comm/caseMeta'

/** Company disputes queue (role=company) or the admin queue of disputes and problem reports (role=admin). */
export default function CaseQueue({ role }) {
  const navigate = useNavigate()
  const admin = role === 'admin'
  const [query, setQuery] = useState({ q: '', sort: '', dir: '', page: 1, per_page: 25 })
  const [status, setStatus] = useState(admin ? 'action' : 'open')
  const [kind, setKind] = useState('')
  const [data, setData] = useState({ cases: [], total: 0 })
  const [loading, setLoading] = useState(true)
  const path = admin ? '/admin/cases' : '/company/disputes'
  const qs = useCallback((extra = {}) => {
    const p = new URLSearchParams()
    Object.entries({ ...query, status, kind, ...extra }).forEach(([k, v]) => v !== '' && v !== null && p.set(k, v))
    return p.toString()
  }, [query, status, kind])
  useEffect(() => {
    setLoading(true)
    api.get(`${path}?${qs()}`).then(setData).catch((e) => toast.error(e.message)).finally(() => setLoading(false))
  }, [qs, path])
  const server = useMemo(() => ({ total: data.total, query, setQuery, exportAll: async () => (await api.get(`${path}?${qs({ export: 'csv' })}`)).cases }), [data.total, query, qs, path])

  return (
    <>
      <PageHeader title={admin ? 'Disputes & reports' : 'Disputes'}
        subtitle={admin ? 'Escalated disputes and confidential problem reports. Your decision is final and logged on the record.' : 'Disputes raised by your interns. Respond within the deadline or they go to the admin automatically.'} />
      <div className="mb-4 flex flex-wrap gap-3">
        <Select label="Show" value={status} onChange={(e) => { setStatus(e.target.value); setQuery({ ...query, page: 1 }) }} className="w-56">
          {admin && <option value="action">Needs my decision</option>}
          <option value="open">All open</option>
          <option value="escalated">With the admin</option>
          <option value="resolved">Resolved</option>
          <option value="withdrawn">Withdrawn</option>
          <option value="all">Everything</option>
        </Select>
        {admin && (
          <Select label="Type" value={kind} onChange={(e) => { setKind(e.target.value); setQuery({ ...query, page: 1 }) }} className="w-48">
            <option value="">Disputes and reports</option><option value="dispute">Disputes</option><option value="issue">Problem reports</option>
          </Select>
        )}
      </div>
      <DataTable filename={admin ? 'cases' : 'disputes'} rows={data.cases} server={server} loading={loading} searchPlaceholder="Search title, intern, company…"
        onRowClick={(c) => navigate(caseLink(role, c))}
        columns={[
          { key: 'title', header: 'Case', render: (c) => <div><p className="font-medium text-slate-900">{c.title}</p><p className="text-xs text-slate-500">{c.kind === 'dispute' ? 'Dispute' : 'Report'} · {c.category_label}</p></div> },
          { key: 'student_name', header: admin ? 'Raised by' : 'Intern', sort: false, render: (c) => <div><p>{admin ? c.raised_by : c.student_name}</p>{admin && c.company_name && <p className="text-xs text-slate-500">{c.company_name}</p>}</div>, csv: (c) => (admin ? c.raised_by : c.student_name) },
          { key: 'created_at', header: 'Raised', render: (c) => fmtRelative(c.created_at), csv: (c) => c.created_at },
          { key: 'respond_by', header: 'HR deadline', render: (c) => (c.respond_by ? <span className={c.overdue ? 'font-medium text-rose-600' : ''}>{fmtDate(c.respond_by)}</span> : '—'), csv: (c) => c.respond_by },
          { key: 'status', header: 'Status', render: (c) => <div className="flex flex-wrap gap-1"><CaseBadge status={c.status} />{c.outcome && <Badge tone={OUTCOME_TONE[c.outcome]}>{c.outcome_label}</Badge>}</div>, csv: (c) => c.status },
        ]} />
    </>
  )
}

/** The signed-in user's own disputes and reports, plus a general "report a problem" form. */
export function MyCases() {
  const { user } = useAuth()
  const state = useApi('/cases/mine')
  const [open, setOpen] = useState(false)
  const cats = [{ value: 'misconduct', label: 'Misconduct' }, { value: 'harassment', label: 'Harassment' }, { value: 'safety', label: 'Unsafe workplace' },
    { value: 'fraud', label: 'Fraud or scam' }, { value: 'unresponsive', label: 'Unresponsive company or mentor' }, { value: 'other', label: 'Other' }]
  return (
    <>
      <PageHeader title="Disputes & reports" subtitle="Everything you have raised, and its status. Reports are confidential to you and the admin team."
        actions={<Button variant="danger-soft" icon={Flag} onClick={() => setOpen(true)}>Report a problem</Button>} />
      <Loadable state={state}>{(d) => <CaseList cases={d.cases} role={user.role} />}</Loadable>
      <ReportProblemModal open={open} onClose={() => setOpen(false)} categories={cats} onDone={state.reload} />
    </>
  )
}
