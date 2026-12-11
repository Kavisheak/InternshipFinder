import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Upload } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate, fmtRelative } from '../../lib/format'
import { Alert, Badge, Button, ConfirmDialog, Loadable, Modal, PageHeader, StatusBadge, Tabs, Textarea, useAction } from '../../components/ui'
import DataTable from '../../components/DataTable'
import { useAuth } from '../../context/AuthContext'

/** Bulk student import (spec J): preview a row-by-row report, then import only the valid rows. */
function ImportModal({ open, onClose, onDone }) {
  const [csv, setCsv] = useState('')
  const [report, setReport] = useState(null)
  const [busy, run] = useAction()
  const close = () => { setCsv(''); setReport(null); onClose() }
  const readFile = (f) => f && f.text().then((t) => { setCsv(t); setReport(null) })
  return (
    <Modal open={open} onClose={close} title="Import students" size="lg"
      footer={<>
        <Button variant="secondary" onClick={close}>Cancel</Button>
        {report?.valid > 0
          ? <Button loading={busy} onClick={() => run(() => api.post('/admin/users/import', { csv, commit: true })).then((r) => { if (r) { onDone(); close() } })}>Import {report.valid} valid row{report.valid > 1 ? 's' : ''}</Button>
          : <Button loading={busy} disabled={!csv.trim()} onClick={() => run(() => api.post('/admin/users/import', { csv }), () => null).then((r) => r && setReport(r))}>Check file</Button>}
      </>}>
      <div className="space-y-4">
        <p className="text-sm text-slate-600">Upload a CSV with a header row: <code className="rounded bg-slate-100 px-1">name,email,university,degree</code> (university and degree are optional). Each student gets an email with a link to set their password.</p>
        <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">
          <Upload className="h-4 w-4" />Choose CSV file<input type="file" accept=".csv,text/csv" className="sr-only" onChange={(e) => readFile(e.target.files[0])} />
        </label>
        <Textarea label="Or paste the rows" rows={6} value={csv} onChange={(e) => { setCsv(e.target.value); setReport(null) }} placeholder={'name,email,university\nKamal Perera,kamal@uni.lk,University of Moratuwa'} />
        {report && (
          <>
            <Alert tone={report.invalid ? 'amber' : 'green'} title={`${report.valid} valid, ${report.invalid} with errors`}>{report.invalid ? 'Rows with errors are skipped. Fix them and import again later.' : 'Every row is ready to import.'}</Alert>
            <div className="max-h-64 overflow-auto rounded-lg border border-slate-200">
              <table className="min-w-full text-sm">
                <thead className="sticky top-0 bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th className="px-3 py-2">Row</th><th className="px-3 py-2">Name</th><th className="px-3 py-2">Email</th><th className="px-3 py-2">Result</th></tr></thead>
                <tbody className="divide-y divide-slate-100">
                  {report.rows.map((r) => (
                    <tr key={r.row}><td className="px-3 py-2 text-slate-500">{r.row}</td><td className="px-3 py-2">{r.name || '—'}</td><td className="px-3 py-2">{r.email || '—'}</td>
                      <td className="px-3 py-2">{r.errors.length ? <span className="text-rose-600">{r.errors.join('; ')}</span> : <span className="text-emerald-600">OK</span>}</td></tr>
                  ))}
                </tbody>
              </table>
            </div>
          </>
        )}
      </div>
    </Modal>
  )
}

