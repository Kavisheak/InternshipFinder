import { useState } from 'react'
import { api, useApi } from '../../lib/api'
import { fmtDate, fmtRelative } from '../../lib/format'
import { Badge, Button, ConfirmDialog, Loadable, PageHeader, StatusBadge, Tabs } from '../../components/ui'
import DataTable from '../../components/DataTable'
import { useAuth } from '../../context/AuthContext'

export default function Users() {
  const state = useApi('/admin/users')
  const { user: me } = useAuth()
  const [tab, setTab] = useState('student')
  const [act, setAct] = useState(null)
  return (
    <>
      <PageHeader title="Users" subtitle="All accounts on the platform." />
      <Loadable state={state}>
        {(d) => {
          const rows = tab === 'all' ? d.users : d.users.filter((u) => u.role === tab)
          return (
            <>
              <Tabs className="mb-4" value={tab} onChange={setTab} tabs={[['student', 'Students'], ['company', 'Company HR'], ['admin', 'Admins'], ['all', 'All']].map(([k, l]) => ({ key: k, label: l, count: k === 'all' ? d.users.length : d.users.filter((u) => u.role === k).length }))} />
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
                      {u.status === 'active' ? <Button size="sm" variant="ghost" onClick={() => setAct({ u, action: 'disable', label: 'Disable' })}>Disable</Button> : <Button size="sm" variant="ghost" onClick={() => setAct({ u, action: 'enable', label: 'Enable' })}>Enable</Button>}
                    </div>
                  ) },
                ]} />
            </>
          )
        }}
      </Loadable>
      <ConfirmDialog open={Boolean(act)} onClose={() => setAct(null)} title={act ? `${act.label} ${act.u.name}?` : ''} confirmLabel={act?.label} tone={act?.action === 'disable' ? 'danger' : 'primary'}
        message={act?.action === 'disable' ? 'They are signed out and cannot sign in until re-enabled.' : null} requireReason={act?.action === 'disable'}
        onConfirm={async (reason) => { const r = await api.post(`/admin/users/${act.u.id}/status`, { action: act.action, reason }); state.reload(); return r }} />
    </>
  )
}
