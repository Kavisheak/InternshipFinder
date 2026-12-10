import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, CalendarPlus, CheckCircle2, ExternalLink, FileText, Github, Globe, Handshake, Linkedin, ListChecks, Mail, Phone, Star, ThumbsDown, Timer } from 'lucide-react'
import { api, fileUrl, useApi } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { fmtDateTime, MODE_LABEL, statusLabel } from '../../lib/format'
import { Alert, Avatar, Badge, Button, Card, ConfirmDialog, DefinitionList, Loadable, StatusBadge, Textarea, Timeline, cx, useAction } from '../../components/ui'
import { SkillChips } from '../../components/PostingCard'
import { InterviewModal, OfferModal, OutcomeModal } from '../../components/CompanyDialogs'

function Notes({ app, onSaved }) {
  const [notes, setNotes] = useState(app.hr_notes || '')
  const [rating, setRating] = useState(app.rating || 0)
  const [busy, run] = useAction()
  useEffect(() => { setNotes(app.hr_notes || ''); setRating(app.rating || 0) }, [app.hr_notes, app.rating])
  return (
    <Card title="Private notes" subtitle="Only your team sees these.">
      <div className="mb-3 flex items-center gap-1" role="radiogroup" aria-label="Rating">
        {[1, 2, 3, 4, 5].map((n) => (
          <button key={n} type="button" aria-label={`${n} star`} onClick={() => setRating(n === rating ? 0 : n)} className="text-amber-400 hover:scale-110">
            <Star className={cx('h-5 w-5', n <= rating && 'fill-current')} />
          </button>
        ))}
      </div>
      <Textarea aria-label="Notes" rows={4} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Strengths, concerns, next steps…" />
      <Button className="mt-3" size="sm" variant="secondary" loading={busy} onClick={async () => { if (await run(() => api.put(`/company/applications/${app.id}/notes`, { hr_notes: notes, rating: rating || null }))) onSaved() }}>Save notes</Button>
    </Card>
  )
}

