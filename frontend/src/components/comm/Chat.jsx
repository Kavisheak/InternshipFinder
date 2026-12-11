import { useCallback, useEffect, useRef, useState } from 'react'
import toast from 'react-hot-toast'
import { Lock, Paperclip, Send, X } from 'lucide-react'
import { api, fileUrl } from '../../lib/api'
import { fmtDate, fmtTime } from '../../lib/format'
import { Avatar, Button, Spinner, cx } from '../ui'

const ROLE = { student: 'Intern', mentor: 'Mentor', company: 'HR', admin: 'Admin' }
const POLL_MS = 10000

const dayKey = (iso) => (iso ? new Date(iso).toDateString() : '')

/**
 * One chat thread of an internship. Loads the history, polls for new messages every 10 s
 * while open, and lets participants send text and/or a file. Read-only viewers see a notice.
 */
export default function ChatThread({ internshipId, thread, onRead, onSent, className }) {
  const [msgs, setMsgs] = useState(null)
  const [canWrite, setCanWrite] = useState(false)
  const [text, setText] = useState('')
  const [file, setFile] = useState(null)
  const [busy, setBusy] = useState(false)
  const end = useRef(null)
  const fileInput = useRef(null)
  const lastId = useRef(0)
  const readCb = useRef(onRead)
  useEffect(() => { readCb.current = onRead }, [onRead])

  const load = useCallback(async (initial) => {
    try {
      const d = await api.get(`/internships/${internshipId}/messages?thread=${thread}&after=${initial ? 0 : lastId.current}`)
      setCanWrite(d.can_write)
      if (d.messages.length || initial) {
        setMsgs((m) => (initial ? d.messages : [...(m || []), ...d.messages.filter((x) => !(m || []).some((y) => y.id === x.id))]))
        if (d.messages.length) lastId.current = d.messages[d.messages.length - 1].id
        if (d.messages.length) readCb.current?.()
      }
    } catch (e) {
      if (initial) {
        toast.error(e.message)
        setMsgs([])
      }
    }
  }, [internshipId, thread])

  useEffect(() => {
    lastId.current = 0
    setMsgs(null)
    load(true)
    const t = setInterval(() => document.visibilityState === 'visible' && load(false), POLL_MS)
    return () => clearInterval(t)
  }, [load])

  useEffect(() => {
    end.current?.scrollIntoView({ block: 'end' })
  }, [msgs?.length])

  const send = async (e) => {
    e.preventDefault()
    if (!text.trim() && !file) return
    const fd = new FormData()
    fd.append('thread', thread)
    fd.append('body', text.trim())
    if (file) fd.append('file', file)
    setBusy(true)
    try {
      const d = await api.post(`/internships/${internshipId}/messages`, fd)
      setMsgs((m) => [...(m || []), d.message])
      lastId.current = d.message.id
      setText('')
      setFile(null)
      onSent?.(d.message)
    } catch (err) {
      toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className={cx('flex min-h-0 flex-col', className)}>
      <div className="min-h-0 flex-1 space-y-1 overflow-y-auto px-4 py-4" aria-live="polite">
        {msgs === null && <div className="flex justify-center py-10"><Spinner /></div>}
        {msgs?.length === 0 && <p className="py-10 text-center text-sm text-slate-400">No messages yet. {canWrite ? 'Say hello!' : ''}</p>}
        {msgs?.map((m, idx) => {
          const prev = msgs[idx - 1]
          const newDay = !prev || dayKey(prev.created_at) !== dayKey(m.created_at)
          const grouped = prev && !newDay && prev.sender_name === m.sender_name
          return (
            <div key={m.id}>
              {newDay && <p className="my-3 text-center text-[11px] font-medium uppercase tracking-wide text-slate-400">{fmtDate(m.created_at)}</p>}
              <div className={cx('flex gap-2', m.mine ? 'justify-end' : 'justify-start', !grouped && 'mt-3')}>
                {!m.mine && <div className="w-8 shrink-0">{!grouped && <Avatar name={m.sender_name} size="sm" />}</div>}
                <div className={cx('max-w-[80%] sm:max-w-[70%]', m.mine && 'text-right')}>
                  {!grouped && !m.mine && <p className="mb-0.5 text-xs text-slate-500">{m.sender_name} · {ROLE[m.sender_role] || m.sender_role}</p>}
                  <div className={cx('inline-block rounded-2xl px-3.5 py-2 text-left text-sm', m.mine ? 'rounded-br-md bg-brand-600 text-white' : 'rounded-bl-md bg-slate-100 text-slate-800')}>
                    {m.body && <p className="whitespace-pre-wrap break-words">{m.body}</p>}
                    {m.file && (
                      <a href={fileUrl(m.file.id)} target="_blank" rel="noreferrer" className={cx('mt-1 flex items-center gap-1.5 text-xs underline', m.mine ? 'text-white/90' : 'text-brand-700')}>
                        <Paperclip className="h-3.5 w-3.5" />{m.file.name}
                      </a>
                    )}
                  </div>
                  <p className="mt-0.5 text-[10px] text-slate-400">{fmtTime(m.created_at)}</p>
                </div>
              </div>
            </div>
          )
        })}
        <div ref={end} />
      </div>
      {canWrite ? (
        <form onSubmit={send} className="border-t border-slate-100 p-3">
          {file && (
            <div className="mb-2 inline-flex items-center gap-2 rounded-lg bg-slate-100 px-2.5 py-1 text-xs text-slate-700">
              <Paperclip className="h-3.5 w-3.5" />{file.name}
              <button type="button" aria-label="Remove file" onClick={() => setFile(null)} className="text-slate-400 hover:text-slate-700"><X className="h-3.5 w-3.5" /></button>
            </div>
          )}
          <div className="flex items-end gap-2">
            <input ref={fileInput} type="file" className="hidden" accept=".pdf,.docx,.jpg,.jpeg,.png,.webp" onChange={(e) => { setFile(e.target.files?.[0] || null); e.target.value = '' }} />
            <button type="button" aria-label="Attach a file" onClick={() => fileInput.current?.click()} className="rounded-lg p-2.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"><Paperclip className="h-5 w-5" /></button>
            <textarea
              value={text}
              onChange={(e) => setText(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) send(e) }}
              rows={1}
              maxLength={4000}
              placeholder="Write a message… (Enter to send, Shift+Enter for a new line)"
              aria-label="Message"
              className="max-h-32 min-h-[42px] flex-1 resize-none rounded-xl border-0 bg-slate-50 px-3.5 py-2.5 text-sm ring-1 ring-inset ring-slate-200 placeholder:text-slate-400 focus:bg-white focus:ring-2 focus:ring-brand-500"
            />
            <Button type="submit" icon={Send} loading={busy} disabled={!text.trim() && !file} aria-label="Send">Send</Button>
          </div>
        </form>
      ) : (
        msgs !== null && <p className="flex items-center justify-center gap-1.5 border-t border-slate-100 p-3 text-xs text-slate-500"><Lock className="h-3.5 w-3.5" />You can read this conversation but not write in it.</p>
      )}
    </div>
  )
}
