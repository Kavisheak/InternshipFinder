import { Link } from 'react-router-dom'
import { Bookmark, BookmarkCheck, CalendarDays, Clock, MapPin, Wallet } from 'lucide-react'
import { daysUntil, fmtDate, money, MODE_LABEL } from '../lib/format'
import { Badge, CompanyLogo, cx } from './ui'

export function DeadlineBadge({ deadline }) {
  const d = daysUntil(deadline)
  if (d === null) return null
  if (d < 0) return <Badge tone="gray">Closed</Badge>
  if (d === 0) return <Badge tone="red">Closes today</Badge>
  if (d <= 3) return <Badge tone="amber">{d} day{d > 1 ? 's' : ''} left</Badge>
  return <span className="text-xs text-slate-500">Apply by {fmtDate(deadline)}</span>
}

export function SkillChips({ skills = [], highlight = [], max = 6 }) {
  const hl = highlight.map((s) => s.toLowerCase())
  return (
    <div className="flex flex-wrap gap-1.5">
      {skills.slice(0, max).map((s) => (
        <span key={s} className={cx('rounded-md px-2 py-0.5 text-xs font-medium', hl.includes(s.toLowerCase()) ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600')}>{s}</span>
      ))}
      {skills.length > max && <span className="px-1 text-xs text-slate-400">+{skills.length - max}</span>}
    </div>
  )
}

export default function PostingCard({ posting: p, onToggleSave, mySkills = [] }) {
  return (
    <article className="group relative flex flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-card transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-pop">
      <div className="flex items-start gap-3">
        <CompanyLogo name={p.company_name} fileId={p.company_logo} />
        <div className="min-w-0 flex-1">
          <Link to={`/student/postings/${p.id}`} className="line-clamp-2 font-semibold text-slate-900 after:absolute after:inset-0 group-hover:text-brand-700">{p.title}</Link>
          <p className="truncate text-sm text-slate-500">{p.company_name}{p.department ? ` · ${p.department}` : ''}</p>
        </div>
        {onToggleSave && (
          <button type="button" onClick={() => onToggleSave(p)} aria-label={p.saved ? 'Remove from saved' : 'Save internship'} title={p.saved ? 'Saved' : 'Save'}
            className={cx('relative z-10 rounded-lg p-1.5 transition', p.saved ? 'text-brand-600 hover:bg-brand-50' : 'text-slate-400 hover:bg-slate-100 hover:text-slate-600')}>
            {p.saved ? <BookmarkCheck className="h-5 w-5" /> : <Bookmark className="h-5 w-5" />}
          </button>
        )}
      </div>
      <div className="mt-4 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-slate-600">
        <span className="inline-flex items-center gap-1"><MapPin className="h-3.5 w-3.5 text-slate-400" />{MODE_LABEL[p.mode]}{p.location ? ` · ${p.location}` : ''}</span>
        {p.duration_weeks && <span className="inline-flex items-center gap-1"><Clock className="h-3.5 w-3.5 text-slate-400" />{p.duration_weeks} weeks</span>}
        <span className="inline-flex items-center gap-1"><Wallet className="h-3.5 w-3.5 text-slate-400" />{money(p.stipend_amount)}</span>
        {p.start_date && <span className="inline-flex items-center gap-1"><CalendarDays className="h-3.5 w-3.5 text-slate-400" />Starts {fmtDate(p.start_date)}</span>}
      </div>
      <div className="mt-4"><SkillChips skills={p.required_skills} highlight={mySkills} /></div>
      <div className="mt-auto flex items-center justify-between gap-2 pt-4">
        <DeadlineBadge deadline={p.deadline} />
        {p.applied ? <Badge tone="green">Applied</Badge> : p.skill_match !== undefined && p.skill_match > 0 ? <Badge tone="blue">{p.skill_match}% skill match</Badge> : null}
      </div>
    </article>
  )
}