export default function ApplicationDetail() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { user } = useAuth()
  const state = useApi(`/company/applications/${id}`)
  const [dialog, setDialog] = useState(null)
  const verified = user.company?.status === 'verified'
  const reload = () => { setDialog(null); state.reload() }

  const move = (status, label, tone = 'primary', needReason = false, message) => setDialog({ type: 'status', status, label, tone, needReason, message })

  return (
    <>
      <button type="button" onClick={() => navigate(-1)} className="mb-4 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft className="h-4 w-4" />Applications</button>
      <Loadable state={state}>
        {(d) => {
          const a = d.application
          const allowed = a.allowed
          const iv = d.interviews.find((i) => i.status === 'scheduled')
          const needsOutcome = iv && new Date(iv.scheduled_at) <= new Date()
          const noShows = d.interviews.filter((i) => i.status === 'no_show').length
          const seatsFull = a.seats_taken.accepted + a.seats_taken.issued + a.seats_taken.selected >= a.seats
          return (
            <div className="grid gap-6 lg:grid-cols-3">
              <div className="space-y-6 lg:col-span-2">
                <Card>
                  <div className="flex flex-wrap items-start gap-4">
                    <Avatar size="lg" name={a.student_name} src={a.photo_file_id ? fileUrl(a.photo_file_id) : null} />
                    <div className="min-w-0 flex-1">
                      <h1 className="text-xl font-semibold text-slate-900">{a.student_name}</h1>
                      <p className="text-slate-600">{a.degree}{a.university ? ` · ${a.university}` : ''}</p>
                      <p className="mt-0.5 text-sm text-slate-500">Applied for <span className="font-medium text-slate-700">{a.posting_title}</span></p>
                      <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
                        <a href={`mailto:${a.email}`} className="inline-flex items-center gap-1.5 link"><Mail className="h-4 w-4" />{a.email}</a>
                        {a.phone && <span className="inline-flex items-center gap-1.5 text-slate-600"><Phone className="h-4 w-4 text-slate-400" />{a.phone}</span>}
                        {a.github && <a href={a.github} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1.5 link"><Github className="h-4 w-4" />GitHub</a>}
                        {a.linkedin && <a href={a.linkedin} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1.5 link"><Linkedin className="h-4 w-4" />LinkedIn</a>}
                        {a.portfolio && <a href={a.portfolio} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1.5 link"><Globe className="h-4 w-4" />Portfolio</a>}
                      </div>
                    </div>
                    <StatusBadge status={a.status} />
                  </div>
                  {a.no_show_count >= 2 && <Alert className="mt-4" tone="amber">This student has missed {a.no_show_count} interviews on InternFinder.</Alert>}
                </Card>

                <Card title="Profile">
                  <DefinitionList cols={3} items={[['Year of study', a.year_of_study ? `Year ${a.year_of_study}` : null], ['GPA', a.gpa?.toFixed(2)], ['Applied', fmtDateTime(a.applied_at)]]} />
                  <p className="mt-5 text-xs font-medium uppercase tracking-wide text-slate-500">Skills</p>
                  <div className="mt-2"><SkillChips skills={a.skills} max={30} /></div>
                  {a.bio && (<><p className="mt-5 text-xs font-medium uppercase tracking-wide text-slate-500">About</p><p className="prose-text mt-1">{a.bio}</p></>)}
                  {a.projects && (<><p className="mt-5 text-xs font-medium uppercase tracking-wide text-slate-500">Projects</p><p className="prose-text mt-1">{a.projects}</p></>)}
                </Card>

                <Card title="Application">
                  {a.cv_file_id && (
                    <a href={fileUrl(a.cv_file_id)} target="_blank" rel="noreferrer" className="mb-5 flex items-center gap-3 rounded-lg border border-slate-200 p-3 hover:border-brand-300 hover:bg-brand-50/40">
                      <FileText className="h-8 w-8 text-brand-500" />
                      <span className="flex-1 text-sm font-medium text-slate-800">{a.cv_name || 'Resume'}</span>
                      <ExternalLink className="h-4 w-4 text-slate-400" />
                    </a>
                  )}
                  <p className="text-xs font-medium uppercase tracking-wide text-slate-500">Cover letter</p>
                  <p className="prose-text mt-1">{a.cover_letter || <span className="text-slate-400">No cover letter.</span>}</p>
                  {a.answers.map((q, i) => (
                    <div key={i} className="mt-4 rounded-lg bg-slate-50 p-3"><p className="text-xs font-medium text-slate-500">{q.question}</p><p className="prose-text mt-1">{q.answer}</p></div>
                  ))}
                </Card>

                {d.interviews.length > 0 && (
                  <Card title="Interviews" padded={false}>
                    <ul className="divide-y divide-slate-100">
                      {d.interviews.map((i) => (
                        <li key={i.id} className="flex flex-wrap items-center gap-3 px-5 py-3 text-sm">
                          <span className="min-w-0 flex-1">
                            <span className="block font-medium text-slate-800">{fmtDateTime(i.scheduled_at)} · {MODE_LABEL[i.mode]}</span>
                            <span className="text-xs text-slate-500">{i.result ? `Result: ${i.result}${i.score ? ` · score ${i.score}/10` : ''}` : i.cancel_reason || (i.student_confirmed ? 'Student confirmed' : 'Awaiting confirmation')}</span>
                            {i.notes && <span className="mt-1 block text-xs text-slate-600">{i.notes}</span>}
                          </span>
                          <StatusBadge status={i.status} />
                        </li>
                      ))}
                    </ul>
                  </Card>
                )}
              </div>

              <div className="space-y-6">
                <Card title="Next step">
                  {!verified ? <p className="text-sm text-slate-500">Actions unlock once your company is verified.</p> : (
                    <div className="space-y-2">
                      {['submitted', 'under_review'].includes(a.status) && <Button className="w-full" icon={ListChecks} onClick={() => move('shortlisted', 'Shortlist', 'primary', false, 'The student is notified that they made the shortlist.')}>Shortlist</Button>}
                      {(a.status === 'shortlisted' || (a.status === 'no_show' && noShows < 2)) && <Button className="w-full" icon={CalendarPlus} onClick={() => setDialog({ type: 'interview' })}>{a.status === 'no_show' ? 'Schedule second chance' : 'Schedule interview'}</Button>}
                      {needsOutcome && <Button className="w-full" icon={CheckCircle2} onClick={() => setDialog({ type: 'outcome', interview: { ...iv, student_name: a.student_name } })}>Record interview outcome</Button>}
                      {iv && !needsOutcome && <Alert tone="blue" icon={Timer}>Interview on {fmtDateTime(iv.scheduled_at)}. Record the outcome after it starts.</Alert>}
                      {allowed.includes('selected') && <Button className="w-full" variant="success" icon={CheckCircle2} onClick={() => move('selected', 'Select candidate', 'success', false, seatsFull ? 'All seats are taken, so the candidate will be added to the waitlist.' : `Seats: ${a.seats_taken.accepted} accepted, ${a.seats_taken.issued} offers out, of ${a.seats}.`)}>Select</Button>}
                      {allowed.includes('waitlisted') && <Button className="w-full" variant="secondary" onClick={() => move('waitlisted', 'Add to waitlist', 'primary', false, 'The student is told they are on the waitlist.')}>Waitlist</Button>}
                      {a.status === 'selected' && <Button className="w-full" variant="success" icon={Handshake} onClick={() => setDialog({ type: 'offer' })}>Issue offer</Button>}
                      {allowed.includes('rejected') && <Button className="w-full" variant="danger-soft" icon={ThumbsDown} onClick={() => move('rejected', 'Reject application', 'danger', true, 'The student is notified with your reason.')}>Reject</Button>}
                      {['offer_issued', 'offer_accepted'].includes(a.status) && <Button className="w-full" variant="soft" to="/company/offers">View offer</Button>}
                      {a.status === 'offer_accepted' && <Button className="w-full" variant="soft" to="/company/mentors">Assign mentor</Button>}
                      {!allowed.length && !['selected', 'shortlisted', 'offer_issued', 'offer_accepted'].includes(a.status) && !iv && <p className="text-sm text-slate-500">No further actions for this application.</p>}
                    </div>
                  )}
                  <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-xs text-slate-500">
                    <span>Seats</span><Badge tone={seatsFull ? 'amber' : 'blue'}>{a.seats_taken.accepted} accepted · {a.seats_taken.issued} offered / {a.seats}</Badge>
                  </div>
                </Card>
                <Notes app={a} onSaved={state.reload} />
                <Card title="History">
                  <Timeline items={d.history.map((h) => ({ title: statusLabel(h.to), text: [h.reason, h.by && `by ${h.by}`].filter(Boolean).join(' · '), at: fmtDateTime(h.at) }))} />
                </Card>
              </div>

              {dialog?.type === 'interview' && <InterviewModal applicationId={a.id} studentName={a.student_name} onClose={() => setDialog(null)} onDone={reload} />}
              {dialog?.type === 'outcome' && <OutcomeModal interview={dialog.interview} onClose={() => setDialog(null)} onDone={reload} />}
              {dialog?.type === 'offer' && <OfferModal application={{ ...a, application_id: a.id }} onClose={() => setDialog(null)} onDone={reload} />}
              <ConfirmDialog open={dialog?.type === 'status'} onClose={() => setDialog(null)} title={`${dialog?.label}?`} confirmLabel={dialog?.label} tone={dialog?.tone}
                message={dialog?.message} requireReason={dialog?.needReason} reason={!dialog?.needReason} reasonLabel={dialog?.needReason ? 'Reason (shared with the student)' : 'Note (optional)'}
                onConfirm={async (reason) => { const r = await api.post(`/company/applications/${a.id}/status`, { status: dialog.status, reason }); state.reload(); return r }} />
            </div>
          )
        }}
      </Loadable>
    </>
  )
}
