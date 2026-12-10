import { useEffect, useMemo, useState } from 'react'
import { ArrowDown, ArrowUp, ChevronLeft, ChevronRight, ChevronsUpDown, Download, Search } from 'lucide-react'
import { Button, EmptyState, Spinner, cx } from './ui'
import { downloadCsv } from '../lib/format'

/**
 * Table with search, sort, pagination and CSV export.
 *
 * Client mode (default): pass all `rows`; everything happens in the browser.
 * Server mode: pass `server = { total, query, setQuery, exportAll }` where query = { q, sort, dir, page, per_page }
 * and `rows` is the current page.
 *
 * columns: [{ key, header, render?(row), sort?: (row)=>value | false, csv?(row), className, headerClassName }]
 */
export default function DataTable({ columns, rows = [], server, filename = 'export', pageSize = 10, toolbar, empty, onRowClick, loading, searchPlaceholder = 'Search…', rowKey = 'id', selectable, selected, onSelect }) {
  const [q, setQ] = useState('')
  const [sort, setSort] = useState({ key: null, dir: 'asc' })
  const [page, setPage] = useState(1)

  const sq = server?.query
  const query = server ? sq.q ?? '' : q
  const [draft, setDraft] = useState(query)
  useEffect(() => setDraft(query), [query])

  // server search is debounced
  useEffect(() => {
    if (!server || draft === (sq.q ?? '')) return
    const t = setTimeout(() => server.setQuery({ ...sq, q: draft, page: 1 }), 350)
    return () => clearTimeout(t)
  }, [draft, server, sq])

  const filtered = useMemo(() => {
    if (server) return rows
    let out = rows
    const needle = q.trim().toLowerCase()
    if (needle) {
      out = out.filter((r) =>
        columns.some((c) => {
          const v = c.csv ? c.csv(r) : c.sort ? c.sort(r) : r[c.key]
          return v !== null && v !== undefined && String(v).toLowerCase().includes(needle)
        }),
      )
    }
    if (sort.key) {
      const col = columns.find((c) => c.key === sort.key)
      const get = col?.sort || ((r) => r[sort.key])
      out = [...out].sort((a, b) => {
        const x = get(a)
        const y = get(b)
        if (x === y) return 0
        if (x === null || x === undefined || x === '') return 1
        if (y === null || y === undefined || y === '') return -1
        const r = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), undefined, { numeric: true })
        return sort.dir === 'asc' ? r : -r
      })
    }
    return out
  }, [rows, q, sort, columns, server])

  const total = server ? server.total : filtered.length
  const per = server ? sq.per_page || 20 : pageSize
  const cur = server ? sq.page || 1 : page
  const pages = Math.max(1, Math.ceil(total / per))
  useEffect(() => {
    if (!server && page > pages) setPage(1)
  }, [pages, page, server])
  const visible = server ? rows : filtered.slice((cur - 1) * per, cur * per)

  const setCur = (p) => (server ? server.setQuery({ ...sq, page: p }) : setPage(p))
  const sortKey = server ? sq.sort : sort.key
  const sortDir = server ? sq.dir : sort.dir
  const toggleSort = (key) => {
    const dir = sortKey === key && sortDir === 'asc' ? 'desc' : 'asc'
    if (server) server.setQuery({ ...sq, sort: key, dir, page: 1 })
    else setSort({ key, dir })
  }

  const exportCsv = async () => {
    const data = server ? await server.exportAll() : filtered
    downloadCsv(filename, columns.filter((c) => c.csv !== false && c.header), data)
  }

  const allSelected = selectable && visible.length > 0 && visible.every((r) => selected?.includes(r[rowKey]))

  return (
    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
      <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3">
        <div className="relative min-w-[12rem] flex-1 sm:max-w-xs">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            value={server ? draft : q}
            onChange={(e) => (server ? setDraft(e.target.value) : (setQ(e.target.value), setPage(1)))}
            placeholder={searchPlaceholder}
            aria-label="Search table"
            className="h-9 w-full rounded-lg border-0 bg-slate-50 pl-9 pr-3 text-sm ring-1 ring-inset ring-slate-200 placeholder:text-slate-400 focus:bg-white focus:ring-2 focus:ring-brand-500"
          />
        </div>
        <div className="flex flex-1 flex-wrap items-center justify-end gap-2">
          {toolbar}
          <Button variant="secondary" size="sm" icon={Download} onClick={exportCsv} disabled={!total}>CSV</Button>
        </div>
      </div>

      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50/80">
            <tr>
              {selectable && (
                <th className="w-10 px-4 py-2.5">
                  <input type="checkbox" aria-label="Select all" className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" checked={allSelected}
                    onChange={(e) => onSelect(e.target.checked ? [...new Set([...(selected || []), ...visible.map((r) => r[rowKey])])] : (selected || []).filter((id) => !visible.some((r) => r[rowKey] === id)))} />
                </th>
              )}
              {columns.map((c) => {
                const sortable = c.sort !== false && c.header
                const active = sortKey === c.key
                return (
                  <th key={c.key} scope="col" className={cx('whitespace-nowrap px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-slate-500', c.headerClassName)}>
                    {sortable ? (
                      <button type="button" onClick={() => toggleSort(c.key)} className="inline-flex items-center gap-1 hover:text-slate-800">
                        {c.header}
                        {active ? sortDir === 'asc' ? <ArrowUp className="h-3.5 w-3.5" /> : <ArrowDown className="h-3.5 w-3.5" /> : <ChevronsUpDown className="h-3.5 w-3.5 opacity-40" />}
                      </button>
                    ) : c.header}
                  </th>
                )
              })}
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {visible.map((r) => (
              <tr key={r[rowKey]} onClick={onRowClick ? () => onRowClick(r) : undefined} className={cx('transition-colors', onRowClick && 'cursor-pointer hover:bg-brand-50/40', selected?.includes(r[rowKey]) && 'bg-brand-50/50')}>
                {selectable && (
                  <td className="px-4 py-3" onClick={(e) => e.stopPropagation()}>
                    <input type="checkbox" aria-label="Select row" className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" checked={selected?.includes(r[rowKey]) || false}
                      onChange={(e) => onSelect(e.target.checked ? [...(selected || []), r[rowKey]] : (selected || []).filter((id) => id !== r[rowKey]))} />
                  </td>
                )}
                {columns.map((c) => (
                  <td key={c.key} className={cx('px-4 py-3 align-middle text-slate-700', c.className)}>
                    {c.render ? c.render(r) : r[c.key] ?? '—'}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
        {loading && !visible.length && <div className="flex justify-center py-10"><Spinner /></div>}
        {!loading && !visible.length && (empty || <EmptyState title={query ? 'No matches' : 'Nothing here yet'} text={query ? 'Try a different search.' : undefined} />)}
      </div>

      {total > 0 && (
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-2.5 text-xs text-slate-500">
          <span>
            Showing {(cur - 1) * per + 1}–{Math.min(cur * per, total)} of {total}
          </span>
          <div className="flex items-center gap-1">
            <button type="button" className="rounded-md p-1.5 hover:bg-slate-100 disabled:opacity-40" disabled={cur <= 1} onClick={() => setCur(cur - 1)} aria-label="Previous page"><ChevronLeft className="h-4 w-4" /></button>
            <span className="px-2">Page {cur} of {pages}</span>
            <button type="button" className="rounded-md p-1.5 hover:bg-slate-100 disabled:opacity-40" disabled={cur >= pages} onClick={() => setCur(cur + 1)} aria-label="Next page"><ChevronRight className="h-4 w-4" /></button>
          </div>
        </div>
      )}
    </div>
  )
}
