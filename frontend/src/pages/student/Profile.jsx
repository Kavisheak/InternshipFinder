import { useEffect, useRef, useState } from 'react'
import { Camera, CheckCircle2, Circle, FileText, Upload } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, fileUrl, useApi } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { Avatar, Button, Card, Input, Loadable, PageHeader, ProgressBar, Select, TagInput, Textarea, cx } from '../../components/ui'

const CHECK = [
  ['name', 'Full name', true], ['university', 'University', true], ['degree', 'Degree', true], ['skills', 'At least one skill', true], ['cv', 'Resume uploaded', true],
  ['phone', 'Phone number'], ['year_of_study', 'Year of study'], ['gpa', 'GPA'], ['bio', 'Short bio'], ['links', 'GitHub, LinkedIn or portfolio'],
]
const SKILL_IDEAS = ['JavaScript', 'React', 'Node.js', 'PHP', 'MySQL', 'Python', 'Java', 'C#', 'Git', 'Figma', 'Testing', 'Excel', 'SQL', 'Machine Learning', 'Tailwind']

function Upload_({ label, accept, maxMb, onFile, busy, children }) {
  const ref = useRef(null)
  return (
    <>
      <input ref={ref} type="file" accept={accept} className="sr-only" onChange={(e) => {
        const f = e.target.files?.[0]
        e.target.value = ''
        if (!f) return
        if (f.size > maxMb * 1024 * 1024) return toast.error(`File is too large. The limit is ${maxMb} MB.`)
        onFile(f)
      }} />
      {children ? children(() => ref.current?.click()) : <Button variant="secondary" size="sm" icon={Upload} loading={busy} onClick={() => ref.current?.click()}>{label}</Button>}
    </>
  )
}

