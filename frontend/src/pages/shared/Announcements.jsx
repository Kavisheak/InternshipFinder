import { useEffect, useState } from 'react'
import { Megaphone, Pencil, Plus, Send, Undo2 } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDateTime, fromLocalInput, toLocalInput } from '../../lib/format'
import { useAuth } from '../../context/AuthContext'
import { Badge, Button, Card, Checkbox, ConfirmDialog, EmptyState, Input, Loadable, Modal, PageHeader, Select, Tabs, Textarea, cx, useAction } from '../../components/ui'

const STATUS = { live: ['Live', 'green'], scheduled: ['Scheduled', 'blue'], expired: ['Expired', 'gray'], withdrawn: ['Withdrawn', 'gray'] }

function Received() {
  const state = useApi('/announcements')
  return (
    <Loadable state={state}>
      {(d) => d.announcements.length ? (
        <ul className="space-y-3">
          {d.announcements.map((a) => (
            <li key={a.id} className={cx('rounded-xl border bg-white p-5 shadow-card', a.level === 'important' ? 'border-amber-200' : 'border-slate-200')}>
              <div className="mb-1 flex flex-wrap items-center gap-2">
                <p className="font-semibold text-slate-900">{a.title}</p>
                {a.level === 'important' && <Badge tone="amber">Important</Badge>}
              </div>
              <p className="mb-2 text-xs text-slate-500">From {a.from} · {fmtDateTime(a.starts_at)}{a.expires_at && ` · until ${fmtDateTime(a.expires_at)}`}</p>
              <p className="whitespace-pre-wrap text-sm text-slate-700">{a.body}</p>
            </li>
          ))}
        </ul>
      ) : <EmptyState icon={Megaphone} title="No announcements" text="Announcements from the platform, your company or your mentor appear here." />}
    </Loadable>
  )
}

function AnnouncementForm({ open, onClose, item, audiences, postings, onDone }) {
  const blank = { title: '', body: '', level: 'info', audience: audiences[0]?.value || '', posting_id: '', starts_at: '', expires_at: '', send_email: false }
  const [f, setF] = useState(blank)
  const [busy, run] = useAction()
  useEffect(() => {
    if (open) setF(item ? { ...blank, ...item, posting_id: item.posting_id || '', starts_at: toLocalInput(item.starts_at), expires_at: toLocalInput(item.expires_at) } : blank)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, item])
  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }))
  const locked = item?.delivered
  const submit = async () => {
    const body = { ...f, starts_at: fromLocalInput(f.starts_at), expires_at: fromLocalInput(f.expires_at), posting_id: f.posting_id || null }
    const r = await run(() => (item ? api.put(`/announcements/${item.id}`, body) : api.post('/announcements', body)))
    if (r) { onClose(); onDone() }
  }
  return (
    <Modal open={open} onClose={onClose} title={item ? 'Edit announcement' : 'New announcement'} size="lg"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button icon={Send} onClick={submit} loading={busy}>{item ? 'Save' : f.starts_at && new Date(f.starts_at) > new Date() ? 'Schedule' : 'Publish now'}</Button></>}>
      <div className="space-y-4">
        <Input label="Title" required maxLength={190} value={f.title} onChange={set('title')} />
        <Textarea label="Message" required rows={5} maxLength={5000} value={f.body} onChange={set('body')} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Select label="Send to" required value={f.audience} onChange={set('audience')} disabled={locked}>
            {audiences.map((a) => <option key={a.value} value={a.value}>{a.label}</option>)}
          </Select>
          <Select label="Priority" value={f.level} onChange={set('level')}>
            <option value="info">Normal</option><option value="important">Important (highlighted)</option>
          </Select>
          {postings.length > 0 && f.audience !== 'mentors' && (
            <Select label="Only interns of" value={f.posting_id} onChange={set('posting_id')} disabled={locked}>
              <option value="">All postings</option>
              {postings.map((p) => <option key={p.value} value={p.value}>{p.label}</option>)}
            </Select>
          )}
          <Input type="datetime-local" label="Start" hint="Leave empty to publish now." value={f.starts_at} onChange={set('starts_at')} disabled={locked} />
          <Input type="datetime-local" label="Expires" hint="Optional. It stops showing after this." value={f.expires_at} onChange={set('expires_at')} />
        </div>
        <Checkbox label="Also send by email" hint="Everyone in the audience also gets it by email when it starts." checked={!!f.send_email} onChange={set('send_email')} disabled={locked} />
        {locked && <p className="text-xs text-slate-500">This announcement has already been delivered, so its audience, start and email setting are fixed.</p>}
      </div>
    </Modal>
  )
}

