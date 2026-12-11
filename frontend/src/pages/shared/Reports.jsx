import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Download, Printer } from 'lucide-react'
import { useApi } from '../../lib/api'
import { downloadCsv, fmtDate, statusLabel, todayStr } from '../../lib/format'
import { Button, Card, EmptyState, Input, Loadable, PageHeader, Select, StatusBadge, cx } from '../../components/ui'
import { RiskBadge } from '../../components/internship/shared'

const pct = (v) => (v === null || v === undefined ? '—' : `${v}%`)
const num = (v) => (v === null || v === undefined ? '—' : v)
const yearAgo = () => {
  const d = new Date()
  d.setFullYear(d.getFullYear() - 1)
  d.setDate(d.getDate() + 1)
  return d.toISOString().slice(0, 10)
}

/** A simple table section with its own CSV export. columns: [{ key, header, render?, align? }] */
function Section({ title, subtitle, rows, columns, filename, empty = 'No data for this period.', onRowClick }) {
  return (
    <Card title={title} subtitle={subtitle} bodyClassName="p-0" className="break-inside-avoid"
      actions={rows.length > 0 && <Button size="sm" variant="secondary" icon={Download} className="print:hidden" onClick={() => downloadCsv(filename, columns.map((c) => ({ key: c.key, header: c.header, csv: c.csv })), rows)}>CSV</Button>}>
      {rows.length ? (
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50/80">
              <tr>{columns.map((c) => <th key={c.key} className={cx('whitespace-nowrap px-4 py-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500', c.align === 'right' ? 'text-right' : 'text-left')}>{c.header}</th>)}</tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {rows.map((r, idx) => (
                <tr key={idx} onClick={onRowClick ? () => onRowClick(r) : undefined} className={cx(onRowClick && 'cursor-pointer hover:bg-brand-50/40')}>
                  {columns.map((c) => <td key={c.key} className={cx('px-4 py-2.5 text-slate-700', c.align === 'right' && 'text-right tabular-nums')}>{c.render ? c.render(r) : num(r[c.key])}</td>)}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : <p className="px-5 py-8 text-center text-sm text-slate-400">{empty}</p>}
    </Card>
  )
}

function Kpis({ items }) {
  return (
    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      {items.map(([label, value, hint]) => (
        <div key={label} className="rounded-xl border border-slate-200 bg-white p-5 shadow-card break-inside-avoid">
          <p className="text-sm text-slate-500">{label}</p>
          <p className="text-2xl font-semibold text-slate-900">{value}</p>
          {hint && <p className="text-xs text-slate-400">{hint}</p>}
        </div>
      ))}
    </div>
  )
}

function Funnel({ f }) {
  const steps = [['Applications', f.applications], ['Shortlisted', f.shortlisted], ['Interviewed', f.interviewed], ['Offered', f.offered], ['Accepted', f.accepted]]
  const max = Math.max(1, f.applications)
  return (
    <Card title="Hiring funnel" subtitle="Applications made in the period and how far they got." className="break-inside-avoid">
      <ul className="space-y-2.5">
        {steps.map(([label, v]) => (
          <li key={label} className="grid grid-cols-[7rem_1fr_3rem] items-center gap-3 text-sm">
            <span className="text-slate-600">{label}</span>
            <span className="h-3 overflow-hidden rounded-full bg-slate-100"><span className="block h-full rounded-full bg-brand-500" style={{ width: `${(v / max) * 100}%` }} /></span>
            <span className="text-right font-medium tabular-nums text-slate-900">{v}</span>
          </li>
        ))}
      </ul>
    </Card>
  )
}

function MonthChart({ rows }) {
  const max = Math.max(1, ...rows.map((r) => Math.max(r.applications, r.placements, r.completions)))
  const series = [['applications', 'Applications', 'bg-brand-300'], ['placements', 'Placements', 'bg-brand-600'], ['completions', 'Completions', 'bg-emerald-500']]
  return (
    <Card title="By month" subtitle="Applications, internships started and internships completed." className="break-inside-avoid">
      <div className="mb-3 flex flex-wrap gap-4 text-xs text-slate-600">
        {series.map(([, l, c]) => <span key={l} className="inline-flex items-center gap-1.5"><span className={cx('h-2.5 w-2.5 rounded-sm', c)} />{l}</span>)}
      </div>
      <div className="flex h-40 items-end gap-1" role="img" aria-label="Monthly applications, placements and completions">
        {rows.map((r) => (
          <div key={r.month} className="flex min-w-0 flex-1 flex-col items-center gap-1">
            <div className="flex h-32 w-full items-end justify-center gap-0.5">
              {series.map(([k, l, c]) => <span key={k} title={`${l}: ${r[k]}`} className={cx('w-1.5 rounded-t', c)} style={{ height: `${(r[k] / max) * 100}%`, minHeight: r[k] ? 2 : 0 }} />)}
            </div>
            <span className="text-[10px] text-slate-500">{new Date(`${r.month}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'short' })}</span>
          </div>
        ))}
      </div>
    </Card>
  )
}

function RangeBar({ range, setRange, title, subtitle }) {
  return (
    <PageHeader title={title} subtitle={subtitle}
      actions={<div className="flex flex-wrap items-end gap-2 print:hidden">
        <Input type="date" label="From" value={range.from} max={range.to} onChange={(e) => setRange({ ...range, from: e.target.value })} className="w-40" />
        <Input type="date" label="To" value={range.to} min={range.from} max={todayStr()} onChange={(e) => setRange({ ...range, to: e.target.value })} className="w-40" />
        <Button variant="secondary" icon={Printer} onClick={() => window.print()}>Print / PDF</Button>
      </div>} />
  )
}

const internColumns = (withMentor) => [
  { key: 'student_name', header: 'Intern', render: (r) => <div><p className="font-medium text-slate-900">{r.student_name}</p><p className="text-xs text-slate-500">{r.title}</p></div> },
  ...(withMentor ? [{ key: 'mentor', header: 'Mentor' }] : []),
  { key: 'status', header: 'Status', render: (r) => <StatusBadge status={r.status} />, csv: (r) => statusLabel(r.status) },
  { key: 'attendance_percent', header: 'Attendance', align: 'right', render: (r) => pct(r.attendance_percent) },
  { key: 'task_percent', header: 'Tasks done', align: 'right', render: (r) => pct(r.task_percent) },
  { key: 'log_percent', header: 'Logs', align: 'right', render: (r) => pct(r.log_percent) },
  { key: 'mid_average', header: 'Mid eval', align: 'right' },
  { key: 'final_average', header: 'Final eval', align: 'right' },
  { key: 'final_score', header: 'Score', align: 'right' },
  { key: 'risk', header: 'Risk', render: (r) => (['completed', 'certified', 'incomplete', 'resigned', 'terminated'].includes(r.status) ? '—' : <RiskBadge risk={r.risk} />), csv: (r) => r.risk },
]

export function AdminReports() {
  const [range, setRange] = useState({ from: yearAgo(), to: todayStr() })
  const state = useApi(`/admin/reports?from=${range.from}&to=${range.to}`)
  return (
    <div className="print-report">
      <RangeBar range={range} setRange={setRange} title="Reports" subtitle="Platform-wide placements, outcomes and quality. Each table exports to CSV; print the page for a PDF." />
      <Loadable state={state}>
        {(d) => (
          <div className="space-y-6">
            <p className="hidden text-sm text-slate-500 print:block">Period: {fmtDate(d.range.from)} – {fmtDate(d.range.to)}</p>
            <Kpis items={[
              ['Applications', d.summary.applications], ['Internships started', d.summary.placements, `${d.summary.active_now} running now`],
              ['Completed', d.summary.completed, `Completion rate ${pct(d.summary.completion_rate)}`], ['Certificates issued', d.summary.certificates],
              ['Average final score', num(d.summary.avg_final_score)], ['Late daily logs', pct(d.summary.late_log_rate)],
              ['Open disputes', d.summary.open_disputes], ['Open problem reports', d.summary.open_reports],
            ]} />
            <div className="grid gap-6 lg:grid-cols-2">
              <MonthChart rows={d.by_month} />
              <Funnel f={d.funnel} />
            </div>
            <Section title="Placements by company" filename="placements-by-company" rows={d.by_company} columns={[
              { key: 'company', header: 'Company' }, { key: 'placements', header: 'Started', align: 'right' }, { key: 'active', header: 'Running', align: 'right' },
              { key: 'completed', header: 'Completed', align: 'right' }, { key: 'dropped', header: 'Did not complete', align: 'right' },
              { key: 'avg_final_score', header: 'Avg score', align: 'right' }, { key: 'avg_rating', header: 'Student rating', align: 'right' },
            ]} />
            <Section title="Mentor workload" subtitle="Current interns per mentor against their capacity, and their review queue." filename="mentor-workload" rows={d.mentor_workload} columns={[
              { key: 'mentor', header: 'Mentor' }, { key: 'company', header: 'Company' }, { key: 'active_interns', header: 'Interns', align: 'right' },
              { key: 'capacity', header: 'Capacity', align: 'right' }, { key: 'load_percent', header: 'Load', align: 'right', render: (r) => pct(r.load_percent) },
              { key: 'tasks_to_review', header: 'Tasks to review', align: 'right' }, { key: 'logs_to_review', header: 'Logs to review', align: 'right' },
            ]} />
            <Section title="Average evaluation scores" subtitle="HR-approved mentor evaluations (1–5)." filename="evaluation-averages" rows={d.evaluations} columns={[
              { key: 'company', header: 'Company' }, { key: 'mid_average', header: 'Mid-term', align: 'right' }, { key: 'final_average', header: 'Final', align: 'right' },
              { key: 'evaluations', header: 'Evaluations', align: 'right' }, { key: 'distinction', header: 'Distinctions', align: 'right' }, { key: 'not_satisfactory', header: 'Not satisfactory', align: 'right' },
            ]} />
            <Section title="Company ratings from students" filename="company-ratings" rows={d.ratings} columns={[
              { key: 'company', header: 'Company' }, { key: 'surveys', header: 'Surveys', align: 'right' }, { key: 'company_rating', header: 'Company', align: 'right' },
              { key: 'mentor_rating', header: 'Mentor', align: 'right' }, { key: 'learning_rating', header: 'Learning', align: 'right' },
              { key: 'would_recommend_percent', header: 'Would recommend', align: 'right', render: (r) => pct(r.would_recommend_percent) },
            ]} />
            <Section title="Internships not completed" subtitle="Dropout reasons: resigned, terminated or marked incomplete." filename="dropouts" rows={d.dropouts} empty="No internships ended without completion in this period." columns={[
              { key: 'student_name', header: 'Intern' }, { key: 'company', header: 'Company' }, { key: 'title', header: 'Role' },
              { key: 'status', header: 'Outcome', render: (r) => <StatusBadge status={r.status} />, csv: (r) => statusLabel(r.status) },
              { key: 'reason', header: 'Reason', render: (r) => <span className="line-clamp-2 max-w-md">{r.reason || '—'}</span> }, { key: 'date', header: 'Date', render: (r) => fmtDate(r.date) },
            ]} />
          </div>
        )}
      </Loadable>
    </div>
  )
}

export function CompanyReports() {
  const navigate = useNavigate()
  const [range, setRange] = useState({ from: yearAgo(), to: todayStr() })
  const state = useApi(`/company/reports?from=${range.from}&to=${range.to}`)
  return (
    <div className="print-report">
      <RangeBar range={range} setRange={setRange} title="Reports" subtitle="Your hiring funnel, offers, mentor load and intern performance." />
      <Loadable state={state}>
        {(d) => (
          <div className="space-y-6">
            <p className="hidden text-sm text-slate-500 print:block">Period: {fmtDate(d.range.from)} – {fmtDate(d.range.to)}</p>
            <Kpis items={[
              ['Applications', d.summary.applications], ['Offers sent', d.summary.offers, `Acceptance rate ${pct(d.summary.offer_acceptance_rate)}`],
              ['Average days to hire', num(d.summary.avg_days_to_hire), 'Application to accepted offer'], ['Current interns', d.summary.active_interns],
              ['Average attendance', pct(d.summary.avg_attendance)], ['Average task completion', pct(d.summary.avg_task_completion)],
              ['Average evaluation', `${num(d.summary.avg_mid_evaluation)} / ${num(d.summary.avg_final_evaluation)}`, 'Mid-term / final (1–5)'],
              ['Completion rate', pct(d.summary.completion_rate), `${d.summary.completed} completed · avg score ${num(d.summary.avg_final_score)}`],
            ]} />
            <div className="grid gap-6 lg:grid-cols-2">
              <Funnel f={d.funnel} />
              <Section title="Mentor load" filename="mentor-load" rows={d.mentors} empty="No mentors yet." columns={[
                { key: 'mentor', header: 'Mentor' }, { key: 'active_interns', header: 'Interns', align: 'right' }, { key: 'capacity', header: 'Capacity', align: 'right' },
                { key: 'load_percent', header: 'Load', align: 'right', render: (r) => pct(r.load_percent) }, { key: 'tasks_to_review', header: 'To review', align: 'right', render: (r) => r.tasks_to_review + r.logs_to_review, csv: (r) => r.tasks_to_review + r.logs_to_review },
              ]} />
            </div>
            <Section title="Applicants per posting" filename="funnel-by-posting" rows={d.by_posting} columns={[
              { key: 'posting', header: 'Posting' }, { key: 'applications', header: 'Applied', align: 'right' }, { key: 'shortlisted', header: 'Shortlisted', align: 'right' },
              { key: 'interviewed', header: 'Interviewed', align: 'right' }, { key: 'offered', header: 'Offered', align: 'right' }, { key: 'accepted', header: 'Accepted', align: 'right' },
              { key: 'conversion_percent', header: 'Conversion', align: 'right', render: (r) => pct(r.conversion_percent) },
            ]} />
            <Section title="Intern performance" subtitle="Interns whose internship overlaps the period. Click a row to open the workspace." filename="intern-performance" rows={d.interns}
              onRowClick={(r) => navigate(`/company/interns/${r.internship_id}`)} columns={internColumns(true)} />
          </div>
        )}
      </Loadable>
    </div>
  )
}

export function MentorReports() {
  const navigate = useNavigate()
  const [status, setStatus] = useState('running')
  const state = useApi(`/mentor/reports?status=${status}`)
  return (
    <div className="print-report">
      <PageHeader title="Intern progress" subtitle="Progress and risk for your interns, most at risk first."
        actions={<div className="flex items-end gap-2 print:hidden">
          <Select label="Show" value={status} onChange={(e) => setStatus(e.target.value)} className="w-44"><option value="running">Current interns</option><option value="all">All, including past</option></Select>
          <Button variant="secondary" icon={Printer} onClick={() => window.print()}>Print / PDF</Button>
        </div>} />
      <Loadable state={state}>
        {(d) => d.interns.length ? (
          <div className="space-y-6">
            <Kpis items={[['Interns', d.summary.interns], ['At risk', d.summary.at_risk], ['Need attention', d.summary.attention], ['On track', d.summary.interns - d.summary.at_risk - d.summary.attention]]} />
            <Section title="Progress and risk" filename="intern-progress" rows={d.interns} onRowClick={(r) => navigate(`/mentor/interns/${r.internship_id}`)} columns={[
              ...internColumns(false),
              { key: 'risk_reasons', header: 'Why', render: (r) => <span className="text-xs text-slate-500">{(r.risk_reasons || []).join('; ') || '—'}</span>, csv: (r) => (r.risk_reasons || []).join('; ') },
            ]} />
          </div>
        ) : <EmptyState title="No interns" text="Interns assigned to you appear here." />}
      </Loadable>
    </div>
  )
}
