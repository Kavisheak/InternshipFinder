import { useCallback, useEffect, useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import toast from 'react-hot-toast'
import { api } from '../../lib/api'
import { fmtDateTime } from '../../lib/format'
import { PageHeader, Select } from '../../components/ui'
import { WsBadge } from '../../components/internship/shared'
import DataTable from '../../components/DataTable'

/** Certificate register for admins (all companies) or company HR (own interns). */
export default function CertificateRegistry({ role }) {
  const base = role === 'admin' ? '/admin' : '/company'
  const navigate = useNavigate()
  const [query, setQuery] = useState({ q: '', sort: 'issued_at', dir: 'desc', page: 1, per_page: 25 })
  const [status, setStatus] = useState('')
  const [data, setData] = useState({ certificates: [], total: 0 })
  const [loading, setLoading] = useState(true)
  const qs = useCallback((extra = {}) => {
    const p = new URLSearchParams()
    Object.entries({ ...query, status, ...extra }).forEach(([k, v]) => v !== '' && v !== null && p.set(k, v))
    return p.toString()
  }, [query, status])
  useEffect(() => {
    setLoading(true)
    api.get(`${base}/certificates?${qs()}`).then(setData).catch((e) => toast.error(e.message)).finally(() => setLoading(false))
  }, [qs, base])
  const server = useMemo(() => ({ total: data.total, query, setQuery, exportAll: async () => (await api.get(`${base}/certificates?${qs({ export: 'csv' })}`)).certificates }), [data.total, query, qs, base])
  return (
    <>
      <PageHeader title="Certificates" subtitle="Every certificate and participation letter, with its verification status." />
      <div className="mb-4 max-w-xs">
        <Select label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setQuery({ ...query, page: 1 }) }}>
          <option value="">All</option><option value="issued">Issued</option><option value="generated">Draft</option><option value="revoked">Revoked</option><option value="superseded">Superseded</option>
        </Select>
      </div>
      <DataTable filename="certificates" rows={data.certificates} server={server} loading={loading} searchPlaceholder="Search number, intern, company…"
        onRowClick={(c) => navigate(`${base}/${role === 'admin' ? 'internships' : 'interns'}/${c.internship_id}?tab=certificate`)}
        columns={[
          { key: 'number', header: 'Number', render: (c) => <span className="font-mono text-sm">{c.number}</span> },
          { key: 'student_name', header: 'Intern', render: (c) => <div><p className="font-medium text-slate-900">{c.data.student_name || c.student_name}</p><p className="text-xs text-slate-500">{c.title}</p></div>, csv: (c) => c.data.student_name || c.student_name },
          ...(role === 'admin' ? [{ key: 'company_name', header: 'Company' }] : []),
          { key: 'kind', header: 'Type', sort: false, render: (c) => (c.kind === 'completion' ? 'Completion' : 'Participation') },
          { key: 'issued_at', header: 'Issued', render: (c) => (c.issued_at ? fmtDateTime(c.issued_at) : '—'), csv: (c) => c.issued_at },
          { key: 'verify_count', header: 'Verified', render: (c) => `${c.verify_count}×` },
          { key: 'status', header: 'Status', render: (c) => <WsBadge status={c.status} /> },
        ]} />
    </>
  )
}
