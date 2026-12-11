/* eslint-disable react-refresh/only-export-components */
import { useCallback, useEffect, useId, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link } from 'react-router-dom'
import toast from 'react-hot-toast'
import { AlertTriangle, Inbox, Loader2, RefreshCw, X } from 'lucide-react'
import { initials, statusLabel, statusTone, toneClass } from '../lib/format'

export const cx = (...c) => c.filter(Boolean).join(' ')

// ---------------------------------------------------------------- buttons

const VARIANTS = {
  primary: 'bg-brand-600 text-white hover:bg-brand-700 shadow-sm focus-visible:ring-brand-500',
  secondary: 'bg-white text-slate-700 ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus-visible:ring-brand-500',
  soft: 'bg-brand-50 text-brand-700 hover:bg-brand-100 focus-visible:ring-brand-500',
  ghost: 'text-slate-600 hover:bg-slate-100 focus-visible:ring-brand-500',
  danger: 'bg-rose-600 text-white hover:bg-rose-700 shadow-sm focus-visible:ring-rose-500',
  'danger-soft': 'bg-rose-50 text-rose-700 hover:bg-rose-100 focus-visible:ring-rose-500',
  success: 'bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm focus-visible:ring-emerald-500',
}
const SIZES = { sm: 'h-8 px-3 text-xs gap-1.5', md: 'h-10 px-4 text-sm gap-2', lg: 'h-11 px-5 text-sm gap-2' }