export default function Users() {
  const state = useApi('/admin/users')
  const { user: me } = useAuth()
  const [params] = useSearchParams()
  const [tab, setTab] = useState(params.get('status') === 'pending' ? 'pending' : 'student')
  const [act, setAct] = useState(null)
  const [importing, setImporting] = useState(false)
  return (
    <>
      <PageHeader title="Users" subtitle="All accounts on the platform." actions={<Button icon={Upload} onClick={() => setImporting(true)}>Import students</Button>} />
      <Loadable state={state}>
        {(d) => {
          const rows = tab === 'all' ? d.users : tab === 'pending' ? d.users.filter((u) => u.status === 'pending') : d.users.filter((u) => u.role === tab)
          const pending = d.users.filter((u) => u.status === 'pending').length
          return (
            <>
              <Tabs className="mb-4" value={tab} onChange={setTab} tabs={[...(pending ? [['pending', 'Waiting for approval']] : []), ['student', 'Students'], ['company', 'Company HR'], ['admin', 'Admins'], ['all', 'All']].map(([k, l]) => ({ key: k, label: l, count: k === 'all' ? d.users.length : k === 'pending' ? pending : d.users.filter((u) => u.role === k).length }))} />
              {tab === 'pending' && <Alert tone="blue" className="mb-4" title="Students outside the institution email domains">Check each person is a real student before approving. They get an email either way.</Alert>}
              <DataTable filename="users" rows={rows}
                columns={[
                  { key: 'name', header: 'Name', render: (u) => <div><p className="font-medium text-slate-900">{u.name}</p><p className="text-xs text-slate-500">{u.email}</p></div> },
                  { key: 'role', header: 'Role', render: (u) => <span className="capitalize">{u.role}</span> },
                  { key: 'org', header: 'University / company', render: (u) => u.university || u.company_name || '—', sort: (u) => u.university || u.company_name, csv: (u) => u.university || u.company_name },
                  { key: 'flags', header: 'Flags', sort: false, render: (u) => <div className="flex flex-wrap gap-1">{u.locked && <Badge tone="amber">Locked</Badge>}{u.no_show_count >= 3 && <Badge tone="red">{u.no_show_count} no-shows</Badge>}</div>, csv: (u) => [u.locked && 'locked', u.no_show_count >= 3 && 'no-shows'].filter(Boolean).join(' ') },
                  { key: 'last_login_at', header: 'Last sign-in', render: (u) => (u.last_login_at ? fmtRelative(u.last_login_at) : 'Never') },
                  { key: 'created_at', header: 'Joined', render: (u) => fmtDate(u.created_at) },
                  { key: 'status', header: 'Status', render: (u) => <StatusBadge status={u.status} /> },
                  { key: 'actions', header: '', sort: false, csv: false, render: (u) => u.id === me.id ? null : (
                    <div className="flex justify-end gap-1">
                      {u.locked && <Button size="sm" variant="ghost" onClick={() => setAct({ u, action: 'unlock', label: 'Unlock' })}>Unlock</Button>}
                      {u.status === 'pending' ? (<>
                        <Button size="sm" variant="success" onClick={() => setAct({ u, action: 'approve', label: 'Approve' })}>Approve</Button>
                        <Button size="sm" variant="ghost" onClick={() => setAct({ u, action: 'reject', label: 'Reject' })}>Reject</Button>
                      </>) : u.status === 'active' ? <Button size="sm" variant="ghost" onClick={() => setAct({ u, action: 'disable', label: 'Disable' })}>Disable</Button> : <Button size="sm" variant="ghost" onClick={() => setAct({ u, action: 'enable', label: 'Enable' })}>Enable</Button>}
                    </div>
                  ) },
                ]} />
            </>
          )
        }}
      </Loadable>
      <ConfirmDialog open={Boolean(act)} onClose={() => setAct(null)} title={act ? `${act.label} ${act.u.name}?` : ''} confirmLabel={act?.label} tone={['disable', 'reject'].includes(act?.action) ? 'danger' : 'primary'}
        message={act?.action === 'disable' ? 'They are signed out and cannot sign in until re-enabled.' : act?.action === 'reject' ? 'They are told by email and cannot sign in.' : null} requireReason={['disable', 'reject'].includes(act?.action)}
        onConfirm={async (reason) => { const r = await api.post(`/admin/users/${act.u.id}/status`, { action: act.action, reason }); state.reload(); return r }} />
      <ImportModal open={importing} onClose={() => setImporting(false)} onDone={state.reload} />
    </>
  )
}
