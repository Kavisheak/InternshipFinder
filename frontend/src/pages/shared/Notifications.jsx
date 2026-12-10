import { useNavigate } from 'react-router-dom'
import { Bell, CheckCheck } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { fmtDateTime, fmtRelative } from '../../lib/format'
import { Button, Card, EmptyState, Loadable, PageHeader, cx } from '../../components/ui'

export default function Notifications() {
  const state = useApi('/notifications')
  const { refresh } = useAuth()
  const navigate = useNavigate()
  const markAll = async () => {
    await api.post('/notifications/read', {})
    await state.reload()
    refresh()
  }
  const open = async (n) => {
    if (!n.read) await api.post('/notifications/read', { id: n.id }).catch(() => {})
    refresh()
    if (n.link) navigate(n.link)
    else state.reload()
  }
  return (
    <>
      <PageHeader title="Notifications" subtitle="Updates about your account and activity." actions={state.data?.unread > 0 && <Button variant="secondary" icon={CheckCheck} onClick={markAll}>Mark all as read</Button>} />
      <Loadable state={state}>
        {(d) => (
          <Card padded={false}>
            {d.notifications.length === 0 ? <EmptyState icon={Bell} title="No notifications yet" text="We'll let you know when something changes." /> : (
              <ul className="divide-y divide-slate-100">
                {d.notifications.map((n) => (
                  <li key={n.id}>
                    <button type="button" onClick={() => open(n)} className={cx('flex w-full items-start gap-4 px-5 py-4 text-left hover:bg-slate-50', !n.read && 'bg-brand-50/40')}>
                      <span className={cx('mt-2 h-2 w-2 shrink-0 rounded-full', n.read ? 'bg-slate-200' : 'bg-brand-500')} />
                      <span className="min-w-0 flex-1">
                        <span className={cx('block text-sm', n.read ? 'text-slate-700' : 'font-semibold text-slate-900')}>{n.title}</span>
                        {n.body && <span className="mt-0.5 block text-sm text-slate-500">{n.body}</span>}
                      </span>
                      <span className="shrink-0 text-xs text-slate-400" title={fmtDateTime(n.created_at)}>{fmtRelative(n.created_at)}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )}
      </Loadable>
    </>
  )
}
