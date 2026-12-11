import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import {
  Bell, Bookmark, Briefcase, Building2, CalendarClock, ClipboardList, FileCheck2, FileText, GraduationCap, LayoutDashboard,
  LogOut, Menu, ScrollText, Search, Settings, ShieldCheck, UserCircle, UserCog, Users, UsersRound, X, Handshake, Megaphone, Award, Inbox, CalendarDays, ListChecks, Plane,
  MessagesSquare, Gavel, BarChart3, Flag, Radio,
} from 'lucide-react'
import { useAuth } from '../context/AuthContext'
import { api, fileUrl } from '../lib/api'
import { fmtRelative } from '../lib/format'
import { Alert, Avatar, Button, CompanyLogo, cx } from '../components/ui'
import AnnouncementBanner from '../components/comm/AnnouncementBanner'

function navFor(user) {
  if (user.role === 'student') {
    const stage = user.student?.internship?.status
    return [
      { section: 'Overview', items: [{ to: '/student', label: 'Dashboard', icon: LayoutDashboard, end: true }] },
      {
        section: 'Find internships',
        items: [
          { to: '/student/browse', label: 'Browse internships', icon: Search },
          { to: '/student/saved', label: 'Saved', icon: Bookmark },
        ],
      },
      {
        section: 'My progress',
        items: [
          { to: '/student/applications', label: 'My applications', icon: FileText },
          { to: '/student/interviews', label: 'Interviews', icon: CalendarClock },
          { to: '/student/offers', label: 'Offers', icon: Handshake },
          ...(stage && stage !== 'cancelled' ? [{ to: '/student/internship', label: 'My internship', icon: GraduationCap, highlight: true }] : []),
          ...(stage && !['cancelled', 'awaiting_mentor'].includes(stage) ? [{ to: '/student/messages', label: 'Messages', icon: MessagesSquare, badge: user.unread_messages }] : []),
        ],
      },
      {
        section: 'Account',
        items: [
          { to: '/student/profile', label: 'Profile & resume', icon: UserCircle },
          { to: '/student/announcements', label: 'Announcements', icon: Radio },
          { to: '/student/cases', label: 'Disputes & reports', icon: Flag },
          { to: '/student/notifications', label: 'Notifications', icon: Bell, badge: user.unread_notifications },
          { to: '/student/settings', label: 'Settings', icon: Settings },
        ],
      },
    ]
  }
  if (user.role === 'company') {
    return [
      { section: 'Overview', items: [{ to: '/company', label: 'Dashboard', icon: LayoutDashboard, end: true }] },
      {
        section: 'Hiring',
        items: [
          { to: '/company/postings', label: 'Postings', icon: Megaphone },
          { to: '/company/applications', label: 'Applications', icon: ClipboardList },
          { to: '/company/interviews', label: 'Interviews', icon: CalendarClock },
          { to: '/company/offers', label: 'Offers', icon: Handshake },
        ],
      },
      {
        section: 'Interns',
        items: [
          { to: '/company/mentors', label: 'Mentor allocation', icon: UserCog },
          { to: '/company/interns', label: 'Interns', icon: GraduationCap },
          { to: '/company/approvals', label: 'Approvals', icon: Inbox },
          { to: '/company/messages', label: 'Messages', icon: MessagesSquare, badge: user.unread_messages },
          { to: '/company/disputes', label: 'Disputes', icon: Gavel },
          { to: '/company/certificates', label: 'Certificates', icon: Award },
          { to: '/company/staff', label: 'Staff & departments', icon: UsersRound },
        ],
      },
      {
        section: 'Insights',
        items: [
          { to: '/company/reports', label: 'Reports', icon: BarChart3 },
          { to: '/company/announcements', label: 'Announcements', icon: Radio },
        ],
      },
      {
        section: 'Account',
        items: [
          { to: '/company/profile', label: 'Company profile', icon: Building2 },
          { to: '/company/cases', label: 'Report a problem', icon: Flag },
          { to: '/company/notifications', label: 'Notifications', icon: Bell, badge: user.unread_notifications },
          { to: '/company/settings', label: 'Settings', icon: Settings },
        ],
      },
    ]
  }
  if (user.role === 'mentor') {
    return [
      { section: 'Overview', items: [{ to: '/mentor', label: 'Dashboard', icon: LayoutDashboard, end: true }] },
      {
        section: 'Mentoring',
        items: [
          { to: '/mentor/interns', label: 'My interns', icon: GraduationCap },
          { to: '/mentor/planner', label: 'Task planner', icon: CalendarDays },
          { to: '/mentor/reviews', label: 'Reviews', icon: ListChecks },
          { to: '/mentor/leave', label: 'Leave requests', icon: Plane },
          { to: '/mentor/messages', label: 'Messages', icon: MessagesSquare, badge: user.unread_messages },
          { to: '/mentor/reports', label: 'Intern progress', icon: BarChart3 },
          { to: '/mentor/announcements', label: 'Announcements', icon: Radio },
        ],
      },
      {
        section: 'Account',
        items: [
          { to: '/mentor/profile', label: 'Profile & availability', icon: UserCircle },
          { to: '/mentor/cases', label: 'Disputes & reports', icon: Flag },
          { to: '/mentor/notifications', label: 'Notifications', icon: Bell, badge: user.unread_notifications },
          { to: '/mentor/settings', label: 'Settings', icon: Settings },
        ],
      },
    ]
  }
  return [
    { section: 'Overview', items: [{ to: '/admin', label: 'Dashboard', icon: LayoutDashboard, end: true }] },
    {
      section: 'Manage',
      items: [
        { to: '/admin/companies', label: 'Companies', icon: Building2 },
        { to: '/admin/users', label: 'Users', icon: Users },
        { to: '/admin/postings', label: 'Posting moderation', icon: FileCheck2 },
        { to: '/admin/internships', label: 'Internships', icon: Briefcase },
        { to: '/admin/certificates', label: 'Certificates', icon: Award },
        { to: '/admin/cases', label: 'Disputes & reports', icon: Gavel },
        { to: '/admin/reports', label: 'Reports', icon: BarChart3 },
        { to: '/admin/announcements', label: 'Announcements', icon: Radio },
      ],
    },
    {
      section: 'System',
      items: [
        { to: '/admin/audit', label: 'Audit log', icon: ScrollText },
        { to: '/admin/settings', label: 'Settings', icon: ShieldCheck },
        { to: '/admin/notifications', label: 'Notifications', icon: Bell, badge: user.unread_notifications },
        { to: '/admin/account', label: 'My account', icon: Settings },
      ],
    },
  ]
}

