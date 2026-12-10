import { useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { ClipboardList, Star } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Button, ConfirmDialog, EmptyState, Loadable, PageHeader, Select, StatusBadge, Tabs } from '../../components/ui'
import DataTable from '../../components/DataTable'

const STAGES = [
  ['new', 'New', ['submitted', 'under_review']],
  ['shortlisted', 'Shortlisted', ['shortlisted']],
  ['interview', 'Interview', ['interview_scheduled', 'interviewed', 'no_show']],
  ['decision', 'Selected / waitlist', ['selected', 'waitlisted']],
  ['offer', 'Offers', ['offer_issued', 'offer_accepted']],
  ['closed', 'Closed', ['rejected', 'withdrawn', 'auto_closed', 'offer_declined', 'offer_expired', 'offer_withdrawn', 'offer_revoked']],
]

export default function Applications() {
  const [params, setParams] = useSearchParams()
  const posting = params.get('posting') || ''
  const state = useApi('/company/applications' + (posting ? `?posting=${posting}` : ''))
  const postings = useApi('/company/postings')
  const navigate = useNavigate()
  const [tab, setTab] = useState('new')
  const [selected, setSelected] = useState([])
  const [bulk, setBulk] = useState(null)

  const grouped = useMemo(() => {
    const rows = state.data?.applications || []
    return Object.fromEntries([...STAGES.map(([k, , st]) => [k, rows.filter((a) => st.includes(a.status))]), ['all', rows]])
  }, [state.data])

  return (
    <>
      <PageHeader title="Applications" subtitle="Review candidates and move them through your pipeline."
        actions={
          <Select aria-label="Filter by posting" className="w-64" value={posting} onChange={(e) => { setSelected([]); setParams(e.target.value ? { posting: e.target.value } : {}) }}>
            <option value="">All postings</option>
            {postings.data?.postings.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}
          </Select>
        } />
      <Loadable state={state}>
        {() => (
          <>
            <Tabs className="mb-4" value={tab} onChange={(t) => { setTab(t); setSelected([]) }} tabs={[...STAGES.map(([k, l]) => ({ key: k, label: l, count: grouped[k].length })), { key: 'all', label: 'All', count: grouped.all.length }]} />
            <DataTable filename="applications" rows={grouped[tab]} onRowClick={(a) => navigate(`/company/applications/${a.id}`)}
              selectable={['new', 'shortlisted'].includes(tab)} selected={selected} onSelect={setSelected}
              toolbar={selected.length > 0 && (
                <>
                  <span className="text-xs text-slate-500">{selected.length} selected</span>
                  {tab === 'new' && <Button size="sm" variant="soft" onClick={() => setBulk('shortlisted')}>Shortlist</Button>}
                  <Button size="sm" variant="danger-soft" onClick={() => setBulk('rejected')}>Reject</Button>
                </>
              )}
              empty={<EmptyState icon={ClipboardList} title="No applications in this stage" />}
              columns={[
                { key: 'student_name', header: 'Candidate', render: (a) => <div><p className="font-medium text-slate-900">{a.student_name}</p><p className="text-xs text-slate-500">{a.email}</p></div> },
                { key: 'posting_title', header: 'Posting' },
                { key: 'university', header: 'Education', render: (a) => <div><p>{a.university || '—'}</p><p className="text-xs text-slate-500">{a.degree}{a.year_of_study ? ` · Year ${a.year_of_study}` : ''}</p></div> },
                { key: 'gpa', header: 'GPA', render: (a) => a.gpa?.toFixed(2) ?? '—' },
                { key: 'rating', header: 'Rating', render: (a) => a.rating ? <span className="inline-flex items-center gap-0.5 text-amber-500">{a.rating}<Star className="h-3.5 w-3.5 fill-current" /></span> : '—' },
                { key: 'applied_at', header: 'Applied', render: (a) => fmtDate(a.applied_at) },
                { key: 'status', header: 'Status', render: (a) => <StatusBadge status={a.status} /> },
              ]} />
          </>
        )}
      </Loadable>
      <ConfirmDialog open={Boolean(bulk)} onClose={() => setBulk(null)} title={bulk === 'rejected' ? `Reject ${selected.length} candidate(s)?` : `Shortlist ${selected.length} candidate(s)?`}
        tone={bulk === 'rejected' ? 'danger' : 'primary'} confirmLabel={bulk === 'rejected' ? 'Reject' : 'Shortlist'} requireReason={bulk === 'rejected'} reasonLabel="Reason (shared with the students)"
        message={bulk === 'rejected' ? 'Each student is notified by email with your reason.' : 'The students are notified that they made the shortlist.'}
        onConfirm={async (reason) => { const r = await api.post('/company/applications/bulk-status', { ids: selected, status: bulk, reason }); setSelected([]); state.reload(); return r }} />
    </>
  )
}
