/* eslint-disable react-refresh/only-export-components */
import { createContext, useContext, useState } from 'react'
import { Star } from 'lucide-react'
import { Badge, cx } from '../ui'
import { statusLabel, statusTone } from '../../lib/format'

/** Context for one internship workspace: { i (overview), viewer, reload } */
export const WsContext = createContext(null)
export const useWs = () => useContext(WsContext)

// Workspace statuses whose wording differs from the global map (e.g. "pending" leave is not "pending verification").
const WS = {
  pending: ['Pending', 'amber'],
  escalated: ['With HR', 'violet'],
  approved: ['Approved', 'green'],
  rejected: ['Rejected', 'red'],
  submitted: ['Submitted', 'blue'],
  in_progress: ['In progress', 'blue'],
  revision_requested: ['Revision requested', 'amber'],
  present: ['Present', 'green'],
  late: ['Late', 'amber'],
  half_day: ['Half day', 'amber'],
  absent: ['Absent', 'red'],
  on_leave: ['On leave', 'violet'],
  holiday: ['Holiday', 'gray'],
  weekend: ['Weekend', 'gray'],
  wfh: ['Work from home', 'blue'],
  due_today: ['Due today', 'blue'],
  late_allowed: ['Not submitted (late allowed)', 'amber'],
  missed: ['Missed', 'red'],
  missing: ['Missing', 'red'],
  not_started: ['Not started', 'gray'],
  generated: ['Draft', 'gray'],
  issued: ['Issued', 'green'],
  superseded: ['Superseded', 'gray'],
  revoked: ['Revoked', 'red'],
  draft: ['Draft', 'gray'],
}
const TONE = { gray: 'gray', blue: 'blue', amber: 'amber', green: 'green', red: 'red', violet: 'violet', indigo: 'indigo' }

export function WsBadge({ status, className }) {
  if (!status) return null
  const m = WS[status]
  if (m) return <Badge tone={TONE[m[1]]} className={className}>{m[0]}</Badge>
  return <span className={cx('inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset', statusTone(status), className)}>{statusLabel(status)}</span>
}
export const wsLabel = (s) => WS[s]?.[0] ?? statusLabel(s)

export const CATEGORY = { learning: 'Learning', development: 'Development', research: 'Research', documentation: 'Documentation', meeting: 'Meeting', review: 'Review' }
export const PRIORITY_TONE = { high: 'red', medium: 'amber', low: 'gray' }
export const LEAVE_TYPE = { sick: 'Sick', personal: 'Personal', academic: 'Academic', emergency: 'Emergency' }
export const RECOMMEND = { pass_distinction: 'Pass with distinction', pass: 'Pass', not_satisfactory: 'Not satisfactory' }
export const RISK = { green: ['On track', 'green'], amber: ['Needs attention', 'amber'], red: ['At risk', 'red'] }

export function RiskBadge({ risk }) {
  if (!risk) return null
  const [l, t] = RISK[risk]
  return <Badge tone={t}><span className={cx('h-1.5 w-1.5 rounded-full', { green: 'bg-emerald-500', amber: 'bg-amber-500', red: 'bg-rose-500' }[risk])} />{l}</Badge>
}

export function Stars({ value, onChange, size = 'md' }) {
  const [hover, setHover] = useState(0)
  const s = size === 'sm' ? 'h-4 w-4' : 'h-6 w-6'
  return (
    <div className="inline-flex items-center gap-0.5" onMouseLeave={() => setHover(0)}>
      {[1, 2, 3, 4, 5].map((n) => {
        const on = n <= (hover || value || 0)
        const star = <Star className={cx(s, on ? 'fill-amber-400 text-amber-400' : 'text-slate-300')} />
        return onChange ? (
          <button key={n} type="button" aria-label={`${n} of 5`} onMouseEnter={() => setHover(n)} onClick={() => onChange(n)} className="rounded p-0.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">{star}</button>
        ) : <span key={n}>{star}</span>
      })}
    </div>
  )
}

export function Metric({ label, value, suffix = '%', min, hint }) {
  const v = value === null || value === undefined ? null : Number(value)
  const bad = min !== undefined && v !== null && v < min
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-4">
      <p className="text-xs font-medium text-slate-500">{label}</p>
      <p className={cx('mt-1 text-2xl font-semibold', bad ? 'text-rose-600' : 'text-slate-900')}>{v === null ? '—' : `${v}${suffix}`}</p>
      {hint && <p className="mt-0.5 text-xs text-slate-400">{hint}</p>}
    </div>
  )
}

/** Simple key/value list of form data -> FormData (skips null/undefined). */
export function toForm(obj) {
  const f = new FormData()
  for (const [k, v] of Object.entries(obj)) if (v !== null && v !== undefined && v !== '') f.append(k, v)
  return f
}
