import { Link } from 'react-router-dom'
import { CheckCircle2, GraduationCap } from 'lucide-react'

export function Logo({ className = '' }) {
  return (
    <Link to="/" className={`inline-flex items-center gap-2.5 ${className}`}>
      <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-500 text-white shadow-pop"><GraduationCap className="h-5 w-5" /></span>
      <span className="text-lg font-bold tracking-tight text-slate-900">InternFinder</span>
    </Link>
  )
}

export default function AuthLayout({ title, subtitle, children, footer }) {
  return (
    <div className="grid min-h-screen bg-white lg:grid-cols-[1fr_1.1fr]">
      <div className="flex flex-col px-6 py-8 sm:px-12">
        <Logo />
        <div className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-10">
          <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{title}</h1>
          {subtitle && <p className="mt-1.5 text-sm text-slate-500">{subtitle}</p>}
          <div className="mt-8">{children}</div>
          {footer && <div className="mt-6 text-center text-sm text-slate-500">{footer}</div>}
        </div>
      </div>
      <div className="relative hidden overflow-hidden bg-gradient-to-br from-brand-50 via-sky-100 to-brand-200 lg:block">
        <div className="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-white/40 blur-3xl" />
        <div className="absolute -bottom-32 left-10 h-96 w-96 rounded-full bg-brand-300/30 blur-3xl" />
        <div className="relative flex h-full flex-col justify-center px-16">
          <p className="text-sm font-semibold uppercase tracking-wider text-brand-700">From application to first day</p>
          <h2 className="mt-3 max-w-md text-3xl font-semibold leading-tight text-slate-900">One place for students, companies and mentors.</h2>
          <ul className="mt-8 space-y-4">
            {['Apply to verified companies with one profile', 'Track every stage: review, interview, offer', 'Get matched with a mentor before day one'].map((t) => (
              <li key={t} className="flex items-center gap-3 text-slate-700"><CheckCircle2 className="h-5 w-5 text-brand-600" />{t}</li>
            ))}
          </ul>
          <div className="mt-12 max-w-sm rounded-2xl border border-white/70 bg-white/80 p-5 shadow-pop backdrop-blur">
            <div className="flex items-center justify-between text-sm"><span className="font-medium text-slate-800">Frontend Developer Intern</span><span className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200">Offer received</span></div>
            <div className="mt-4 flex gap-1.5">{[1, 1, 1, 1, 0].map((on, i) => <span key={i} className={`h-1.5 flex-1 rounded-full ${on ? 'bg-brand-500' : 'bg-slate-200'}`} />)}</div>
            <p className="mt-3 text-xs text-slate-500">Applied · Shortlisted · Interviewed · Selected · <span className="font-medium text-brand-700">Offer</span></p>
          </div>
        </div>
      </div>
    </div>
  )
}
