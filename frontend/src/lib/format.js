// Display helpers. Server datetimes are ISO UTC ("...Z"); calendar dates are "YYYY-MM-DD" local dates.

const dateFmt = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const timeFmt = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' })
const weekdayFmt = new Intl.DateTimeFormat('en-GB', { weekday: 'short' })

function parse(v) {
  if (!v) return null
  if (/^\d{4}-\d{2}-\d{2}$/.test(v)) {
    const [y, m, d] = v.split('-').map(Number)
    return new Date(y, m - 1, d)
  }
  const d = new Date(v)
  return isNaN(d) ? null : d
}

export const fmtDate = (v) => (parse(v) ? dateFmt.format(parse(v)) : '—')
export const fmtTime = (v) => (parse(v) ? timeFmt.format(parse(v)) : '')
export const fmtDateTime = (v) => (parse(v) ? `${weekdayFmt.format(parse(v))}, ${dateFmt.format(parse(v))} · ${timeFmt.format(parse(v))}` : '—')

export function fmtRelative(v) {
  const d = parse(v)
  if (!d) return ''
  const s = Math.round((Date.now() - d.getTime()) / 1000)
  const abs = Math.abs(s)
  const unit = abs < 60 ? [s, 'second'] : abs < 3600 ? [Math.round(s / 60), 'minute'] : abs < 86400 ? [Math.round(s / 3600), 'hour'] : [Math.round(s / 86400), 'day']
  if (abs < 45) return 'just now'
  return new Intl.RelativeTimeFormat('en', { numeric: 'auto' }).format(-unit[0], unit[1])
}

export function daysUntil(dateStr) {
  const d = parse(dateStr)
  if (!d) return null
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  return Math.round((d - today) / 86400000)
}

export const money = (n) => (n === null || n === undefined || n === '' ? 'Unpaid' : `LKR ${Number(n).toLocaleString('en-LK')}`)

export const todayStr = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export const addDays = (dateStr, n) => {
  const d = parse(dateStr) || new Date()
  d.setDate(d.getDate() + n)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/** ISO (UTC) -> value for <input type="datetime-local"> in the browser's time zone. */
export function toLocalInput(iso) {
  const d = parse(iso)
  if (!d) return ''
  const p = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`
}

/** datetime-local value -> ISO UTC string for the API. */
export const fromLocalInput = (v) => (v ? new Date(v).toISOString() : null)

// ---------------------------------------------------------------- status labels and colours

const T = {
  gray: 'bg-slate-100 text-slate-700 ring-slate-200',
  blue: 'bg-sky-50 text-sky-700 ring-sky-200',
  indigo: 'bg-indigo-50 text-indigo-700 ring-indigo-200',
  amber: 'bg-amber-50 text-amber-800 ring-amber-200',
  green: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
  red: 'bg-rose-50 text-rose-700 ring-rose-200',
  violet: 'bg-violet-50 text-violet-700 ring-violet-200',
}

const STATUS = {
  // applications
  submitted: ['Submitted', 'gray'],
  under_review: ['Under review', 'blue'],
  shortlisted: ['Shortlisted', 'indigo'],
  interview_scheduled: ['Interview scheduled', 'violet'],
  no_show: ['No-show', 'red'],
  interviewed: ['Interviewed', 'indigo'],
  waitlisted: ['Waitlisted', 'amber'],
  selected: ['Selected', 'green'],
  offer_issued: ['Offer received', 'green'],
  offer_accepted: ['Offer accepted', 'green'],
  offer_declined: ['Offer declined', 'gray'],
  offer_expired: ['Offer expired', 'gray'],
  offer_withdrawn: ['Offer withdrawn', 'red'],
  offer_revoked: ['Offer revoked', 'red'],
  rejected: ['Not selected', 'red'],
  withdrawn: ['Withdrawn', 'gray'],
  auto_closed: ['Closed', 'gray'],
  // postings
  draft: ['Draft', 'gray'],
  pending_review: ['Pending approval', 'amber'],
  returned: ['Returned', 'amber'],
  published: ['Published', 'green'],
  paused: ['Paused', 'amber'],
  closed: ['Closed', 'gray'],
  filled: ['Filled', 'blue'],
  expired: ['Expired', 'gray'],
  archived: ['Archived', 'gray'],
  // companies
  pending: ['Pending verification', 'amber'],
  verified: ['Verified', 'green'],
  suspended: ['Suspended', 'red'],
  deactivated: ['Deactivated', 'gray'],
  // offers
  issued: ['Awaiting response', 'amber'],
  accepted: ['Accepted', 'green'],
  declined: ['Declined', 'gray'],
  revoked: ['Revoked', 'red'],
  // interviews
  scheduled: ['Scheduled', 'blue'],
  completed: ['Completed', 'green'],
  cancelled: ['Cancelled', 'gray'],
  // internships
  awaiting_mentor: ['Awaiting mentor', 'amber'],
  onboarding: ['Onboarding', 'blue'],
  active: ['Active', 'green'],
  on_hold: ['On hold', 'amber'],
  extended: ['Extended', 'indigo'],
  pending_completion: ['Pending completion', 'violet'],
  certified: ['Certified', 'green'],
  incomplete: ['Incomplete', 'red'],
  resigned: ['Resigned', 'gray'],
  terminated: ['Terminated', 'red'],
  // users
  disabled: ['Disabled', 'red'],
  available: ['Available', 'green'],
  on_leave: ['On leave', 'amber'],
  unavailable: ['Unavailable', 'gray'],
}

export const statusLabel = (s) => STATUS[s]?.[0] ?? (s ? s.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase()) : '')
export const statusTone = (s) => T[STATUS[s]?.[1] ?? 'gray']
export const toneClass = (tone) => T[tone] ?? T.gray

export const MODE_LABEL = { onsite: 'On-site', remote: 'Remote', hybrid: 'Hybrid', online: 'Online', phone: 'Phone' }

// ---------------------------------------------------------------- CSV

export function downloadCsv(filename, columns, rows) {
  const esc = (v) => {
    const s = v === null || v === undefined ? '' : String(v)
    // Neutralise spreadsheet formulas
    const safe = /^[=+\-@\t\r]/.test(s) ? `'${s}` : s
    return /[",\n]/.test(safe) ? `"${safe.replace(/"/g, '""')}"` : safe
  }
  const lines = [columns.map((c) => esc(c.header)).join(',')]
  for (const r of rows) lines.push(columns.map((c) => esc(c.csv ? c.csv(r) : r[c.key])).join(','))
  const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' })
  const a = document.createElement('a')
  a.href = URL.createObjectURL(blob)
  a.download = filename.endsWith('.csv') ? filename : `${filename}.csv`
  a.click()
  setTimeout(() => URL.revokeObjectURL(a.href), 1000)
}

export const initials = (name = '') =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0].toUpperCase())
    .join('') || '?'
