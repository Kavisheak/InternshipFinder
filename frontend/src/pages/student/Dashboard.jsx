import { Link } from 'react-router-dom'
import { ArrowRight, CalendarClock, FileText, GraduationCap, Handshake, Search, Sparkles } from 'lucide-react'
import { useApi } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { fmtDateTime, daysUntil, MODE_LABEL } from '../../lib/format'
import { Alert, Button, Card, EmptyState, Loadable, ProgressBar, StatCard } from '../../components/ui'
import PostingCard from '../../components/PostingCard'

const ACTIVE = ['submitted', 'under_review', 'shortlisted', 'interview_scheduled', 'no_show', 'interviewed', 'waitlisted', 'selected', 'offer_issued']
const LABELS = { name: 'Full name', university: 'University', degree: 'Degree', skills: 'Skills', cv: 'Resume (CV)' }

export default function StudentDashboard() {
  const state = useApi('/student/dashboard')
  const { user } = useAuth()
  return (
    <Loadable state={state}>
      {(d) => {
        const c = d.application_counts
        const active = ACTIVE.reduce((n, k) => n + (c[k] || 0), 0)
        const total = Object.values(c).reduce((a, b) => a + b, 0)
        const comp = d.completeness
        const stage = user.student?.internship?.status
        return (
          <div className="space-y-6">
            <div className="relative overflow-hidden rounded-2xl bg-gradient-to-r from-brand-500 to-sky-400 p-6 text-white shadow-pop sm:p-8">
              <div className="absolute -right-10 -top-10 h-48 w-48 rounded-full bg-white/10" />
              <div className="absolute -bottom-16 right-24 h-40 w-40 rounded-full bg-white/10" />
              <div className="relative flex flex-wrap items-end justify-between gap-6">
                <div>
                  <p className="text-sm font-medium text-white/80">Welcome back</p>
                  <h1 className="mt-1 text-2xl font-semibold sm:text-3xl">{user.name}</h1>
                  <p className="mt-2 max-w-lg text-sm text-white/85">
                    {stage ? 'Your internship is set up. Check your mentor and start date under My internship.' : 'Keep your profile up to date and apply to internships that match your skills.'}
                  </p>
                </div>
                {stage ? (
                  <Button variant="secondary" icon={GraduationCap} to="/student/internship">My internship</Button>
                ) : (
                  <Button variant="secondary" icon={Search} to="/student/browse">Browse internships</Button>
                )}
              </div>
            </div>

            {comp.percent < 100 && (
              <Card>
                <div className="flex flex-wrap items-center gap-6">
                  <div className="min-w-[14rem] flex-1">
                    <div className="flex items-center justify-between text-sm">
                      <p className="font-medium text-slate-900">Profile {comp.percent}% complete</p>
                      <p className="text-slate-500">80% needed to apply</p>
                    </div>
                    <ProgressBar className="mt-2" value={comp.percent} />
                    {comp.missing_required.length > 0 && <p className="mt-2 text-sm text-slate-600">Still needed: {comp.missing_required.map((k) => LABELS[k]).join(', ')}</p>}
                  </div>
                  <Button variant="soft" to="/student/profile" icon={ArrowRight}>Complete profile</Button>
                </div>
              </Card>
            )}

            {d.pending_offers.map((o) => (
              <Alert key={o.id} tone="green" icon={Handshake} title={`You have an offer from ${o.company_name}`}
                action={<Button size="sm" variant="success" to="/student/offers">Review offer</Button>}>
                {o.posting_title} · respond within {Math.max(0, daysUntil(o.acceptance_deadline?.slice(0, 10)) ?? 0)} day(s)
              </Alert>
            ))}

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
              <StatCard label="Active applications" value={active} icon={FileText} to="/student/applications" />
              <StatCard label="Upcoming interviews" value={d.upcoming_interviews.length} icon={CalendarClock} tone="violet" to="/student/interviews" />
              <StatCard label="Offers to review" value={d.pending_offers.length} icon={Handshake} tone="green" to="/student/offers" />
              <StatCard label="Total applications" value={total} icon={Sparkles} tone="amber" to="/student/applications" />
            </div>

            <div className="grid gap-6 lg:grid-cols-3">
              <Card title="Upcoming interviews" className="lg:col-span-1" actions={<Link to="/student/interviews" className="text-sm link">View all</Link>} padded={false}>
                {d.upcoming_interviews.length === 0 ? <EmptyState icon={CalendarClock} title="No interviews yet" text="Interview invitations will appear here." /> : (
                  <ul className="divide-y divide-slate-100">
                    {d.upcoming_interviews.map((i) => (
                      <li key={i.id} className="px-5 py-4">
                        <p className="text-sm font-medium text-slate-900">{i.posting_title}</p>
                        <p className="text-xs text-slate-500">{i.company_name} · {MODE_LABEL[i.mode]}</p>
                        <p className="mt-1 text-sm text-brand-700">{fmtDateTime(i.scheduled_at)}</p>
                      </li>
                    ))}
                  </ul>
                )}
              </Card>
              <div className="lg:col-span-2">
                <div className="mb-3 flex items-center justify-between">
                  <h2 className="text-base font-semibold text-slate-900">Recommended for you</h2>
                  <Link to="/student/browse" className="text-sm link">Browse all</Link>
                </div>
                {d.recommended.length === 0 ? (
                  <Card><EmptyState icon={Search} title="No new internships right now" text="Check back soon. New postings appear here." /></Card>
                ) : (
                  <div className="grid gap-4 md:grid-cols-2">{d.recommended.map((p) => <PostingCard key={p.id} posting={p} />)}</div>
                )}
              </div>
            </div>
          </div>
        )
      }}
    </Loadable>
  )
}