export default function Profile() {
  const state = useApi('/student/profile')
  const { refresh } = useAuth()
  const [form, setForm] = useState(null)
  const [saving, setSaving] = useState(false)
  const [uploading, setUploading] = useState('')

  useEffect(() => {
    if (state.data && !form) setForm({ ...state.data.profile })
  }, [state.data, form])

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const save = async (e) => {
    e.preventDefault()
    setSaving(true)
    try {
      const r = await api.put('/student/profile', form)
      state.setData({ profile: r.profile })
      setForm({ ...r.profile })
      toast.success(r.message)
      refresh()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setSaving(false)
    }
  }

  const upload = async (kind, file) => {
    setUploading(kind)
    try {
      const fd = new FormData()
      fd.append('file', file)
      const r = await api.post(`/student/profile/${kind}`, fd)
      state.setData({ profile: r.profile })
      setForm((f) => ({ ...f, cv_file_id: r.profile.cv_file_id, cv_name: r.profile.cv_name, photo_file_id: r.profile.photo_file_id, completeness: r.profile.completeness }))
      toast.success(r.message)
      refresh()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setUploading('')
    }
  }

  return (
    <>
      <PageHeader title="Profile & resume" subtitle="Companies see this when you apply. A complete profile gets more responses." />
      <Loadable state={state}>
        {() => form && (() => {
          const comp = state.data.profile.completeness
          return (
            <div className="grid gap-6 lg:grid-cols-3">
              <form onSubmit={save} className="space-y-6 lg:col-span-2">
                <Card title="Personal details">
                  <div className="grid gap-4 sm:grid-cols-2">
                    <Input label="First name" required value={form.first_name || ''} onChange={set('first_name')} />
                    <Input label="Last name" required value={form.last_name || ''} onChange={set('last_name')} />
                    <Input label="Email" value={form.email} disabled hint="Contact support to change your email." />
                    <Input label="Phone" type="tel" value={form.phone || ''} onChange={set('phone')} placeholder="+94 7X XXX XXXX" />
                  </div>
                </Card>
                <Card title="Education">
                  <div className="grid gap-4 sm:grid-cols-2">
                    <Input label="University" required value={form.university || ''} onChange={set('university')} className="sm:col-span-2" />
                    <Input label="Degree program" required value={form.degree || ''} onChange={set('degree')} placeholder="e.g. BSc Computer Science" className="sm:col-span-2" />
                    <Select label="Year of study" value={form.year_of_study ?? ''} onChange={set('year_of_study')}>
                      <option value="">Select</option>{[1, 2, 3, 4, 5].map((y) => <option key={y} value={y}>Year {y}</option>)}
                    </Select>
                    <Input label="GPA" type="number" step="0.01" min="0" max="4" value={form.gpa ?? ''} onChange={set('gpa')} hint="On a 4.00 scale." />
                  </div>
                </Card>
                <Card title="Skills & experience">
                  <div className="space-y-4">
                    <TagInput label="Skills" hint="Press Enter after each skill. These are matched against internship requirements." value={form.skills || []} onChange={(skills) => setForm({ ...form, skills })} suggestions={SKILL_IDEAS} />
                    <Textarea label="About you" rows={4} maxLength={2000} value={form.bio || ''} onChange={set('bio')} placeholder="A few sentences about your interests and goals." />
                    <Textarea label="Projects" rows={4} maxLength={4000} value={form.projects || ''} onChange={set('projects')} placeholder="One project per line." />
                  </div>
                </Card>
                <Card title="Links">
                  <div className="grid gap-4 sm:grid-cols-3">
                    <Input label="GitHub" type="url" value={form.github || ''} onChange={set('github')} placeholder="https://github.com/…" />
                    <Input label="LinkedIn" type="url" value={form.linkedin || ''} onChange={set('linkedin')} placeholder="https://linkedin.com/in/…" />
                    <Input label="Portfolio" type="url" value={form.portfolio || ''} onChange={set('portfolio')} placeholder="https://…" />
                  </div>
                </Card>
                <div className="sticky bottom-4 z-10 flex justify-end">
                  <Button type="submit" size="lg" loading={saving} className="shadow-pop">Save profile</Button>
                </div>
              </form>

              <div className="space-y-6">
                <Card>
                  <div className="flex flex-col items-center text-center">
                    <Upload_ accept=".jpg,.jpeg,.png,.webp" maxMb={2} onFile={(f) => upload('photo', f)}>
                      {(pick) => (
                        <button type="button" onClick={pick} className="group relative rounded-full" aria-label="Change photo">
                          <Avatar size="lg" name={`${form.first_name || ''} ${form.last_name || ''}`} src={form.photo_file_id ? `${fileUrl(form.photo_file_id)}` : null} />
                          <span className="absolute inset-0 flex items-center justify-center rounded-full bg-slate-900/40 text-white opacity-0 transition group-hover:opacity-100"><Camera className="h-5 w-5" /></span>
                        </button>
                      )}
                    </Upload_>
                    <p className="mt-3 font-semibold text-slate-900">{form.first_name} {form.last_name}</p>
                    <p className="text-sm text-slate-500">{form.university || 'Add your university'}</p>
                    {uploading === 'photo' && <p className="mt-1 text-xs text-brand-600">Uploading…</p>}
                  </div>
                </Card>
                <Card title="Resume">
                  {form.cv_file_id ? (
                    <a href={fileUrl(form.cv_file_id)} target="_blank" rel="noreferrer" className="flex items-center gap-3 rounded-lg border border-slate-200 p-3 hover:border-brand-300 hover:bg-brand-50/40">
                      <FileText className="h-8 w-8 text-brand-500" />
                      <span className="min-w-0 flex-1"><span className="block truncate text-sm font-medium text-slate-800">{form.cv_name}</span><span className="text-xs text-slate-500">Click to view</span></span>
                    </a>
                  ) : <p className="text-sm text-slate-500">No resume uploaded yet. You need one to apply.</p>}
                  <div className="mt-3">
                    <Upload_ label={form.cv_file_id ? 'Replace resume' : 'Upload resume'} accept=".pdf,.docx" maxMb={5} busy={uploading === 'cv'} onFile={(f) => upload('cv', f)} />
                    <p className="mt-2 text-xs text-slate-500">PDF or DOCX, up to 5 MB.</p>
                  </div>
                </Card>
                <Card title="Profile strength">
                  <div className="flex items-center justify-between text-sm"><span className="font-medium text-slate-800">{comp.percent}% complete</span><span className="text-slate-500">80% to apply</span></div>
                  <ProgressBar className="mt-2" value={comp.percent} />
                  <ul className="mt-4 space-y-2">
                    {CHECK.map(([k, label, req]) => (
                      <li key={k} className={cx('flex items-center gap-2 text-sm', comp.items[k] ? 'text-slate-500' : 'text-slate-800')}>
                        {comp.items[k] ? <CheckCircle2 className="h-4 w-4 text-emerald-500" /> : <Circle className="h-4 w-4 text-slate-300" />}
                        {label}{req && !comp.items[k] && <span className="text-xs text-rose-500">required</span>}
                      </li>
                    ))}
                  </ul>
                </Card>
              </div>
            </div>
          )
        })()}
      </Loadable>
    </>
  )
}
