import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, Bookmark, BookmarkCheck, Building2, CalendarDays, CheckCircle2, Clock, Flag, Globe, GraduationCap, Lock, MapPin, Users, Wallet } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, drafts, useApi } from '../../lib/api'
import { daysUntil, fmtDate, money, MODE_LABEL } from '../../lib/format'
import { Alert, Button, Card, CompanyLogo, DefinitionList, Loadable, Modal, StatusBadge, Textarea, cx } from '../../components/ui'
import { DeadlineBadge, SkillChips } from '../../components/PostingCard'
import { ReportProblemModal } from '../../components/comm/cases'
import { POSTING_REPORT_CATEGORIES } from '../../components/comm/caseMeta'

function ApplyModal({ open, onClose, posting, hasProfileCv, onDone }) {
  const draftKey = `apply:${posting.id}`
  const [cover, setCoverRaw] = useState(() => drafts.get(draftKey)?.cover || '')
  const [answers, setAnswersRaw] = useState(() => drafts.get(draftKey)?.answers || posting.screening_questions.map(() => ''))
  const setCover = (v) => { setCoverRaw(v); drafts.set(draftKey, { cover: v, answers }) }
  const setAnswers = (v) => { setAnswersRaw(v); drafts.set(draftKey, { cover, answers: v }) }
  const [file, setFile] = useState(null)
  const [busy, setBusy] = useState(false)
  const submit = async (e) => {
    e.preventDefault()
    if (answers.some((a) => !a.trim())) return toast.error('Please answer all screening questions.')
    setBusy(true)
    try {
      let r
      if (file) {
        const fd = new FormData()
        fd.append('cover_letter', cover)
        fd.append('answers', JSON.stringify(answers))
        fd.append('cv', file)
        r = await api.post(`/student/postings/${posting.id}/apply`, fd)
      } else {
        r = await api.post(`/student/postings/${posting.id}/apply`, { cover_letter: cover, answers })
      }
      drafts.clear(draftKey)
      toast.success(r.message)
      onDone()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal open={open} onClose={onClose} size="lg" title={`Apply: ${posting.title}`} subtitle={posting.company_name}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="apply-form" loading={busy}>Submit application</Button></>}>
      <form id="apply-form" onSubmit={submit} className="space-y-5">
        <div>
          <p className="mb-1.5 text-sm font-medium text-slate-700">Resume</p>
          <div className="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
            {hasProfileCv && !file && <p className="flex items-center gap-2 text-slate-700"><CheckCircle2 className="h-4 w-4 text-emerald-500" />Your profile resume will be attached.</p>}
            {file && <p className="flex items-center gap-2 text-slate-700"><CheckCircle2 className="h-4 w-4 text-emerald-500" />{file.name}</p>}
            <label className="mt-2 inline-block cursor-pointer text-sm link">
              {file ? 'Choose a different file' : 'Upload a different resume for this application'}
              <input type="file" accept=".pdf,.docx" className="sr-only" onChange={(e) => {
                const f = e.target.files?.[0]
                if (f && f.size > 5 * 1024 * 1024) return toast.error('File is too large. The limit is 5 MB.')
                setFile(f || null)
              }} />
            </label>
            <p className="mt-1 text-xs text-slate-500">PDF or DOCX, up to 5 MB.</p>
          </div>
        </div>
        <Textarea label="Cover letter" hint="Optional. Tell the company why you're a good fit." rows={5} maxLength={5000} value={cover} onChange={(e) => setCover(e.target.value)} />
        {posting.screening_questions.map((q, i) => (
          <Textarea key={i} label={q} required rows={3} maxLength={2000} value={answers[i]} onChange={(e) => setAnswers(answers.map((a, j) => (j === i ? e.target.value : a)))} />
        ))}
      </form>
    </Modal>
  )
}