export function Button({ variant = 'primary', size = 'md', loading, icon: Icon, to, className, children, disabled, type = 'button', ...rest }) {
  const cls = cx(
    'inline-flex items-center justify-center rounded-lg font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-50 disabled:pointer-events-none whitespace-nowrap',
    VARIANTS[variant],
    SIZES[size],
    className,
  )
  const content = (
    <>
      {loading ? <Loader2 className="h-4 w-4 animate-spin" /> : Icon ? <Icon className={size === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4'} /> : null}
      {children}
    </>
  )
  if (to) return <Link to={to} className={cls} {...rest}>{content}</Link>
  return (
    <button type={type} className={cls} disabled={disabled || loading} {...rest}>
      {content}
    </button>
  )
}

export function IconButton({ icon: Icon, label, className, ...rest }) {
  return (
    <button type="button" aria-label={label} title={label} className={cx('inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500', className)} {...rest}>
      <Icon className="h-5 w-5" />
    </button>
  )
}

// ---------------------------------------------------------------- form controls

const control = 'block w-full rounded-lg border-0 bg-white text-sm text-slate-900 ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:ring-2 focus:ring-inset focus:ring-brand-500 disabled:bg-slate-50 disabled:text-slate-500'

export function Field({ label, hint, error, required, children, className, htmlFor }) {
  return (
    <div className={className}>
      {label && (
        <label htmlFor={htmlFor} className="mb-1.5 block text-sm font-medium text-slate-700">
          {label} {required && <span className="text-rose-500">*</span>}
        </label>
      )}
      {children}
      {error ? <p className="mt-1 text-xs text-rose-600">{error}</p> : hint ? <p className="mt-1 text-xs text-slate-500">{hint}</p> : null}
    </div>
  )
}

export function Input({ label, hint, error, required, className, inputClassName, icon: Icon, ...rest }) {
  const id = useId()
  return (
    <Field label={label} hint={hint} error={error} required={required} className={className} htmlFor={id}>
      <div className="relative">
        {Icon && <Icon className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />}
        <input id={id} required={required} className={cx(control, 'h-10 px-3', Icon && 'pl-9', inputClassName)} {...rest} />
      </div>
    </Field>
  )
}

export function Textarea({ label, hint, error, required, className, rows = 4, ...rest }) {
  const id = useId()
  return (
    <Field label={label} hint={hint} error={error} required={required} className={className} htmlFor={id}>
      <textarea id={id} rows={rows} required={required} className={cx(control, 'px-3 py-2')} {...rest} />
    </Field>
  )
}

export function Select({ label, hint, error, required, className, children, ...rest }) {
  const id = useId()
  return (
    <Field label={label} hint={hint} error={error} required={required} className={className} htmlFor={id}>
      <select id={id} required={required} className={cx(control, 'h-10 pl-3 pr-8')} {...rest}>
        {children}
      </select>
    </Field>
  )
}

export function Checkbox({ label, hint, className, ...rest }) {
  return (
    <label className={cx('flex items-start gap-2.5 text-sm text-slate-700', className)}>
      <input type="checkbox" className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" {...rest} />
      <span>
        {label}
        {hint && <span className="block text-xs text-slate-500">{hint}</span>}
      </span>
    </label>
  )
}

export function TagInput({ label, hint, value = [], onChange, placeholder = 'Type and press Enter', className, suggestions = [] }) {
  const [text, setText] = useState('')
  const id = useId()
  const add = (raw) => {
    const parts = raw.split(',').map((s) => s.trim()).filter(Boolean)
    const next = [...value]
    for (const p of parts) if (!next.some((v) => v.toLowerCase() === p.toLowerCase())) next.push(p)
    onChange(next)
    setText('')
  }
  return (
    <Field label={label} hint={hint} className={className} htmlFor={id}>
      <div className={cx(control, 'flex min-h-10 flex-wrap items-center gap-1.5 px-2 py-1.5')}>
        {value.map((t) => (
          <span key={t} className="inline-flex items-center gap-1 rounded-md bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">
            {t}
            <button type="button" aria-label={`Remove ${t}`} onClick={() => onChange(value.filter((v) => v !== t))} className="text-brand-500 hover:text-brand-800">
              <X className="h-3 w-3" />
            </button>
          </span>
        ))}
        <input
          id={id}
          value={text}
          list={suggestions.length ? `${id}-list` : undefined}
          onChange={(e) => setText(e.target.value)}
          onKeyDown={(e) => {
            if ((e.key === 'Enter' || e.key === ',') && text.trim()) {
              e.preventDefault()
              add(text)
            } else if (e.key === 'Backspace' && !text && value.length) onChange(value.slice(0, -1))
          }}
          onBlur={() => text.trim() && add(text)}
          placeholder={value.length ? '' : placeholder}
          className="min-w-[8rem] flex-1 border-0 bg-transparent p-1 text-sm focus:ring-0"
        />
        {suggestions.length > 0 && (
          <datalist id={`${id}-list`}>
            {suggestions.map((s) => <option key={s} value={s} />)}
          </datalist>
        )}
      </div>
    </Field>
  )
}

// ---------------------------------------------------------------- layout pieces

export function Card({ title, subtitle, actions, children, className, bodyClassName, padded = true }) {
  return (
    <section className={cx('rounded-xl border border-slate-200 bg-white shadow-card', className)}>
      {(title || actions) && (
        <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
          <div>
            {title && <h2 className="text-base font-semibold text-slate-900">{title}</h2>}
            {subtitle && <p className="mt-0.5 text-sm text-slate-500">{subtitle}</p>}
          </div>
          {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </header>
      )}
      <div className={cx(padded && 'p-5', bodyClassName)}>{children}</div>
    </section>
  )
}

export function PageHeader({ title, subtitle, actions, back }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div>
        {back}
        <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{title}</h1>
        {subtitle && <p className="mt-1 text-sm text-slate-500">{subtitle}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  )
}

export function StatCard({ label, value, icon: Icon, tone = 'blue', hint, to }) {
  const tones = { blue: 'bg-brand-50 text-brand-600', green: 'bg-emerald-50 text-emerald-600', amber: 'bg-amber-50 text-amber-600', violet: 'bg-violet-50 text-violet-600', rose: 'bg-rose-50 text-rose-600', slate: 'bg-slate-100 text-slate-600' }
  const body = (
    <div className="flex items-center gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-card transition hover:border-brand-200">
      {Icon && (
        <div className={cx('flex h-11 w-11 shrink-0 items-center justify-center rounded-xl', tones[tone])}>
          <Icon className="h-5 w-5" />
        </div>
      )}
      <div className="min-w-0">
        <p className="truncate text-sm text-slate-500">{label}</p>
        <p className="text-2xl font-semibold text-slate-900">{value}</p>
        {hint && <p className="truncate text-xs text-slate-400">{hint}</p>}
      </div>
    </div>
  )
  return to ? <Link to={to} className="block focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 rounded-xl">{body}</Link> : body
}

export function StatusBadge({ status, className }) {
  if (!status) return null
  return <span className={cx('inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset', statusTone(status), className)}>{statusLabel(status)}</span>
}

export function Badge({ tone = 'gray', children, className }) {
  return <span className={cx('inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset', toneClass(tone), className)}>{children}</span>
}

export function Avatar({ name, src, size = 'md' }) {
  const s = { sm: 'h-8 w-8 text-xs', md: 'h-10 w-10 text-sm', lg: 'h-16 w-16 text-lg' }[size]
  if (src) return <img src={src} alt="" className={cx(s, 'shrink-0 rounded-full object-cover ring-2 ring-white')} />
  return <div className={cx(s, 'flex shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700')}>{initials(name)}</div>
}

export function CompanyLogo({ name, fileId, size = 'md' }) {
  const s = { sm: 'h-9 w-9 text-xs', md: 'h-11 w-11 text-sm', lg: 'h-14 w-14 text-base' }[size]
  if (fileId) return <img src={`/api/files/${fileId}`} alt="" className={cx(s, 'shrink-0 rounded-lg border border-slate-200 bg-white object-contain p-1')} />
  return <div className={cx(s, 'flex shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-100 to-brand-200 font-semibold text-brand-700')}>{initials(name)}</div>
}

export function ProgressBar({ value, className, tone = 'brand' }) {
  const v = Math.max(0, Math.min(100, Number(value) || 0))
  const color = tone === 'brand' ? (v >= 80 ? 'bg-emerald-500' : 'bg-brand-500') : tone
  return (
    <div className={cx('h-2 w-full overflow-hidden rounded-full bg-slate-100', className)} role="progressbar" aria-valuenow={v} aria-valuemin={0} aria-valuemax={100}>
      <div className={cx('h-full rounded-full transition-all', color)} style={{ width: `${v}%` }} />
    </div>
  )
}

export function Tabs({ tabs, value, onChange, className }) {
  return (
    <div className={cx('flex gap-1 overflow-x-auto overflow-y-hidden border-b border-slate-200 [scrollbar-width:thin]', className)} role="tablist">
      {tabs.map((t) => (
        <button
          key={t.key}
          role="tab"
          aria-selected={value === t.key}
          onClick={() => onChange(t.key)}
          className={cx('-mb-px flex items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium transition-colors', value === t.key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-700')}
        >
          {t.label}
          {t.count !== undefined && <span className={cx('rounded-full px-2 py-0.5 text-xs', value === t.key ? 'bg-brand-100 text-brand-700' : 'bg-slate-100 text-slate-600')}>{t.count}</span>}
        </button>
      ))}
    </div>
  )
}

export function Timeline({ items }) {
  return (
    <ol className="relative space-y-4 border-l border-slate-200 pl-5">
      {items.map((it, i) => (
        <li key={i} className="relative">
          <span className={cx('absolute -left-[27px] top-1 h-3 w-3 rounded-full ring-4 ring-white', i === items.length - 1 ? 'bg-brand-500' : 'bg-slate-300')} />
          <div className="flex flex-wrap items-center gap-2 text-sm font-medium text-slate-800">{it.title}</div>
          {it.text && <p className="mt-0.5 text-sm text-slate-600">{it.text}</p>}
          {it.at && <p className="mt-0.5 text-xs text-slate-400">{it.at}</p>}
        </li>
      ))}
    </ol>
  )
}

export function DefinitionList({ items, cols = 2 }) {
  return (
    <dl className={cx('grid gap-x-6 gap-y-4', cols === 3 ? 'sm:grid-cols-3' : cols === 1 ? '' : 'sm:grid-cols-2')}>
      {items.filter(Boolean).map(([k, v]) => (
        <div key={k}>
          <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{k}</dt>
          <dd className="mt-1 text-sm text-slate-900">{v ?? '—'}</dd>
        </div>
      ))}
    </dl>
  )
}

export function Alert({ tone = 'blue', title, children, icon: Icon = AlertTriangle, action, className }) {
  const tones = { blue: 'bg-brand-50 border-brand-200 text-brand-900', amber: 'bg-amber-50 border-amber-200 text-amber-900', red: 'bg-rose-50 border-rose-200 text-rose-900', green: 'bg-emerald-50 border-emerald-200 text-emerald-900' }
  return (
    <div className={cx('flex items-start gap-3 rounded-xl border p-4', tones[tone], className)}>
      <Icon className="mt-0.5 h-5 w-5 shrink-0 opacity-80" />
      <div className="min-w-0 flex-1 text-sm">
        {title && <p className="font-semibold">{title}</p>}
        {children && <div className={title ? 'mt-0.5 opacity-90' : ''}>{children}</div>}
      </div>
      {action}
    </div>
  )
}

// ---------------------------------------------------------------- states

export function Spinner({ className }) {
  return <Loader2 className={cx('h-5 w-5 animate-spin text-brand-500', className)} />
}

export function PageLoader() {
  return (
    <div className="flex min-h-[40vh] items-center justify-center">
      <Spinner className="h-7 w-7" />
    </div>
  )
}

export function EmptyState({ icon: Icon = Inbox, title, text, action, className }) {
  return (
    <div className={cx('flex flex-col items-center justify-center px-6 py-12 text-center', className)}>
      <div className="flex h-12 w-12 items-center justify-center rounded-full bg-brand-50 text-brand-500">
        <Icon className="h-6 w-6" />
      </div>
      <p className="mt-3 font-medium text-slate-900">{title}</p>
      {text && <p className="mt-1 max-w-sm text-sm text-slate-500">{text}</p>}
      {action && <div className="mt-4">{action}</div>}
    </div>
  )
}

export function ErrorState({ error, onRetry }) {
  return (
    <EmptyState
      icon={AlertTriangle}
      title={error?.status === 403 ? 'Access denied' : error?.status === 404 ? 'Not found' : 'Something went wrong'}
      text={error?.message}
      action={onRetry && <Button variant="secondary" icon={RefreshCw} onClick={onRetry}>Try again</Button>}
    />
  )
}

/** Renders loader / error / children for a useApi() result. */
export function Loadable({ state, children }) {
  if (state.loading && !state.data) return <PageLoader />
  if (state.error && !state.data) return <ErrorState error={state.error} onRetry={state.reload} />
  return children(state.data)
}

// ---------------------------------------------------------------- overlays

export function Modal({ open, onClose, title, subtitle, children, footer, size = 'md' }) {
  useEffect(() => {
    if (!open) return
    const onKey = (e) => e.key === 'Escape' && onClose?.()
    document.addEventListener('keydown', onKey)
    const prev = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      document.removeEventListener('keydown', onKey)
      document.body.style.overflow = prev
    }
  }, [open, onClose])
  if (!open) return null
  const w = { sm: 'max-w-md', md: 'max-w-lg', lg: 'max-w-2xl', xl: 'max-w-4xl' }[size]
  return createPortal(
    <div className="fixed inset-0 z-50 flex items-end justify-center p-0 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label={typeof title === 'string' ? title : undefined}>
      <div className="absolute inset-0 bg-slate-900/40 backdrop-blur-[2px]" onClick={onClose} />
      <div className={cx('relative flex max-h-[92vh] w-full flex-col rounded-t-2xl bg-white shadow-xl sm:rounded-2xl', w)}>
        <div className="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
          <div>
            <h3 className="text-lg font-semibold text-slate-900">{title}</h3>
            {subtitle && <p className="mt-0.5 text-sm text-slate-500">{subtitle}</p>}
          </div>
          <IconButton icon={X} label="Close" onClick={onClose} className="-mr-2" />
        </div>
        <div className="overflow-y-auto px-6 py-5">{children}</div>
        {footer && <div className="flex flex-wrap justify-end gap-2 border-t border-slate-100 bg-slate-50/60 px-6 py-4 rounded-b-2xl">{footer}</div>}
      </div>
    </div>,
    document.body,
  )
}

/**
 * Confirmation dialog. With requireReason the user must type a reason (negative actions).
 * onConfirm(reason) may return a promise; the dialog closes when it resolves.
 */
export function ConfirmDialog({ open, onClose, title, message, confirmLabel = 'Confirm', tone = 'primary', reason: askReason, requireReason, reasonLabel = 'Reason', onConfirm, children }) {
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  useEffect(() => {
    if (open) setReason('')
  }, [open])
  const go = async () => {
    if (requireReason && !reason.trim()) return toast.error('Please give a reason.')
    setBusy(true)
    try {
      const r = await onConfirm(reason.trim())
      if (r?.message) toast.success(r.message)
      onClose()
    } catch (e) {
      toast.error(e.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal
      open={open}
      onClose={busy ? () => {} : onClose}
      title={title}
      size="sm"
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={busy}>Cancel</Button>
          <Button variant={tone} onClick={go} loading={busy}>{confirmLabel}</Button>
        </>
      }
    >
      {message && <div className="text-sm text-slate-600">{message}</div>}
      {children}
      {(askReason || requireReason) && (
        <Textarea className="mt-4" label={reasonLabel} required={requireReason} rows={3} value={reason} onChange={(e) => setReason(e.target.value)} autoFocus />
      )}
    </Modal>
  )
}

/** Wraps an async action with busy state and toasts. */
export function useAction() {
  const [busy, setBusy] = useState(false)
  const run = useCallback(async (fn, success) => {
    setBusy(true)
    try {
      const r = await fn()
      const msg = typeof success === 'function' ? success(r) : success ?? r?.message
      if (msg) toast.success(msg)
      return r
    } catch (e) {
      toast.error(e.message)
      return undefined
    } finally {
      setBusy(false)
    }
  }, [])
  return [busy, run]
}
