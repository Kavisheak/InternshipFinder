import { useEffect, useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Search, SlidersHorizontal, X } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, useApi } from '../../lib/api'
import { Button, Card, EmptyState, ErrorState, Input, PageHeader, Select, Spinner } from '../../components/ui'
import PostingCard from '../../components/PostingCard'

const FIELDS = ['q', 'mode', 'location', 'skill', 'paid', 'max_weeks', 'sort']

export default function Browse() {
  const [params, setParams] = useSearchParams()
  const [q, setQ] = useState(params.get('q') || '')
  const [showFilters, setShowFilters] = useState(false)
  const path = useMemo(() => {
    const p = new URLSearchParams()
    for (const k of FIELDS) if (params.get(k)) p.set(k, params.get(k))
    return '/student/postings?' + p.toString()
  }, [params])
  const state = useApi(path)
  const profile = useApi('/student/profile')
  const mySkills = profile.data?.profile.skills || []

  useEffect(() => {
    const t = setTimeout(() => {
      if ((params.get('q') || '') !== q) update('q', q)
    }, 350)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [q])

  function update(k, v) {
    const next = new URLSearchParams(params)
    if (v) next.set(k, v)
    else next.delete(k)
    setParams(next, { replace: true })
  }

  const toggleSave = async (p) => {
    try {
      const r = await api.post(`/student/postings/${p.id}/bookmark`)
      state.setData((d) => ({ ...d, postings: d.postings.map((x) => (x.id === p.id ? { ...x, saved: r.saved } : x)) }))
      toast.success(r.saved ? 'Saved' : 'Removed from saved')
    } catch (e) {
      toast.error(e.message)
    }
  }

  const active = FIELDS.filter((k) => k !== 'q' && k !== 'sort' && params.get(k)).length

  return (
    <>
      <PageHeader title="Browse internships" subtitle="Open internships from verified companies." />
      <Card className="mb-6" bodyClassName="p-4">
        <div className="flex flex-wrap gap-3">
          <Input className="min-w-[16rem] flex-1" icon={Search} placeholder="Search by title, company or skill" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search internships" />
          <Select className="w-44" aria-label="Sort" value={params.get('sort') || 'newest'} onChange={(e) => update('sort', e.target.value === 'newest' ? '' : e.target.value)}>
            <option value="newest">Newest first</option>
            <option value="deadline">Deadline soonest</option>
            <option value="stipend">Highest stipend</option>
          </Select>
          <Button variant={showFilters || active ? 'soft' : 'secondary'} icon={SlidersHorizontal} onClick={() => setShowFilters((s) => !s)}>Filters{active ? ` (${active})` : ''}</Button>
        </div>
        {showFilters && (
          <div className="mt-4 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2 lg:grid-cols-5">
            <Select label="Work mode" value={params.get('mode') || ''} onChange={(e) => update('mode', e.target.value)}>
              <option value="">Any</option><option value="onsite">On-site</option><option value="remote">Remote</option><option value="hybrid">Hybrid</option>
            </Select>
            <Input label="Location" placeholder="e.g. Colombo" defaultValue={params.get('location') || ''} onBlur={(e) => update('location', e.target.value.trim())} />
            <Input label="Skill" placeholder="e.g. React" defaultValue={params.get('skill') || ''} onBlur={(e) => update('skill', e.target.value.trim())} />
            <Select label="Stipend" value={params.get('paid') || ''} onChange={(e) => update('paid', e.target.value)}>
              <option value="">Any</option><option value="1">Paid only</option><option value="0">Unpaid</option>
            </Select>
            <Select label="Max duration" value={params.get('max_weeks') || ''} onChange={(e) => update('max_weeks', e.target.value)}>
              <option value="">Any</option><option value="8">Up to 8 weeks</option><option value="12">Up to 12 weeks</option><option value="26">Up to 6 months</option>
            </Select>
            {active > 0 && (
              <div className="sm:col-span-2 lg:col-span-5">
                <Button size="sm" variant="ghost" icon={X} onClick={() => { setQ(''); setParams({}, { replace: true }) }}>Clear all filters</Button>
              </div>
            )}
          </div>
        )}
      </Card>

      {state.loading && !state.data ? <div className="flex justify-center py-16"><Spinner className="h-7 w-7" /></div>
        : state.error ? <ErrorState error={state.error} onRetry={state.reload} />
        : state.data.postings.length === 0 ? <Card><EmptyState icon={Search} title="No internships match" text="Try removing some filters or searching for something else." /></Card>
        : (
          <>
            <p className="mb-3 text-sm text-slate-500">{state.data.postings.length} internship{state.data.postings.length === 1 ? '' : 's'}</p>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
              {state.data.postings.map((p) => <PostingCard key={p.id} posting={p} onToggleSave={toggleSave} mySkills={mySkills} />)}
            </div>
          </>
        )}
    </>
  )
}
