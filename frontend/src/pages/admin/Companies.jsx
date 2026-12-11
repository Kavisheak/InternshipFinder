import { useState } from 'react'
import { Building2, ExternalLink, FileText } from 'lucide-react'
import { api, fileUrl, useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Badge, Button, ConfirmDialog, DefinitionList, EmptyState, Loadable, Modal, PageHeader, StatusBadge, Tabs } from '../../components/ui'
import DataTable from '../../components/DataTable'

const ACTIONS = {
  pending: [['verified', 'Verify', 'success'], ['rejected', 'Reject', 'danger']],
  rejected: [['pending', 'Move back to pending', 'primary']],
  verified: [['suspended', 'Suspend', 'danger'], ['deactivated', 'Deactivate', 'danger']],
  suspended: [['verified', 'Reinstate', 'success'], ['deactivated', 'Deactivate', 'danger']],
}
const NOTE = {
  verified: 'The company can publish postings and hire.',
  rejected: 'The company is told why and can resubmit.',
  suspended: 'Their postings are hidden and active internships are put on hold.',
  deactivated: 'Postings close and active internships are put on hold. This is permanent.',
  pending: 'The company returns to the verification queue.',
}

export default function Companies() {
  const state = useApi('/admin/companies')
  const [tab, setTab] = useState('pending')
  const [view, setView] = useState(null)
  const [act, setAct] = useState(null)
  return (
    <>
      <PageHeader title="Companies" subtitle="Verify new companies and manage their status." />
      <Loadable state={state}>
        {(d) => {
          const by = (s) => d.companies.filter((c) => c.status === s)
          const rows = tab === 'all' ? d.companies : by(tab)
          return (
            <>
              <Tabs className="mb-4" value={tab} onChange={setTab} tabs={[...['pending', 'verified', 'rejected', 'suspended', 'deactivated'].map((s) => ({ key: s, label: s[0].toUpperCase() + s.slice(1), count: by(s).length })), { key: 'all', label: 'All', count: d.companies.length }]} />
              <DataTable filename="companies" rows={rows} onRowClick={setView} empty={<EmptyState icon={Building2} title="No companies here" />}
                columns={[
                  { key: 'name', header: 'Company', render: (c) => <div><p className="font-medium text-slate-900">{c.name}</p><p className="text-xs text-slate-500">{c.industry || '—'} · {c.city || '—'}</p></div> },
                  { key: 'registration_no', header: 'Reg. no.' },
                  { key: 'owner_email', header: 'HR contact', render: (c) => <div><p>{c.owner_name}</p><p className="text-xs text-slate-500">{c.owner_email}</p></div> },
                  { key: 'live_postings', header: 'Live postings' },
                  { key: 'warnings', header: 'Warnings', render: (c) => (c.warnings ? <Badge tone={c.warnings >= 2 ? 'red' : 'amber'}>{c.warnings >= 2 ? `Flagged · ${c.warnings}` : c.warnings}</Badge> : '—') },
                  { key: 'created_at', header: 'Registered', render: (c) => fmtDate(c.created_at) },
                  { key: 'status', header: 'Status', render: (c) => <StatusBadge status={c.status} /> },
                ]} />
            </>
          )
        }}
      </Loadable>
      {view && (
        <Modal open onClose={() => setView(null)} size="lg" title={view.name} subtitle={<StatusBadge status={view.status} />}
          footer={(ACTIONS[view.status] || []).map(([to, label, tone]) => <Button key={to} variant={tone === 'danger' ? 'danger-soft' : tone} onClick={() => setAct({ c: view, to, label, tone })}>{label}</Button>)}>
          <DefinitionList items={[
            ['Registration no.', view.registration_no], ['Industry', view.industry], ['City', view.city],
            ['Website', view.website ? <a href={view.website} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 link">{view.website}<ExternalLink className="h-3 w-3" /></a> : null],
            ['HR contact', `${view.owner_name} (${view.owner_email})`], ['Registered', fmtDate(view.created_at)],
            ['Live postings', view.live_postings], ['Active interns', view.active_interns],
          ]} />
          {view.about && <p className="prose-text mt-5">{view.about}</p>}
          <div className="mt-5">{view.registration_doc_file_id ? <a href={fileUrl(view.registration_doc_file_id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 text-sm link"><FileText className="h-4 w-4" />View registration document</a> : <p className="text-sm text-slate-500">No registration document uploaded.</p>}</div>
          {view.status_reason && <p className="mt-4 text-sm text-slate-600">Last reason: {view.status_reason}</p>}
        </Modal>
      )}
      <ConfirmDialog open={Boolean(act)} onClose={() => setAct(null)} title={act ? `${act.label} ${act.c.name}?` : ''} confirmLabel={act?.label} tone={act?.tone}
        message={act && NOTE[act.to]} requireReason={act && ['rejected', 'suspended', 'deactivated'].includes(act.to)} reason={act && !['rejected', 'suspended', 'deactivated'].includes(act.to)}
        reasonLabel={act && ['rejected', 'suspended', 'deactivated'].includes(act.to) ? 'Reason (sent to the company)' : 'Note (optional)'}
        onConfirm={async (reason) => { const r = await api.post(`/admin/companies/${act.c.id}/status`, { status: act.to, reason }); setView(null); state.reload(); return r }} />
    </>
  )
}
