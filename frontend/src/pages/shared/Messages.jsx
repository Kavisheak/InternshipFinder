import { useCallback, useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { ArrowLeft, MessagesSquare } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtRelative } from '../../lib/format'
import { useAuth } from '../../context/AuthContext'
import { Avatar, EmptyState, Loadable, PageHeader, cx } from '../../components/ui'
import ChatThread from '../../components/comm/Chat'

/** Inbox for students, mentors and company HR: conversations on the left, the open chat on the right. */
export default function Messages() {
  const { user, refresh } = useAuth()
  const state = useApi('/messages/inbox')
  const [params, setParams] = useSearchParams()
  const open = params.get('c') // "<internshipId>-<thread>"
  const [iid, thread] = open ? open.split('-') : [null, null]

  // Refresh the list every 30 s so new conversations and unread counts show up.
  const { reload, setData } = state
  useEffect(() => {
    const t = setInterval(() => document.visibilityState === 'visible' && reload(), 30000)
    return () => clearInterval(t)
  }, [reload])

  const onRead = useCallback(() => {
    setData((d) => d && { ...d, conversations: d.conversations.map((c) => (String(c.internship_id) === iid && c.thread === thread ? { ...c, unread: 0 } : c)) })
    refresh()
  }, [iid, thread, setData, refresh])

  const onSent = useCallback((m) => {
    setData((d) => d && { ...d, conversations: d.conversations.map((c) => (String(c.internship_id) === iid && c.thread === thread ? { ...c, last_message: m.body || 'Sent a file', last_mine: true, last_at: m.created_at } : c)) })
  }, [iid, thread, setData])

  const subtitle = { student: 'Talk to your mentor and the company HR team.', mentor: 'Conversations with your interns.', company: 'Conversations between HR and your interns.' }[user.role]

  return (
    <>
      <PageHeader title="Messages" subtitle={subtitle} />
      <Loadable state={state}>
        {(d) => {
          const current = d.conversations.find((c) => String(c.internship_id) === iid && c.thread === thread)
          if (!d.conversations.length) {
            return <EmptyState icon={MessagesSquare} title="No conversations yet" text={user.role === 'student' ? 'Conversations open once you have an internship with a mentor.' : 'When an intern writes to you, the conversation appears here.'} />
          }
          return (
            <div className="grid h-[calc(100vh-13rem)] min-h-[28rem] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card md:grid-cols-[18rem_1fr]">
              <ul className={cx('divide-y divide-slate-100 overflow-y-auto border-r border-slate-100', current && 'hidden md:block')}>
                {d.conversations.map((c) => {
                  const key = `${c.internship_id}-${c.thread}`
                  return (
                    <li key={key}>
                      <button type="button" onClick={() => setParams({ c: key })}
                        className={cx('flex w-full gap-3 px-4 py-3 text-left hover:bg-slate-50', key === open && 'bg-brand-50/60')}>
                        <Avatar name={c.with} size="sm" />
                        <span className="min-w-0 flex-1">
                          <span className="flex items-center justify-between gap-2">
                            <span className={cx('truncate text-sm', c.unread ? 'font-semibold text-slate-900' : 'font-medium text-slate-800')}>{c.with}</span>
                            {c.last_at && <span className="shrink-0 text-[11px] text-slate-400">{fmtRelative(c.last_at)}</span>}
                          </span>
                          <span className="block truncate text-xs text-slate-500">{c.subtitle}</span>
                          <span className="flex items-center justify-between gap-2">
                            <span className={cx('truncate text-xs', c.unread ? 'text-slate-700' : 'text-slate-400')}>{c.last_message ? `${c.last_mine ? 'You: ' : ''}${c.last_message}` : 'No messages yet'}</span>
                            {c.unread > 0 && <span className="shrink-0 rounded-full bg-brand-500 px-1.5 py-0.5 text-[10px] font-semibold text-white">{c.unread}</span>}
                          </span>
                        </span>
                      </button>
                    </li>
                  )
                })}
              </ul>
              {current ? (
                <div className="flex min-h-0 flex-col">
                  <div className="flex items-center gap-3 border-b border-slate-100 px-4 py-3">
                    <button type="button" aria-label="Back to conversations" onClick={() => setParams({})} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 md:hidden"><ArrowLeft className="h-4 w-4" /></button>
                    <Avatar name={current.with} size="sm" />
                    <div className="min-w-0">
                      <p className="truncate text-sm font-semibold text-slate-900">{current.with}</p>
                      <p className="truncate text-xs text-slate-500">{current.subtitle}</p>
                    </div>
                  </div>
                  <ChatThread key={open} internshipId={current.internship_id} thread={current.thread} onRead={onRead} onSent={onSent} className="flex-1" />
                </div>
              ) : (
                <div className="hidden items-center justify-center md:flex">
                  <EmptyState icon={MessagesSquare} title="Choose a conversation" text="Pick someone on the left to read and reply." />
                </div>
              )}
            </div>
          )
        }}
      </Loadable>
    </>
  )
}

/** Messages tab inside the internship workspace. */
export function MessagesTab({ internshipId }) {
  const { refresh } = useAuth()
  const [threads, setThreads] = useState(null)
  const [thread, setThread] = useState(null)
  useEffect(() => {
    api.get(`/internships/${internshipId}/messages`).then((d) => {
      setThreads(d.threads)
      setThread((t) => t || d.threads[0]?.key || null)
    }).catch(() => setThreads([]))
  }, [internshipId])
  const onRead = useCallback(() => {
    setThreads((ts) => ts?.map((t) => (t.key === thread ? { ...t, unread: 0 } : t)))
    refresh()
  }, [thread, refresh])
  if (threads === null) return null
  if (!threads.length) return <EmptyState icon={MessagesSquare} title="No conversations" text="Messages open once a mentor is assigned." />
  return (
    <div className="flex h-[calc(100vh-18rem)] min-h-[26rem] flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
      {threads.length > 1 && (
        <div className="flex gap-1 border-b border-slate-100 p-2">
          {threads.map((t) => (
            <button key={t.key} type="button" onClick={() => setThread(t.key)}
              className={cx('flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium', t.key === thread ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-50')}>
              {t.label}
              {t.unread > 0 && <span className="rounded-full bg-brand-500 px-1.5 py-0.5 text-[10px] font-semibold text-white">{t.unread}</span>}
            </button>
          ))}
        </div>
      )}
      {thread && <ChatThread key={thread} internshipId={internshipId} thread={thread} onRead={onRead} className="flex-1" />}
    </div>
  )
}
