import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { BadgeCheck, GraduationCap, Search, ShieldAlert, ShieldX } from 'lucide-react'
import { api } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Button, Input, Spinner } from '../../components/ui'

const VIEW = {
  valid: [BadgeCheck, 'Valid certificate', 'border-emerald-200 bg-emerald-50 text-emerald-800'],
  revoked: [ShieldX, 'This certificate has been revoked', 'border-rose-200 bg-rose-50 text-rose-800'],
  superseded: [ShieldAlert, 'This certificate was replaced by a newer version', 'border-amber-200 bg-amber-50 text-amber-900'],
  not_found: [ShieldX, 'No certificate found with this number', 'border-slate-200 bg-slate-50 text-slate-700'],
}

/** Public page: anyone can check a certificate number (no sign-in). Shows only what is printed on the certificate. */
export default function Verify() {
  const { number } = useParams()
  const navigate = useNavigate()
  const [q, setQ] = useState(number || '')
  const [res, setRes] = useState(null)
  const [loading, setLoading] = useState(false)
  useEffect(() => {
    if (!number) return
    let live = true
    setLoading(true)
    api.get(`/verify/${encodeURIComponent(number)}`, { silent: true }).then((d) => live && setRes(d.result)).catch(() => live && setRes({ status: 'not_found', number })).finally(() => live && setLoading(false))
    return () => { live = false }
  }, [number])
  const v = res && VIEW[res.status]
  const Icon = v?.[0]
  return (
    <div className="min-h-screen bg-gradient-to-b from-brand-50 to-white">
      <header className="mx-auto flex max-w-3xl items-center gap-2 px-6 py-6">
        <Link to="/" className="flex items-center gap-2"><div className="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-500 text-white"><GraduationCap className="h-5 w-5" /></div><span className="font-bold text-slate-900">InternFinder</span></Link>
      </header>
      <main className="mx-auto max-w-3xl px-6 pb-16">
        <h1 className="text-3xl font-semibold tracking-tight text-slate-900">Verify a certificate</h1>
        <p className="mt-2 text-slate-600">Enter the number printed on the certificate (for example INT-2026-AB12CD) or scan its QR code.</p>
        <form className="mt-6 flex gap-2" onSubmit={(e) => { e.preventDefault(); if (q.trim()) navigate(`/verify/${q.trim().toUpperCase()}`) }}>
          <Input className="flex-1" aria-label="Certificate number" placeholder="INT-YYYY-XXXXXX" value={q} onChange={(e) => setQ(e.target.value)} icon={Search} />
          <Button type="submit">Verify</Button>
        </form>
        {loading && <div className="mt-10 flex justify-center"><Spinner className="h-7 w-7" /></div>}
        {!loading && v && (
          <div className={`mt-8 rounded-2xl border p-6 ${v[2]}`}>
            <div className="flex items-center gap-3"><Icon className="h-8 w-8" /><p className="text-lg font-semibold">{v[1]}</p></div>
            {res.status !== 'not_found' && (
              <dl className="mt-5 grid gap-4 text-sm text-slate-800 sm:grid-cols-2">
                <div><dt className="text-xs uppercase text-slate-500">Certificate number</dt><dd className="font-mono">{res.number}</dd></div>
                <div><dt className="text-xs uppercase text-slate-500">Type</dt><dd>{res.kind === 'completion' ? 'Certificate of completion' : 'Letter of participation'}</dd></div>
                <div><dt className="text-xs uppercase text-slate-500">Intern</dt><dd className="font-medium">{res.student_name}</dd></div>
                <div><dt className="text-xs uppercase text-slate-500">Company</dt><dd>{res.company_name}</dd></div>
                <div><dt className="text-xs uppercase text-slate-500">Role</dt><dd>{res.title}</dd></div>
                <div><dt className="text-xs uppercase text-slate-500">Period</dt><dd>{fmtDate(res.start_date)} – {fmtDate(res.end_date)}</dd></div>
                <div><dt className="text-xs uppercase text-slate-500">Issued</dt><dd>{fmtDate(res.issued_at)}</dd></div>
                {res.revoked_at && <div><dt className="text-xs uppercase text-slate-500">Revoked</dt><dd>{fmtDate(res.revoked_at)}</dd></div>}
                {res.replacement && <div><dt className="text-xs uppercase text-slate-500">Current version</dt><dd><Link className="font-mono link" to={`/verify/${res.replacement}`}>{res.replacement}</Link></dd></div>}
              </dl>
            )}
          </div>
        )}
      </main>
    </div>
  )
}
