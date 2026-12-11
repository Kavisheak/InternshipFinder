import { useEffect, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { Megaphone, X } from 'lucide-react'
import { api } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { cx } from '../ui'

/** Banner of live, undismissed announcements at the top of every page (students, HR, mentors). */
export default function AnnouncementBanner() {
  const { user } = useAuth()
  const [items, setItems] = useState([])
  const show = ['student', 'company', 'mentor'].includes(user.role)
  const { pathname } = useLocation()
  const onPage = pathname.endsWith('/announcements')
  useEffect(() => {
    if (!show) return
    api.get('/announcements', { silent: true }).then((d) => setItems(d.announcements.filter((a) => !a.dismissed))).catch(() => {})
  }, [show, pathname])
  if (onPage) return null
  if (!items.length) return null
  const a = items[0]
  const dismiss = async () => {
    setItems((xs) => xs.slice(1))
    await api.post(`/announcements/${a.id}/dismiss`).catch(() => {})
  }
  return (
    <div className={cx('mb-6 flex items-start gap-3 rounded-xl border p-4', a.level === 'important' ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-brand-200 bg-brand-50 text-brand-900')} role="status">
      <Megaphone className="mt-0.5 h-5 w-5 shrink-0 opacity-80" />
      <div className="min-w-0 flex-1 text-sm">
        <p className="font-semibold">{a.title} <span className="font-normal opacity-70">· {a.from}</span></p>
        <p className="mt-0.5 line-clamp-2 whitespace-pre-wrap opacity-90">{a.body}</p>
        <Link to={`/${user.role}/announcements`} className="mt-1 inline-block text-xs font-medium underline">{items.length > 1 ? `See all ${items.length} announcements` : 'Open announcements'}</Link>
      </div>
      <button type="button" aria-label="Dismiss announcement" onClick={dismiss} className="rounded-lg p-1 opacity-60 hover:bg-white/60 hover:opacity-100"><X className="h-4 w-4" /></button>
    </div>
  )
}
