import { ArrowRight, BadgeCheck, Building2, CalendarClock, FileSearch, Handshake, ShieldCheck, UserCog, UserRoundCheck } from 'lucide-react'
import { Logo } from '../../layouts/AuthLayout'
import { homeFor, useAuth } from '../../context/AuthContext'
import { Button } from '../../components/ui'

const steps = [
  { icon: UserRoundCheck, title: 'Build your profile', text: 'Add your degree, skills and resume once. Reuse it for every application.' },
  { icon: FileSearch, title: 'Apply to verified companies', text: 'Filter by skills, location, mode and stipend. Every company is checked by our admins.' },
  { icon: CalendarClock, title: 'Interview', text: 'See your interview times, confirm attendance and request a reschedule when you need one.' },
  { icon: Handshake, title: 'Accept your offer', text: 'Review the terms and accept online. Your other applications are closed for you.' },
  { icon: UserCog, title: 'Meet your mentor', text: 'The company assigns an experienced mentor so you are ready on day one.' },
]

export default function Landing() {
  const { user } = useAuth()
  return (
    <div className="min-h-screen bg-white">
      <header className="sticky top-0 z-20 border-b border-slate-100 bg-white/85 backdrop-blur">
        <div className="mx-auto flex h-16 max-w-6xl items-center justify-between px-6">
          <Logo />
          <nav className="flex items-center gap-2">
            {user ? (
              <Button to={homeFor(user)} icon={ArrowRight}>Go to dashboard</Button>
            ) : (
              <>
                <Button variant="ghost" to="/login">Sign in</Button>
                <Button to="/register">Get started</Button>
              </>
            )}
          </nav>
        </div>
      </header>

      <section className="relative overflow-hidden">
        <div className="absolute inset-0 bg-gradient-to-b from-brand-50 via-white to-white" />
        <div className="absolute -right-40 -top-40 h-[32rem] w-[32rem] rounded-full bg-brand-100/70 blur-3xl" />
        <div className="relative mx-auto grid max-w-6xl items-center gap-12 px-6 py-20 lg:grid-cols-2 lg:py-28">
          <div>
            <span className="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1 text-xs font-medium text-brand-700 ring-1 ring-brand-200">
              <BadgeCheck className="h-4 w-4" /> Verified companies only
            </span>
            <h1 className="mt-5 text-4xl font-semibold leading-tight tracking-tight text-slate-900 sm:text-5xl">
              Find the internship <span className="text-brand-600">that starts your career.</span>
            </h1>
            <p className="mt-5 max-w-xl text-lg text-slate-600">
              InternFinder connects university students with companies, from the first application all the way to a mentor on day one.
            </p>
            <div className="mt-8 flex flex-wrap gap-3">
              <Button size="lg" to="/register" icon={ArrowRight}>I'm a student</Button>
              <Button size="lg" variant="secondary" to="/register?role=company" icon={Building2}>I'm hiring interns</Button>
            </div>
          </div>
          <div className="relative">
            <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-pop">
              <p className="text-sm font-medium text-slate-500">Your application</p>
              <p className="mt-1 text-lg font-semibold text-slate-900">Frontend Developer Intern</p>
              <p className="text-sm text-slate-500">TechLabs Lanka · Colombo · Hybrid</p>
              <ol className="mt-6 space-y-3">
                {['Application submitted', 'Shortlisted', 'Interview completed', 'Offer accepted', 'Mentor assigned'].map((s, i) => (
                  <li key={s} className="flex items-center gap-3 text-sm">
                    <span className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold ${i < 4 ? 'bg-brand-500 text-white' : 'bg-brand-100 text-brand-700'}`}>{i + 1}</span>
                    <span className={i < 4 ? 'text-slate-800' : 'font-medium text-brand-700'}>{s}</span>
                  </li>
                ))}
              </ol>
            </div>
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-6xl px-6 py-20">
        <h2 className="text-center text-3xl font-semibold tracking-tight text-slate-900">How it works</h2>
        <p className="mx-auto mt-3 max-w-xl text-center text-slate-600">Every stage is tracked, so you always know where you stand.</p>
        <div className="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-5">
          {steps.map((s, i) => (
            <div key={s.title} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
              <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600"><s.icon className="h-5 w-5" /></div>
              <p className="mt-4 text-xs font-semibold text-brand-600">Step {i + 1}</p>
              <p className="mt-1 font-semibold text-slate-900">{s.title}</p>
              <p className="mt-1.5 text-sm text-slate-600">{s.text}</p>
            </div>
          ))}
        </div>
      </section>

      <section className="bg-brand-50/60">
        <div className="mx-auto grid max-w-6xl gap-8 px-6 py-20 md:grid-cols-2">
          <div className="rounded-2xl bg-white p-8 shadow-card">
            <Building2 className="h-8 w-8 text-brand-600" />
            <h3 className="mt-4 text-xl font-semibold text-slate-900">For companies</h3>
            <ul className="mt-4 space-y-2 text-sm text-slate-600">
              <li>Publish postings with eligibility rules and screening questions</li>
              <li>Move candidates through review, shortlist, interview and selection</li>
              <li>Schedule interviews without double-booking your panel</li>
              <li>Issue offers, track seats, and allocate mentors by skills and load</li>
            </ul>
            <Button className="mt-6" variant="soft" to="/register?role=company">Register your company</Button>
          </div>
          <div className="rounded-2xl bg-white p-8 shadow-card">
            <ShieldCheck className="h-8 w-8 text-brand-600" />
            <h3 className="mt-4 text-xl font-semibold text-slate-900">Safe and transparent</h3>
            <ul className="mt-4 space-y-2 text-sm text-slate-600">
              <li>Every company is verified before it can publish</li>
              <li>Your documents are only shared with companies you apply to</li>
              <li>Every important action is recorded in an audit trail</li>
              <li>Clear reasons for every rejection, withdrawal or change</li>
            </ul>
          </div>
        </div>
      </section>

      <footer className="border-t border-slate-100">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-8 text-sm text-slate-500">
          <Logo />
          <p>© {new Date().getFullYear()} InternFinder</p>
        </div>
      </footer>
    </div>
  )
}