export default function PostingDetail() {
  const { id } = useParams()
  const navigate = useNavigate()
  const state = useApi(`/student/postings/${id}`)
  const [applying, setApplying] = useState(false)
  const [reporting, setReporting] = useState(false)

  const toggleSave = async () => {
    try {
      const r = await api.post(`/student/postings/${id}/bookmark`)
      state.setData((d) => ({ ...d, saved: r.saved }))
      toast.success(r.saved ? 'Saved' : 'Removed from saved')
    } catch (e) {
      toast.error(e.message)
    }
  }

  return (
    <>
      <button type="button" onClick={() => navigate(-1)} className="mb-4 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft className="h-4 w-4" />Back</button>
      <Loadable state={state}>
        {(d) => {
          const p = d.posting
          const c = d.company
          const left = daysUntil(p.deadline)
          return (
            <div className="grid gap-6 lg:grid-cols-3">
              <div className="space-y-6 lg:col-span-2">
                <Card>
                  <div className="flex flex-wrap items-start gap-4">
                    <CompanyLogo name={p.company_name} fileId={p.company_logo} size="lg" />
                    <div className="min-w-0 flex-1">
                      <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{p.title}</h1>
                      <p className="mt-1 text-slate-600">{p.company_name}{p.department ? ` · ${p.department}` : ''}</p>
                      <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm text-slate-600">
                        <span className="inline-flex items-center gap-1.5"><MapPin className="h-4 w-4 text-slate-400" />{MODE_LABEL[p.mode]}{p.location ? ` · ${p.location}` : ''}</span>
                        {p.duration_weeks && <span className="inline-flex items-center gap-1.5"><Clock className="h-4 w-4 text-slate-400" />{p.duration_weeks} weeks</span>}
                        <span className="inline-flex items-center gap-1.5"><Wallet className="h-4 w-4 text-slate-400" />{money(p.stipend_amount)}{p.stipend_amount ? ' / month' : ''}</span>
                        <span className="inline-flex items-center gap-1.5"><Users className="h-4 w-4 text-slate-400" />{p.seats} seat{p.seats > 1 ? 's' : ''}</span>
                      </div>
                    </div>
                  </div>
                </Card>
                <Card title="About the internship">
                  <p className="prose-text">{p.description}</p>
                  {p.responsibilities && (
                    <>
                      <h3 className="mt-6 text-sm font-semibold text-slate-900">Responsibilities</h3>
                      <ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-700">{p.responsibilities.split('\n').filter(Boolean).map((r, i) => <li key={i}>{r.replace(/^[-•]\s*/, '')}</li>)}</ul>
                    </>
                  )}
                  <h3 className="mt-6 text-sm font-semibold text-slate-900">Required skills</h3>
                  <div className="mt-2"><SkillChips skills={p.required_skills} max={30} /></div>
                  {p.preferred_skills.length > 0 && (<><h3 className="mt-5 text-sm font-semibold text-slate-900">Nice to have</h3><div className="mt-2"><SkillChips skills={p.preferred_skills} max={30} /></div></>)}
                </Card>
                <Card title="Details & eligibility">
                  <DefinitionList items={[
                    ['Start date', p.start_date ? fmtDate(p.start_date) : 'To be confirmed'],
                    ['Working hours', p.working_hours],
                    ['Application deadline', fmtDate(p.deadline)],
                    ['Degree', p.eligibility_degree || 'Any'],
                    ['Minimum year of study', p.eligibility_min_year ? `Year ${p.eligibility_min_year}` : 'Any'],
                    ['Minimum GPA', p.eligibility_min_gpa ?? 'None'],
                  ]} />
                </Card>
                {c && (
                  <Card title={`About ${c.name}`}>
                    {c.about && <p className="prose-text">{c.about}</p>}
                    <div className="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm text-slate-600">
                      {c.industry && <span className="inline-flex items-center gap-1.5"><Building2 className="h-4 w-4 text-slate-400" />{c.industry}</span>}
                      {c.company_size && <span className="inline-flex items-center gap-1.5"><Users className="h-4 w-4 text-slate-400" />{c.company_size} employees</span>}
                      {c.city && <span className="inline-flex items-center gap-1.5"><MapPin className="h-4 w-4 text-slate-400" />{c.city}</span>}
                      {c.website && <a href={c.website} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1.5 link"><Globe className="h-4 w-4" />Website</a>}
                    </div>
                  </Card>
                )}
              </div>

              <div className="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <Card>
                  {d.my_application ? (
                    <div className="space-y-3">
                      <p className="text-sm text-slate-500">Your application</p>
                      <StatusBadge status={d.my_application.status} />
                      <Button variant="soft" className="w-full" to="/student/applications">Track application</Button>
                    </div>
                  ) : (
                    <div className="space-y-4">
                      <div className="flex items-center justify-between">
                        <span className="inline-flex items-center gap-1.5 text-sm text-slate-600"><CalendarDays className="h-4 w-4 text-slate-400" />Deadline</span>
                        <DeadlineBadge deadline={p.deadline} />
                      </div>
                      {d.can_apply ? (
                        <Button size="lg" className="w-full" onClick={() => setApplying(true)}>Apply now</Button>
                      ) : (
                        <>
                          <Alert tone="amber" icon={Lock}>{d.block_reason}</Alert>
                          {/profile/i.test(d.block_reason || '') && <Button variant="soft" className="w-full" icon={GraduationCap} to="/student/profile">Complete profile</Button>}
                        </>
                      )}
                      {left !== null && left >= 0 && <p className="text-center text-xs text-slate-500">Applications close {left === 0 ? 'today' : `in ${left} day${left > 1 ? 's' : ''}`}</p>}
                    </div>
                  )}
                  <button type="button" onClick={toggleSave} className={cx('mt-4 flex w-full items-center justify-center gap-2 rounded-lg py-2 text-sm font-medium transition', d.saved ? 'text-brand-700 hover:bg-brand-50' : 'text-slate-600 hover:bg-slate-50')}>
                    {d.saved ? <BookmarkCheck className="h-4 w-4" /> : <Bookmark className="h-4 w-4" />}{d.saved ? 'Saved' : 'Save for later'}
                  </button>
                </Card>
                <p className="px-1 text-xs text-slate-500">Only companies verified by InternFinder can publish internships. <Link to="/student/browse" className="link">See more internships</Link></p>
                <button type="button" onClick={() => setReporting(true)} className="inline-flex items-center gap-1.5 px-1 text-xs text-slate-500 hover:text-rose-600"><Flag className="h-3.5 w-3.5" />Report this posting</button>
              </div>
              <ReportProblemModal open={reporting} onClose={() => setReporting(false)} postingId={p.id} categories={POSTING_REPORT_CATEGORIES} title="Report this posting" />
              {applying && <ApplyModal open onClose={() => setApplying(false)} posting={p} hasProfileCv={d.has_profile_cv} onDone={() => { setApplying(false); state.reload() }} />}
            </div>
          )
        }}
      </Loadable>
    </>
  )
}
