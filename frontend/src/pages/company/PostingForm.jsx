import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, Plus, Send, Trash2 } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, useApi } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { addDays, todayStr } from '../../lib/format'
import { Alert, Button, Card, Input, PageLoader, PageHeader, Select, StatusBadge, TagInput, Textarea } from '../../components/ui'

const EMPTY = {
  title: '', department_id: '', description: '', responsibilities: '', required_skills: [], preferred_skills: [],
  eligibility_degree: '', eligibility_min_year: '', eligibility_min_gpa: '', seats: 1, mode: 'onsite', location: '',
  duration_weeks: 12, start_date: '', stipend_amount: '', working_hours: '9:00 - 17:00', deadline: addDays(todayStr(), 14), screening_questions: [],
}

export default function PostingForm() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { user } = useAuth()
  const existing = useApi(id ? `/company/postings/${id}` : null)
  const depts = useApi('/company/departments')
  const [f, setF] = useState(id ? null : EMPTY)
  const [busy, setBusy] = useState('')

  useEffect(() => {
    if (existing.data && !f) {
      const p = existing.data.posting
      setF({ ...EMPTY, ...Object.fromEntries(Object.entries(p).map(([k, v]) => [k, v ?? ''])), required_skills: p.required_skills, preferred_skills: p.preferred_skills, screening_questions: p.screening_questions })
    }
  }, [existing.data, f])

  if (id && existing.error) return <Alert tone="red">{existing.error.message}</Alert>
  if (!f) return <PageLoader />

  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const status = existing.data?.posting.status || 'draft'
  const canSubmit = ['draft', 'returned'].includes(status)
  const verified = user.company?.status === 'verified'

  const save = async (andPublish) => {
    setBusy(andPublish ? 'publish' : 'save')
    let pid = id
    try {
      if (id) {
        await api.put(`/company/postings/${id}`, { ...f, _version: existing.data?.posting.version })
        existing.reload()
      }
      else pid = (await api.post('/company/postings', f)).id
      if (andPublish) {
        const r = await api.post(`/company/postings/${pid}/action`, { action: 'submit' })
        toast.success(r.message)
      } else toast.success(id ? 'Posting saved.' : 'Draft saved.')
      navigate('/company/postings')
    } catch (e) {
      toast.error(e.message)
      // the draft was created but publishing failed: continue editing the saved draft
      if (!id && pid) navigate(`/company/postings/${pid}/edit`, { replace: true })
    } finally {
      setBusy('')
    }
  }

  return (
    <>
      <button type="button" onClick={() => navigate('/company/postings')} className="mb-4 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft className="h-4 w-4" />Postings</button>
      <PageHeader title={id ? 'Edit posting' : 'New posting'} subtitle={id ? <StatusBadge status={status} /> : 'Saved as a draft until you publish it.'} />
      {existing.data?.posting.review_comment && status === 'returned' && <Alert className="mb-6" tone="amber" title="Changes requested by the administrator">{existing.data.posting.review_comment}</Alert>}
      {existing.data?.has_applications && <Alert className="mb-6" tone="blue">This posting already has applicants. Changes are visible to new applicants; you can't reduce seats below the number already accepted.</Alert>}
      <form onSubmit={(e) => { e.preventDefault(); save(false) }} className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title="Role">
            <div className="grid gap-4 sm:grid-cols-2">
              <Input className="sm:col-span-2" label="Title" required maxLength={190} value={f.title} onChange={set('title')} placeholder="e.g. Frontend Developer Intern" />
              <Select label="Department" value={f.department_id} onChange={set('department_id')} hint="Used to suggest mentors from the same team.">
                <option value="">None</option>{depts.data?.departments.filter((d) => d.is_active || d.id === Number(f.department_id)).map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </Select>
              <Input label="Seats" type="number" min="1" max="100" required value={f.seats} onChange={set('seats')} />
              <Textarea className="sm:col-span-2" label="Description" required rows={6} value={f.description} onChange={set('description')} />
              <Textarea className="sm:col-span-2" label="Responsibilities" hint="One per line." rows={4} value={f.responsibilities} onChange={set('responsibilities')} />
              <TagInput className="sm:col-span-2" label="Required skills *" value={f.required_skills} onChange={(v) => setF({ ...f, required_skills: v })} />
              <TagInput className="sm:col-span-2" label="Preferred skills" value={f.preferred_skills} onChange={(v) => setF({ ...f, preferred_skills: v })} />
            </div>
          </Card>
          <Card title="Eligibility" subtitle="Students who don't meet these can't apply.">
            <div className="grid gap-4 sm:grid-cols-3">
              <Input label="Degree contains" value={f.eligibility_degree} onChange={set('eligibility_degree')} placeholder="e.g. Computer" />
              <Select label="Minimum year" value={f.eligibility_min_year} onChange={set('eligibility_min_year')}>
                <option value="">Any</option>{[1, 2, 3, 4].map((y) => <option key={y} value={y}>Year {y}+</option>)}
              </Select>
              <Input label="Minimum GPA" type="number" step="0.01" min="0" max="4" value={f.eligibility_min_gpa} onChange={set('eligibility_min_gpa')} />
            </div>
          </Card>
          <Card title="Screening questions" subtitle="Optional. Up to 5 questions every applicant must answer.">
            <div className="space-y-3">
              {f.screening_questions.map((q, i) => (
                <div key={i} className="flex gap-2">
                  <Input className="flex-1" aria-label={`Question ${i + 1}`} value={q} maxLength={300} onChange={(e) => setF({ ...f, screening_questions: f.screening_questions.map((x, j) => (j === i ? e.target.value : x)) })} />
                  <Button variant="ghost" icon={Trash2} aria-label="Remove question" onClick={() => setF({ ...f, screening_questions: f.screening_questions.filter((_, j) => j !== i) })} />
                </div>
              ))}
              {f.screening_questions.length < 5 && <Button size="sm" variant="soft" icon={Plus} onClick={() => setF({ ...f, screening_questions: [...f.screening_questions, ''] })}>Add question</Button>}
            </div>
          </Card>
        </div>
        <div className="space-y-6">
          <Card title="Logistics">
            <div className="space-y-4">
              <Select label="Work mode" value={f.mode} onChange={set('mode')}><option value="onsite">On-site</option><option value="hybrid">Hybrid</option><option value="remote">Remote</option></Select>
              <Input label="Location" value={f.location} onChange={set('location')} placeholder="City" />
              <Input label="Duration (weeks)" type="number" min="1" max="104" value={f.duration_weeks} onChange={set('duration_weeks')} />
              <Input label="Monthly stipend (LKR)" type="number" min="0" value={f.stipend_amount} onChange={set('stipend_amount')} hint="Leave empty for unpaid." />
              <Input label="Working hours" value={f.working_hours} onChange={set('working_hours')} />
            </div>
          </Card>
          <Card title="Dates">
            <div className="space-y-4">
              <Input label="Application deadline" type="date" required min={id ? undefined : todayStr()} value={f.deadline} onChange={set('deadline')} />
              <Input label="Expected start date" type="date" min={f.deadline} value={f.start_date} onChange={set('start_date')} hint="Must be on or after the deadline." />
            </div>
          </Card>
          <div className="flex flex-col gap-2">
            {canSubmit && <Button size="lg" icon={Send} loading={busy === 'publish'} disabled={!verified} onClick={() => save(true)}>{status === 'returned' ? 'Save & resubmit' : 'Save & publish'}</Button>}
            {canSubmit && !verified && <p className="text-center text-xs text-amber-700">Publishing unlocks once your company is verified.</p>}
            <Button size="lg" type="submit" variant={canSubmit ? 'secondary' : 'primary'} loading={busy === 'save'}>{canSubmit ? 'Save draft' : 'Save changes'}</Button>
          </div>
        </div>
      </form>
    </>
  )
}