function Manage() {
  const state = useApi('/announcements/manage')
  const [form, setForm] = useState(null)
  const [withdraw, setWithdraw] = useState(null)
  return (
    <Loadable state={state}>
      {(d) => (
        <>
          <Card title="Sent and scheduled" subtitle="Announcements show as a banner and in the notifications of everyone in the audience."
            actions={<Button icon={Plus} onClick={() => setForm({})}>New announcement</Button>} bodyClassName="p-0">
            {d.announcements.length ? (
              <ul className="divide-y divide-slate-100">
                {d.announcements.map((a) => (
                  <li key={a.id} className="flex flex-wrap items-start gap-4 px-5 py-4">
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <p className="font-medium text-slate-900">{a.title}</p>
                        <Badge tone={STATUS[a.status][1]}>{STATUS[a.status][0]}</Badge>
                        {a.level === 'important' && <Badge tone="amber">Important</Badge>}
                        {a.send_email && <Badge>Email</Badge>}
                      </div>
                      <p className="mt-0.5 line-clamp-2 text-sm text-slate-600">{a.body}</p>
                      <p className="mt-1 text-xs text-slate-500">
                        {a.audience_label}{a.posting_title && ` · ${a.posting_title}`} · {a.status === 'scheduled' ? `starts ${fmtDateTime(a.starts_at)}` : `from ${fmtDateTime(a.starts_at)}`}
                        {a.expires_at && ` · until ${fmtDateTime(a.expires_at)}`} · {a.delivered ? `${a.recipients} recipients · ${a.dismissals} dismissed` : 'not delivered yet'}
                      </p>
                    </div>
                    {['live', 'scheduled'].includes(a.status) && (
                      <div className="flex gap-2">
                        <Button size="sm" variant="secondary" icon={Pencil} onClick={() => setForm({ item: a })}>Edit</Button>
                        <Button size="sm" variant="ghost" icon={Undo2} onClick={() => setWithdraw(a)}>Withdraw</Button>
                      </div>
                    )}
                  </li>
                ))}
              </ul>
            ) : <EmptyState icon={Megaphone} title="No announcements yet" text="Write one to reach your audience." className="py-12" />}
          </Card>
          <AnnouncementForm open={!!form} onClose={() => setForm(null)} item={form?.item} audiences={d.audiences} postings={d.postings} onDone={state.reload} />
          <ConfirmDialog open={!!withdraw} onClose={() => setWithdraw(null)} title="Withdraw this announcement?" message="It stops showing to everyone. Notifications already sent stay in people’s lists." tone="danger" confirmLabel="Withdraw"
            onConfirm={async () => { const r = await api.post(`/announcements/${withdraw.id}/withdraw`); state.reload(); return r }} />
        </>
      )}
    </Loadable>
  )
}

/** Announcements page: what I received (students, HR, mentors) and what I send (admin, HR, mentors). */
export default function Announcements() {
  const { user } = useAuth()
  const canSend = ['admin', 'company', 'mentor'].includes(user.role)
  const canReceive = user.role !== 'admin'
  const [tab, setTab] = useState(canReceive ? 'received' : 'sent')
  const subtitle = { admin: 'Send a banner (and optional email) to everyone or to one role.', company: 'Announcements for your interns and mentors, and news from InternFinder.',
    mentor: 'Announcements for your interns, and news from your company and InternFinder.', student: 'News from InternFinder, your company and your mentor.' }[user.role]
  return (
    <>
      <PageHeader title="Announcements" subtitle={subtitle} />
      {canSend && canReceive && <Tabs className="mb-6" value={tab} onChange={setTab} tabs={[{ key: 'received', label: 'Received' }, { key: 'sent', label: 'Sent by me' }]} />}
      {tab === 'received' ? <Received /> : <Manage />}
    </>
  )
}
