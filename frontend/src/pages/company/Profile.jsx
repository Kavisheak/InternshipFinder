import { useEffect, useState } from 'react'
import { FileText, Upload } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, fileUrl, useApi } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { Alert, Button, Card, CompanyLogo, Input, Loadable, PageHeader, Select, StatusBadge, Textarea } from '../../components/ui'

export default function CompanyProfile() {
  const state = useApi('/company/profile')
  const { refresh } = useAuth()
  const [form, setForm] = useState(null)
  const [busy, setBusy] = useState('')
  useEffect(() => { if (state.data && !form) setForm(state.data.company) }, [state.data, form])
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const act = async (key, fn) => {
    setBusy(key)
    try {
      const r = await fn()
      state.setData({ company: r.company })
      setForm(r.company)
      toast.success(r.message)
      refresh()
    } catch (e) {
      toast.error(e.message)
    } finally {
      setBusy('')
    }
  }
  const upload = (kind, accept, maxMb) => {
    const inp = document.createElement('input')
    inp.type = 'file'
    inp.accept = accept
    inp.onchange = () => {
      const f = inp.files?.[0]
      if (!f) return
      if (f.size > maxMb * 1048576) return toast.error(`File is too large. The limit is ${maxMb} MB.`)
      const fd = new FormData()
      fd.append('file', f)
      act(kind, () => api.post(`/company/profile/${kind}`, fd))
    }
    inp.click()
  }

  return (
    <>
      <PageHeader title="Company profile" subtitle="Students see this on every posting." />
      <Loadable state={state}>
        {() => form && (
          <div className="grid gap-6 lg:grid-cols-3">
            <form className="space-y-6 lg:col-span-2" onSubmit={(e) => { e.preventDefault(); act('save', () => api.put('/company/profile', { ...form, _version: form.version })) }}>
              <Card title="Company details">
                <div className="grid gap-4 sm:grid-cols-2">
                  <Input label="Company name" required value={form.name || ''} onChange={set('name')} disabled={form.status === 'verified'} hint={form.status === 'verified' ? 'Verified name. Contact the administrator to change it.' : undefined} className="sm:col-span-2" />
                  <Input label="Business registration no." required value={form.registration_no || ''} onChange={set('registration_no')} disabled={form.status === 'verified'} />
                  <Input label="Industry" value={form.industry || ''} onChange={set('industry')} />
                  <Select label="Company size" value={form.company_size || ''} onChange={set('company_size')}>
                    <option value="">Select</option>{['1-10', '11-50', '51-200', '201-500', '500+'].map((s) => <option key={s}>{s}</option>)}
                  </Select>
                  <Input label="Phone" value={form.phone || ''} onChange={set('phone')} />
                  <Input label="Address" value={form.address || ''} onChange={set('address')} className="sm:col-span-2" />
                  <Input label="City" value={form.city || ''} onChange={set('city')} />
                  <Input label="Website" type="url" value={form.website || ''} onChange={set('website')} placeholder="https://" />
                  <Textarea label="About the company" rows={5} value={form.about || ''} onChange={set('about')} className="sm:col-span-2" />
                </div>
              </Card>
              <div className="flex justify-end"><Button type="submit" loading={busy === 'save'}>Save changes</Button></div>
            </form>
            <div className="space-y-6">
              <Card title="Verification">
                <StatusBadge status={form.status} />
                {form.status_reason && form.status !== 'verified' && <Alert className="mt-3" tone="red">{form.status_reason}</Alert>}
                {form.status === 'rejected' && <Button className="mt-4 w-full" loading={busy === 'resubmit'} onClick={() => act('resubmit', () => api.post('/company/profile/resubmit'))}>Resubmit for verification</Button>}
                <div className="mt-4 border-t border-slate-100 pt-4">
                  <p className="text-sm font-medium text-slate-700">Registration document</p>
                  {form.registration_doc_file_id ? <a href={fileUrl(form.registration_doc_file_id)} target="_blank" rel="noreferrer" className="mt-2 flex items-center gap-2 text-sm link"><FileText className="h-4 w-4" />{form.doc_name}</a> : <p className="mt-1 text-sm text-slate-500">Upload your business registration certificate to speed up verification.</p>}
                  <Button className="mt-3" size="sm" variant="secondary" icon={Upload} loading={busy === 'document'} onClick={() => upload('document', '.pdf,.docx', 5)}>Upload document</Button>
                </div>
              </Card>
              <Card title="Logo">
                <div className="flex items-center gap-4">
                  <CompanyLogo name={form.name} fileId={form.logo_file_id} size="lg" />
                  <Button size="sm" variant="secondary" icon={Upload} loading={busy === 'logo'} onClick={() => upload('logo', '.png,.jpg,.jpeg,.webp', 2)}>Upload logo</Button>
                </div>
                <p className="mt-2 text-xs text-slate-500">Square PNG or JPG, up to 2 MB.</p>
              </Card>
            </div>
          </div>
        )}
      </Loadable>
    </>
  )
}
