import { useState } from 'react'
import { CalendarOff, KeyRound, Pencil, Plus, Trash2, UsersRound } from 'lucide-react'
import { api, useApi } from '../../lib/api'
import { fmtDate } from '../../lib/format'
import { Alert, Badge, Button, Card, Checkbox, EmptyState, Input, Loadable, Modal, PageHeader, Select, StatusBadge, TagInput, useAction } from '../../components/ui'
import DataTable from '../../components/DataTable'

const EMPTY = { name: '', email: '', designation: '', department_id: '', skills: [], can_mentor: true, max_interns: 3, availability: 'available', unavailable_until: '', is_active: true }

function StaffModal({ staff, departments, onClose, onSaved }) {
  const [f, setF] = useState(staff ? { ...staff, department_id: staff.department_id ?? '', unavailable_until: staff.unavailable_until ?? '' } : EMPTY)
  const [busy, run] = useAction()
  const set = (k) => (e) => setF({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })
  const save = async (e) => {
    e.preventDefault()
    const r = await run(() => (staff ? api.put(`/company/staff/${staff.id}`, f) : api.post('/company/staff', f)))
    if (r) onSaved()
  }
  return (
    <Modal open onClose={onClose} size="lg" title={staff ? 'Edit staff member' : 'Add staff member'} subtitle="Staff who can mentor appear in mentor suggestions."
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="staff-form" loading={busy}>Save</Button></>}>
      <form id="staff-form" onSubmit={save} className="grid gap-4 sm:grid-cols-2">
        <Input label="Full name" required value={f.name} onChange={set('name')} />
        <Input label="Email" type="email" required value={f.email} onChange={set('email')} />
        <Input label="Designation" value={f.designation || ''} onChange={set('designation')} placeholder="e.g. Senior Engineer" />
        <Select label="Department" value={f.department_id} onChange={set('department_id')}>
          <option value="">None</option>{departments.filter((d) => d.is_active).map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
        </Select>
        <TagInput className="sm:col-span-2" label="Skills" hint="Used to match mentors with interns." value={f.skills} onChange={(skills) => setF({ ...f, skills })} />
        <Checkbox className="sm:col-span-2" label="Can mentor interns" checked={f.can_mentor} onChange={set('can_mentor')} />
        {f.can_mentor && <Input label="Max interns at a time" type="number" min="1" max="20" value={f.max_interns} onChange={set('max_interns')} />}
        <Select label="Availability" value={f.availability} onChange={set('availability')}>
          <option value="available">Available</option><option value="on_leave">On leave</option><option value="unavailable">Unavailable</option>
        </Select>
        {f.availability !== 'available' && <Input label="Unavailable until" type="date" value={f.unavailable_until} onChange={set('unavailable_until')} />}
        {staff && <Checkbox className="sm:col-span-2" label="Active" hint="Inactive staff can't be assigned as mentors." checked={f.is_active} onChange={set('is_active')} />}
      </form>
    </Modal>
  )
}

function Departments({ state }) {
  const [name, setName] = useState('')
  const [busy, run] = useAction()
  const add = async (e) => {
    e.preventDefault()
    if (await run(() => api.post('/company/departments', { name }))) { setName(''); state.reload() }
  }
  const toggle = async (d) => { if (await run(() => api.put(`/company/departments/${d.id}`, { name: d.name, is_active: !d.is_active }))) state.reload() }
  return (
    <Card title="Departments">
      <form onSubmit={add} className="flex gap-2">
        <Input className="flex-1" placeholder="New department" aria-label="New department" value={name} onChange={(e) => setName(e.target.value)} required />
        <Button type="submit" icon={Plus} loading={busy}>Add</Button>
      </form>
      <ul className="mt-4 divide-y divide-slate-100">
        {state.data?.departments.map((d) => (
          <li key={d.id} className="flex items-center justify-between py-2.5 text-sm">
            <span className={d.is_active ? 'text-slate-800' : 'text-slate-400 line-through'}>{d.name} <span className="text-xs text-slate-400">· {d.staff_count} staff</span></span>
            <button type="button" className="text-xs link" onClick={() => toggle(d)}>{d.is_active ? 'Deactivate' : 'Activate'}</button>
          </li>
        ))}
      </ul>
    </Card>
  )
}

