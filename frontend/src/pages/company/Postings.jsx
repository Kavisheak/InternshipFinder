import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Archive, Eye, MoreHorizontal, Pause, Pencil, Play, Plus, Send, Trash2, XCircle, Megaphone } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Alert, Button, ConfirmDialog, EmptyState, Loadable, PageHeader, StatusBadge, Tabs } from '../../components/ui'
import DataTable from '../../components/DataTable'

const ACTIONS = {
  draft: [['submit', 'Publish', Send], ['delete', 'Delete draft', Trash2]],
  returned: [['submit', 'Resubmit', Send], ['delete', 'Delete', Trash2]],
  published: [['pause', 'Pause', Pause], ['close', 'Close applications', XCircle]],
  paused: [['resume', 'Resume', Play], ['close', 'Close applications', XCircle]],
  closed: [['archive', 'Archive', Archive]],
  filled: [['reopen', 'Reopen', Play], ['archive', 'Archive', Archive]],
  expired: [['reopen', 'Reopen', Play], ['archive', 'Archive', Archive]],
}
const DANGER = ['delete', 'close', 'archive']

function RowMenu({ p, onAction }) {
  const [open, setOpen] = useState(false)
  const navigate = useNavigate()
  const acts = ACTIONS[p.status] || []
  return (
    <div className="relative" onClick={(e) => e.stopPropagation()}>
      <button type="button" aria-label="Actions" onClick={() => setOpen((o) => !o)} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100"><MoreHorizontal className="h-5 w-5" /></button>
      {open && (
        <>
          <div className="fixed inset-0 z-10" onClick={() => setOpen(false)} />
          <div className="absolute right-0 z-20 mt-1 w-48 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
            <button type="button" className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-slate-50" onClick={() => navigate(`/company/applications?posting=${p.id}`)}><Eye className="h-4 w-4 text-slate-400" />View applicants</button>
            {!['closed', 'archived'].includes(p.status) && <button type="button" className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-slate-50" onClick={() => navigate(`/company/postings/${p.id}/edit`)}><Pencil className="h-4 w-4 text-slate-400" />Edit</button>}
            {acts.map(([a, label, Icon]) => (
              <button key={a} type="button" className={`flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-slate-50 ${DANGER.includes(a) ? 'text-rose-600' : ''}`} onClick={() => { setOpen(false); onAction(p, a, label) }}><Icon className="h-4 w-4 opacity-60" />{label}</button>
            ))}
          </div>
        </>
      )}
    </div>
  )
}

export default function Postings() {
  const state = useApi('/company/postings')
  const [tab, setTab] = useState('active')
  const [pending, setPending] = useState(null)
  const navigate = useNavigate()
  const groups = (rows) => ({
    active: rows.filter((p) => ['published', 'paused', 'pending_review'].includes(p.status)),
    drafts: rows.filter((p) => ['draft', 'returned'].includes(p.status)),
    closed: rows.filter((p) => ['closed', 'filled', 'expired', 'archived'].includes(p.status)),
    all: rows,
  })
  return (
    <>
      <PageHeader title="Postings" subtitle="Create, publish and manage your internship postings." actions={<Button icon={Plus} to="/company/postings/new">New posting</Button>} />
      <Loadable state={state}>
        {(d) => {
          const g = groups(d.postings)
          const returned = d.postings.filter((p) => p.status === 'returned')
          return (
            <>
              {returned.map((p) => <Alert key={p.id} className="mb-4" tone="amber" title={`"${p.title}" was returned by the administrator`} action={<Button size="sm" variant="secondary" to={`/company/postings/${p.id}/edit`}>Edit</Button>}>{p.review_comment}</Alert>)}
              <Tabs className="mb-4" value={tab} onChange={setTab} tabs={[
                { key: 'active', label: 'Active', count: g.active.length }, { key: 'drafts', label: 'Drafts', count: g.drafts.length },
                { key: 'closed', label: 'Closed', count: g.closed.length }, { key: 'all', label: 'All', count: g.all.length },
              ]} />
              <DataTable filename="postings" rows={g[tab]} onRowClick={(p) => navigate(`/company/applications?posting=${p.id}`)}
                empty={<EmptyState icon={Megaphone} title="No postings here" action={tab !== 'closed' && <Button icon={Plus} to="/company/postings/new">Create a posting</Button>} />}
                columns={[
                  { key: 'title', header: 'Title', render: (p) => <div><Link to={`/company/postings/${p.id}/edit`} onClick={(e) => e.stopPropagation()} className="font-medium text-slate-900 hover:text-brand-700">{p.title}</Link><p className="text-xs text-slate-500">{p.department || 'No department'}</p></div> },
                  { key: 'status', header: 'Status', render: (p) => <StatusBadge status={p.status} /> },
                  { key: 'applications', header: 'Applicants', render: (p) => <span>{p.applications}{p.new_applications > 0 && <span className="ml-2 rounded-full bg-brand-100 px-1.5 py-0.5 text-xs font-medium text-brand-700">{p.new_applications} new</span>}</span> },
                  { key: 'accepted', header: 'Seats filled', render: (p) => `${p.accepted} / ${p.seats}`, sort: (p) => p.accepted / p.seats },
                  { key: 'deadline', header: 'Deadline', render: (p) => fmtDate(p.deadline) },
                  { key: 'menu', header: '', sort: false, csv: false, render: (p) => <RowMenu p={p} onAction={(post, action, label) => setPending({ post, action, label })} /> },
                ]} />
            </>
          )
        }}
      </Loadable>
      <ConfirmDialog open={Boolean(pending)} onClose={() => setPending(null)} title={pending ? `${pending.label}?` : ''} confirmLabel={pending?.label} tone={pending && DANGER.includes(pending.action) ? 'danger' : 'primary'}
        message={pending && ({
          submit: 'The posting will go live (or to the administrator for approval if moderation is on).',
          delete: 'The draft will be removed.',
          close: 'No new applications will be accepted. You can still process existing applicants.',
          pause: 'The posting is hidden from students until you resume it.',
          archive: 'The posting moves to your archive.',
          reopen: 'Make sure the deadline is in the future and seats are available.',
          resume: 'The posting becomes visible to students again.',
        }[pending.action])}
        onConfirm={async () => { const r = await api.post(`/company/postings/${pending.post.id}/action`, { action: pending.action }); state.reload(); return r }} />
    </>
  )
}