function Sidebar({ user, onNavigate }) {
  const nav = navFor(user)
  return (
    <div className="flex h-full flex-col">
      <Link to="/" onClick={onNavigate} className="flex h-16 shrink-0 items-center gap-2.5 px-5">
        <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-500 text-white shadow-pop">
          <GraduationCap className="h-5 w-5" />
        </div>
        <div className="leading-tight">
          <p className="text-[15px] font-bold tracking-tight text-slate-900">InternFinder</p>
          <p className="text-[11px] font-medium capitalize text-brand-600">{{ company: 'Company portal', admin: 'Administration', mentor: 'Mentor portal' }[user.role] || 'Student portal'}</p>
        </div>
      </Link>
      <nav className="flex-1 space-y-5 overflow-y-auto px-3 pb-4 pt-2" aria-label="Main">
        {nav.map((g) => (
          <div key={g.section}>
            <p className="px-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{g.section}</p>
            <ul className="space-y-0.5">
              {g.items.map((it) => (
                <li key={it.to}>
                  <NavLink
                    to={it.to}
                    end={it.end}
                    onClick={onNavigate}
                    className={({ isActive }) =>
                      cx(
                        'group relative flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                        isActive ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900',
                      )
                    }
                  >
                    {({ isActive }) => (
                      <>
                        {isActive && <span className="absolute inset-y-1.5 left-0 w-1 rounded-r-full bg-brand-500" />}
                        <it.icon className={cx('h-[18px] w-[18px] shrink-0', isActive ? 'text-brand-600' : 'text-slate-400 group-hover:text-slate-500')} />
                        <span className="flex-1 truncate">{it.label}</span>
                        {it.highlight && !isActive && <span className="h-2 w-2 rounded-full bg-emerald-500" />}
                        {it.badge > 0 && <span className="rounded-full bg-brand-500 px-1.5 py-0.5 text-[10px] font-semibold text-white">{it.badge > 99 ? '99+' : it.badge}</span>}
                      </>
                    )}
                  </NavLink>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </nav>
      <UserCard user={user} />
    </div>
  )
}

function UserCard({ user }) {
  const { logout } = useAuth()
  const navigate = useNavigate()
  const photo = user.role === 'student' ? fileUrl(user.student?.photo) : null
  return (
    <div className="border-t border-slate-100 p-3">
      <div className="flex items-center gap-3 rounded-lg p-2">
        {user.role === 'company' ? <CompanyLogo name={user.company?.name} fileId={user.company?.logo} size="sm" /> : <Avatar name={user.name} src={photo} size="sm" />}
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-medium text-slate-900">{user.role === 'company' ? user.company?.name : user.name}</p>
          <p className="truncate text-xs text-slate-500">{user.role === 'mentor' ? user.mentor?.company_name : user.email}</p>
        </div>
        <button
          type="button"
          title="Sign out"
          aria-label="Sign out"
          onClick={async () => {
            await logout()
            navigate('/login')
          }}
          className="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
        >
          <LogOut className="h-4 w-4" />
        </button>
      </div>
    </div>
  )
}

function NotificationBell({ user }) {
  const [open, setOpen] = useState(false)
  const [items, setItems] = useState(null)
  const { refresh } = useAuth()
  const navigate = useNavigate()
  const ref = useRef(null)
  const base = `/${user.role}`

  useEffect(() => {
    if (!open) return
    api.get('/notifications').then((d) => setItems(d.notifications.slice(0, 8))).catch(() => setItems([]))
    const close = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false)
    document.addEventListener('mousedown', close)
    return () => document.removeEventListener('mousedown', close)
  }, [open])

  const openItem = async (n) => {
    setOpen(false)
    if (!n.read) await api.post('/notifications/read', { id: n.id }).catch(() => {})
    refresh()
    if (n.link) navigate(n.link)
  }

  return (
    <div className="relative" ref={ref}>
      <button type="button" onClick={() => setOpen((o) => !o)} aria-label="Notifications" className="relative rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-700">
        <Bell className="h-5 w-5" />
        {user.unread_notifications > 0 && (
          <span className="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-semibold text-white">{user.unread_notifications > 9 ? '9+' : user.unread_notifications}</span>
        )}
      </button>
      {open && (
        <div className="absolute right-0 z-40 mt-2 w-80 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
          <div className="flex items-center justify-between border-b border-slate-100 px-4 py-3">
            <p className="text-sm font-semibold text-slate-900">Notifications</p>
            {user.unread_notifications > 0 && (
              <button type="button" className="text-xs font-medium text-brand-600 hover:text-brand-800" onClick={async () => {
                await api.post('/notifications/read', {})
                setItems((xs) => xs?.map((x) => ({ ...x, read: true })))
                refresh()
              }}>Mark all read</button>
            )}
          </div>
          <ul className="max-h-96 divide-y divide-slate-100 overflow-y-auto">
            {items === null && <li className="p-4 text-center text-sm text-slate-400">Loading…</li>}
            {items?.length === 0 && <li className="p-6 text-center text-sm text-slate-400">You're all caught up.</li>}
            {items?.map((n) => (
              <li key={n.id}>
                <button type="button" onClick={() => openItem(n)} className={cx('flex w-full gap-3 px-4 py-3 text-left hover:bg-slate-50', !n.read && 'bg-brand-50/40')}>
                  <span className={cx('mt-1.5 h-2 w-2 shrink-0 rounded-full', n.read ? 'bg-transparent' : 'bg-brand-500')} />
                  <span className="min-w-0">
                    <span className="block text-sm font-medium text-slate-800">{n.title}</span>
                    {n.body && <span className="line-clamp-2 block text-xs text-slate-500">{n.body}</span>}
                    <span className="mt-0.5 block text-[11px] text-slate-400">{fmtRelative(n.created_at)}</span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
          <Link to={`${base}/notifications`} onClick={() => setOpen(false)} className="block border-t border-slate-100 px-4 py-2.5 text-center text-xs font-medium text-brand-600 hover:bg-slate-50">View all</Link>
        </div>
      )}
    </div>
  )
}

export default function AppShell() {
  const { user } = useAuth()
  const [mobileOpen, setMobileOpen] = useState(false)
  const location = useLocation()
  useEffect(() => setMobileOpen(false), [location.pathname])
  const company = user.company

  return (
    <div className="min-h-screen bg-slate-50">
      {/* desktop sidebar */}
      <aside className="fixed inset-y-0 left-0 z-30 hidden w-64 border-r border-slate-200 bg-white lg:block print:!hidden">
        <Sidebar user={user} />
      </aside>

      {/* mobile drawer */}
      {mobileOpen && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <div className="absolute inset-0 bg-slate-900/40" onClick={() => setMobileOpen(false)} />
          <aside className="absolute inset-y-0 left-0 w-72 bg-white shadow-xl">
            <button type="button" aria-label="Close menu" onClick={() => setMobileOpen(false)} className="absolute right-3 top-4 rounded-lg p-1.5 text-slate-500 hover:bg-slate-100"><X className="h-5 w-5" /></button>
            <Sidebar user={user} onNavigate={() => setMobileOpen(false)} />
          </aside>
        </div>
      )}

      <div className="lg:pl-64 print:!pl-0">
        <header className="sticky top-0 z-20 flex h-16 print:hidden items-center gap-3 border-b border-slate-200 bg-white/85 px-4 backdrop-blur sm:px-6">
          <button type="button" aria-label="Open menu" onClick={() => setMobileOpen(true)} className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden"><Menu className="h-5 w-5" /></button>
          <div className="min-w-0 flex-1">
            <p className="truncate text-sm text-slate-500">
              Hello, <span className="font-medium text-slate-800">{(user.name || '').split(' ')[0] || 'there'}</span>
            </p>
          </div>
          {user.role === 'student' && <Button size="sm" variant="soft" icon={Search} to="/student/browse" className="hidden sm:inline-flex">Find internships</Button>}
          <NotificationBell user={user} />
        </header>

        <main className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
          {user.role === 'company' && company && company.status !== 'verified' && (
            <Alert
              className="mb-6"
              tone={company.status === 'pending' ? 'amber' : 'red'}
              title={{ pending: 'Your company is awaiting verification', rejected: 'Company verification was rejected', suspended: 'Your company is suspended', deactivated: 'Your company is deactivated' }[company.status]}
              action={company.status === 'rejected' ? <Button size="sm" variant="secondary" to="/company/profile">Update & resubmit</Button> : null}
            >
              {company.status === 'pending'
                ? 'You can complete your profile, add staff and prepare draft postings. Publishing and hiring unlock once an administrator verifies your company.'
                : company.status_reason || 'Contact the administrator for details.'}
            </Alert>
          )}
          <AnnouncementBanner />
          <Outlet />
        </main>
      </div>
    </div>
  )
}
