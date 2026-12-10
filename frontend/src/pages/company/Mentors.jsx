import { useEffect, useState } from 'react'
import { AlertTriangle, CheckCircle2, UserCog } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Alert, Avatar, Badge, Button, Card, Checkbox, EmptyState, Loadable, Modal, PageHeader, Select, Spinner, StatusBadge, Textarea, cx, useAction } from '../../components/ui'
import DataTable from '../../components/DataTable'

function AssignModal({ internship, onClose, onDone }) {
  const [sug, setSug] = useState(null)
  const [pick, setPick] = useState(internship.mentor?.id || null)
  const [backup, setBackup] = useState(internship.backup_mentor?.id || '')
  const [override, setOverride] = useState(false)
  const [reason, setReason] = useState('')
  const [busy, run] = useAction()
  useEffect(() => {
    api.get(`/company/internships/${internship.id}/suggestions`).then((d) => {
      setSug(d.suggestions)
      if (!internship.mentor && d.suggestions[0] && !d.suggestions[0].at_capacity) setPick(d.suggestions[0].staff_id)
    }).catch(() => setSug([]))
  }, [internship])
  const chosen = sug?.find((s) => s.staff_id === pick)
  const isChange = Boolean(internship.mentor)
  const needReason = isChange || (chosen?.at_capacity && override)
  const submit = async () => {
    const r = await run(() => api.post(`/company/internships/${internship.id}/mentor`, { staff_id: pick, backup_staff_id: backup || null, override_capacity: override, reason }))
    if (r) onDone()
  }
  return (
    <Modal open onClose={onClose} size="xl" title={isChange ? 'Change mentor' : 'Assign a mentor'} subtitle={`${internship.student_name} · ${internship.posting_title} · starts ${fmtDate(internship.start_date)}`}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button onClick={submit} loading={busy} disabled={!pick || (chosen?.at_capacity && !override) || (needReason && !reason.trim())}>{isChange ? 'Change mentor' : 'Assign mentor'}</Button></>}>
      {sug === null ? <div className="flex justify-center py-10"><Spinner /></div> : sug.length === 0 ? (
        <EmptyState icon={UserCog} title="No mentors available" text="Add staff who can mentor under Staff & departments." action={<Button to="/company/staff">Add staff</Button>} />
      ) : (
        <div className="space-y-5">
          <p className="text-sm text-slate-600">Suggestions are ranked by department, skill match with the posting, current load and availability.</p>
          <ul className="space-y-2" role="radiogroup" aria-label="Mentor">
            {sug.map((s, i) => (
              <li key={s.staff_id}>
                <button type="button" role="radio" aria-checked={pick === s.staff_id} onClick={() => { setPick(s.staff_id); setOverride(false) }}
                  className={cx('flex w-full flex-wrap items-center gap-4 rounded-xl border p-4 text-left transition', pick === s.staff_id ? 'border-brand-400 bg-brand-50/60 ring-1 ring-brand-400' : 'border-slate-200 hover:border-brand-200 hover:bg-slate-50')}>
                  <Avatar name={s.name} />
                  <span className="min-w-[10rem] flex-1">
                    <span className="flex items-center gap-2 font-medium text-slate-900">{s.name}{i === 0 && !s.at_capacity && <Badge tone="blue">Best match</Badge>}</span>
                    <span className="block text-xs text-slate-500">{s.designation} · {s.department || 'No department'}</span>
                    {s.warnings.length > 0 && <span className="mt-1 flex flex-wrap gap-1">{s.warnings.map((w) => <Badge key={w} tone={w === 'At capacity' ? 'red' : 'amber'}><AlertTriangle className="h-3 w-3" />{w}</Badge>)}</span>}
                  </span>
                  <span className="grid grid-cols-2 gap-x-6 text-center text-xs">
                    <span><span className={cx('block text-lg font-semibold', s.skill_match >= 50 ? 'text-emerald-600' : 'text-slate-700')}>{s.skill_match}%</span><span className="text-slate-500">skill match</span></span>
                    <span><span className={cx('block text-lg font-semibold', s.at_capacity ? 'text-rose-600' : 'text-slate-700')}>{s.load}/{s.capacity}</span><span className="text-slate-500">interns</span></span>
                  </span>
                  {pick === s.staff_id && <CheckCircle2 className="h-5 w-5 text-brand-600" />}
                </button>
              </li>
            ))}
          </ul>
          {chosen?.at_capacity && (
            <Alert tone="amber" title={`${chosen.name} is at capacity`}>
              <Checkbox className="mt-2" checked={override} onChange={(e) => setOverride(e.target.checked)} label="Assign anyway (capacity override)" />
            </Alert>
          )}
          {chosen?.availability !== 'available' && chosen && <Alert tone="amber">{chosen.name} is marked as {chosen.availability.replace('_', ' ')}. Consider a backup mentor.</Alert>}
          <Select label="Backup mentor (optional)" value={backup} onChange={(e) => setBackup(e.target.value)}>
            <option value="">None</option>
            {sug.filter((s) => s.staff_id !== pick).map((s) => <option key={s.staff_id} value={s.staff_id}>{s.name} ({s.load}/{s.capacity})</option>)}
          </Select>
          {needReason && <Textarea label={isChange ? 'Reason for change' : 'Reason for capacity override'} required rows={2} value={reason} onChange={(e) => setReason(e.target.value)} />}
        </div>
      )}
    </Modal>
  )
}