function Holidays() {
  const state = useApi('/company/holidays')
  const [f, setF] = useState({ date: '', name: '' })
  const [busy, run] = useAction()
  const add = async (e) => {
    e.preventDefault()
    if (await run(() => api.post('/company/holidays', f))) { setF({ date: '', name: '' }); state.reload() }
  }
  return (
    <Card title="Company holidays" subtitle="No tasks, check-ins or logs are due on these days.">
      <form onSubmit={add} className="space-y-2">
        <Input type="date" aria-label="Holiday date" required value={f.date} onChange={(e) => setF({ ...f, date: e.target.value })} />
        <div className="flex gap-2">
          <Input className="flex-1" placeholder="e.g. Poya Day" aria-label="Holiday name" required value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
          <Button type="submit" icon={Plus} loading={busy}>Add</Button>
        </div>
      </form>
      <ul className="mt-4 divide-y divide-slate-100">
        {state.data?.holidays.length === 0 && <li className="py-3 text-sm text-slate-400">No holidays added.</li>}
        {state.data?.holidays.map((h) => (
          <li key={h.id} className="flex items-center gap-2 py-2.5 text-sm">
            <CalendarOff className="h-4 w-4 text-slate-400" />
            <span className="flex-1 text-slate-800">{h.name} <span className="text-xs text-slate-500">· {fmtDate(h.date)}</span></span>
            <button type="button" aria-label={`Remove ${h.name}`} className="rounded p-1 text-slate-400 hover:text-rose-600" onClick={async () => { if (await run(() => api.del(`/company/holidays/${h.id}`))) state.reload() }}><Trash2 className="h-4 w-4" /></button>
          </li>
        ))}
      </ul>
    </Card>
  )
}

export default function Staff() {
  const staff = useApi('/company/staff')
  const depts = useApi('/company/departments')
  const [editing, setEditing] = useState(null)
  const [invite, setInvite] = useState(null)
  const [busy, run] = useAction()
  const sendInvite = async (st) => {
    const r = await run(() => api.post(`/company/staff/${st.id}/invite`))
    if (r) { staff.reload(); if (r.invite_link) setInvite({ name: st.name, link: r.invite_link }) }
  }
  return (
    <>
      <PageHeader title="Staff & departments" subtitle="Your team members and who can mentor interns." actions={<Button icon={Plus} onClick={() => setEditing({})}>Add staff</Button>} />
      <div className="grid gap-6 xl:grid-cols-4">
        <div className="xl:col-span-3">
          <Loadable state={staff}>
            {(d) => (
              <DataTable filename="staff" rows={d.staff} empty={<EmptyState icon={UsersRound} title="No staff yet" text="Add the people who will mentor your interns." />}
                columns={[
                  { key: 'name', header: 'Name', render: (s) => <div><p className="font-medium text-slate-900">{s.name}</p><p className="text-xs text-slate-500">{s.email}</p></div>, csv: (s) => s.name },
                  { key: 'designation', header: 'Role', render: (s) => <div><p>{s.designation || '—'}</p><p className="text-xs text-slate-500">{s.department || 'No department'}</p></div>, csv: (s) => s.designation },
                  { key: 'department', header: 'Department', className: 'hidden', headerClassName: 'hidden' },
                  { key: 'load', header: 'Mentoring', render: (s) => s.can_mentor ? <span className={s.load >= s.max_interns ? 'font-medium text-amber-700' : ''}>{s.load} / {s.max_interns}</span> : <span className="text-slate-400">No</span>, sort: (s) => (s.can_mentor ? s.load / s.max_interns : -1), csv: (s) => (s.can_mentor ? `${s.load}/${s.max_interns}` : 'No') },
                  { key: 'availability', header: 'Availability', render: (s) => s.is_active ? <StatusBadge status={s.availability} /> : <Badge>Inactive</Badge> },
                  { key: 'skills', header: 'Skills', render: (s) => <span className="text-xs text-slate-500">{s.skills.join(', ') || '—'}</span>, csv: (s) => s.skills.join('; '), sort: false },
                  { key: 'login', header: 'Mentor login', sort: (s) => (s.has_account ? 1 : 0), csv: (s) => (s.has_account ? 'Yes' : 'No'), render: (s) => s.has_account ? <span className="flex items-center gap-2"><Badge tone="green">Has login</Badge><button type="button" className="text-xs link" onClick={() => sendInvite(s)}>Resend</button></span> : s.can_mentor && s.is_active ? <Button size="sm" variant="soft" icon={KeyRound} loading={busy} onClick={() => sendInvite(s)}>Invite</Button> : <span className="text-slate-400">—</span> },
                  { key: 'edit', header: '', sort: false, csv: false, render: (s) => <Button size="sm" variant="ghost" icon={Pencil} onClick={() => setEditing(s)}>Edit</Button> },
                ]} />
            )}
          </Loadable>
        </div>
        <div className="space-y-6">
          <Departments state={depts} />
          <Holidays />
        </div>
      </div>
      <Modal open={!!invite} onClose={() => setInvite(null)} title="Share the invitation link" size="sm" footer={<Button onClick={() => setInvite(null)}>Done</Button>}>
        <Alert tone="amber" title="Email is not configured">Send this link to {invite?.name} yourself. It lets them set a password and is valid for 7 days.</Alert>
        <Input className="mt-4" readOnly value={invite?.link || ''} onFocus={(e) => e.target.select()} aria-label="Invitation link" />
      </Modal>
      {editing && <StaffModal staff={editing.id ? editing : null} departments={depts.data?.departments || []} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); staff.reload(); depts.reload() }} />}
    </>
  )
}
