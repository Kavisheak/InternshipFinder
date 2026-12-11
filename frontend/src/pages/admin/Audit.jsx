import { useCallback, useEffect, useMemo, useState } from 'react'
import { api } from '../../lib/api'
import { fmtDateTime } from '../../lib/format'
import { Input, PageHeader, Select } from '../../components/ui'
import DataTable from '../../components/DataTable'
import toast from 'react-hot-toast'

const ENTITIES = ['user', 'company', 'posting', 'application', 'interview', 'offer', 'internship', 'staff', 'settings', 'file', 'route']

export default function Audit() {
  const [query, setQuery] = useState({ q: '', sort: 'created_at', dir: 'desc', page: 1, per_page: 25 })
  const [filters, setFilters] = useState({ entity: '', from: '', to: '' })
  const [data, setData] = useState({ rows: [], total: 0 })
  const [loading, setLoading] = useState(true)

  const qs = useCallback((extra = {}) => {
    const p = new URLSearchParams()
    Object.entries({ ...query, ...filters, ...extra }).forEach(([k, v]) => v !== '' && v !== null && p.set(k, v))
    return p.toString()
  }, [query, filters])

  useEffect(() => {
    setLoading(true)
    api.get(`/admin/audit?${qs()}`).then(setData).catch((e) => toast.error(e.message)).finally(() => setLoading(false))
  }, [qs])

  const server = useMemo(() => ({
    total: data.total, query, setQuery,
    exportAll: async () => (await api.get(`/admin/audit?${qs({ export: 'csv' })}`)).rows,
  }), [data.total, query, qs])

  const setF = (k) => (e) => { setFilters({ ...filters, [k]: e.target.value }); setQuery({ ...query, page: 1 }) }

  return (
    <>
      <PageHeader title="Audit log" subtitle="Every important action: who did what, when and from where." />
      <div className="mb-4 grid gap-3 sm:grid-cols-3">
        <Select label="Entity" value={filters.entity} onChange={setF('entity')}><option value="">All</option>{ENTITIES.map((e) => <option key={e}>{e}</option>)}</Select>
        <Input label="From (UTC)" type="date" value={filters.from} onChange={setF('from')} />
        <Input label="To (UTC)" type="date" value={filters.to} onChange={setF('to')} />
      </div>
      <DataTable filename="audit-log" rows={data.rows} server={server} loading={loading} searchPlaceholder="Search action, user, IP…"
        columns={[
          { key: 'created_at', header: 'When', render: (r) => <span className="whitespace-nowrap">{fmtDateTime(r.at)}</span>, csv: (r) => r.at },
          { key: 'user', header: 'User', render: (r) => <div><p>{r.user}</p><p className="text-xs capitalize text-slate-500">{r.role || 'system'}</p></div>, csv: (r) => r.user },
          { key: 'action', header: 'Action', render: (r) => <span className="font-medium">{r.action.replace(/_/g, ' ')}</span>, csv: (r) => r.action },
          { key: 'entity', header: 'Entity', render: (r) => `${r.entity}${r.entity_id ? ` #${r.entity_id}` : ''}`, csv: (r) => `${r.entity} ${r.entity_id ?? ''}` },
          { key: 'change', header: 'Change', sort: false, render: (r) => <span className="block max-w-xs truncate font-mono text-xs text-slate-500" title={`${r.old_value || ''} → ${r.new_value || ''}`}>{r.new_value || ''}</span>, csv: (r) => `${r.old_value || ''} -> ${r.new_value || ''}` },
          { key: 'ip', header: 'IP', sort: false, render: (r) => <span className="font-mono text-xs">{r.ip}</span> },
        ]} />
    </>
  )
}