export default function Mentors() {
  const state = useApi('/company/internships')
  const [assigning, setAssigning] = useState(null)
  return (
    <>
      <PageHeader title="Mentor allocation" subtitle="Assign a mentor to every intern who accepted your offer." />
      <Loadable state={state}>
        {(d) => {
          const waiting = d.internships.filter((i) => i.status === 'awaiting_mentor')
          const live = d.internships.filter((i) => ['onboarding', 'active', 'on_hold', 'extended'].includes(i.status))
          return (
            <div className="space-y-6">
              <Card title={`Waiting for a mentor (${waiting.length})`} padded={false}>
                {waiting.length === 0 ? <EmptyState icon={CheckCircle2} title="All caught up" text="Every accepted intern has a mentor." /> : (
                  <ul className="divide-y divide-slate-100">
                    {waiting.map((i) => (
                      <li key={i.id} className="flex flex-wrap items-center gap-4 px-5 py-4">
                        <Avatar name={i.student_name} />
                        <span className="min-w-0 flex-1">
                          <span className="block font-medium text-slate-900">{i.student_name}</span>
                          <span className="text-sm text-slate-500">{i.posting_title}{i.department ? ` · ${i.department}` : ''} · starts {fmtDate(i.start_date)}</span>
                        </span>
                        <Button icon={UserCog} onClick={() => setAssigning(i)}>Assign mentor</Button>
                      </li>
                    ))}
                  </ul>
                )}
              </Card>
              {waiting.length > 0 && <Alert tone="blue">Assigning a mentor moves the internship to Onboarding (or Active if it has already started) and emails the student a welcome message.</Alert>}
              <div>
                <h2 className="mb-3 text-base font-semibold text-slate-900">Current assignments</h2>
                <DataTable filename="mentor-assignments" rows={live}
                  columns={[
                    { key: 'student_name', header: 'Intern' },
                    { key: 'posting_title', header: 'Posting' },
                    { key: 'mentor', header: 'Mentor', render: (i) => <div><p>{i.mentor?.name}</p>{i.backup_mentor && <p className="text-xs text-slate-500">Backup: {i.backup_mentor.name}</p>}</div>, sort: (i) => i.mentor?.name, csv: (i) => i.mentor?.name },
                    { key: 'start_date', header: 'Dates', render: (i) => `${fmtDate(i.start_date)} – ${fmtDate(i.end_date)}` },
                    { key: 'status', header: 'Status', render: (i) => <StatusBadge status={i.status} /> },
                    { key: 'a', header: '', sort: false, csv: false, render: (i) => <Button size="sm" variant="ghost" onClick={() => setAssigning(i)}>Change</Button> },
                  ]} />
              </div>
            </div>
          )
        }}
      </Loadable>
      {assigning && <AssignModal internship={assigning} onClose={() => setAssigning(null)} onDone={() => { setAssigning(null); state.reload() }} />}
    </>
  )
}
