import { DataList, Field, type PageMeta, PageTitle, Pager } from '@iyanext/ui'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { Loaded, Nothing, When } from './parts'

interface Entry { id: number; actor_name?: string | null; actor_type?: string; action: string; before?: object | null; after?: object | null; business: string | null; created_at: string }

/** "business.trial_extended" reads as "Business trial extended". */
export const readable = (action: string) => { const words = action.replace(/[._]/g, ' '); return words[0]!.toUpperCase() + words.slice(1) }
const isPlain = (v: unknown) => v !== null && v !== '' && typeof v !== 'object'
const summary = (values?: object | null) => Object.entries(values ?? {}).filter(([, v]) => isPlain(v)).map(([k, v]) => `${k.replace(/_/g, ' ')}: ${v}`).join(', ')

export const AuditLog = () => <><PageTitle about="For what a business does itself, only the kind of action and the time are shown.">Audit log</PageTitle><Log /></>

/** The whole log, or what concerns one business. */
export function Log({ businessId }: { businessId?: number }) {
  const [f, setF] = useState({ source: 'platform', from: '', to: '', page: 1 })
  const params = Object.fromEntries(Object.entries({ ...f, business_id: businessId ?? '' }).filter(([, v]) => v !== ''))
  const log = useQuery({ queryKey: ['audit', params], placeholderData: keepPreviousData, queryFn: () => api.get<{ data: Entry[]; meta: PageMeta }>('/audit', { params }).then((r) => r.data) })
  return (
    <>
      <div className="card mb-5 grid grid-cols-2 gap-4 p-4 sm:grid-cols-3">
        <Field label="Done by" className="max-sm:col-span-2">{(p) => <select {...p} className="control" value={f.source} onChange={(e) => setF({ ...f, source: e.target.value, page: 1 })}><option value="platform">Platform administrators</option><option value="business">{businessId ? 'The business' : 'Businesses'}</option></select>}</Field>
        <Field label="From">{(p) => <input {...p} type="date" className="control" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value, page: 1 })} />}</Field>
        <Field label="To">{(p) => <input {...p} type="date" className="control" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value, page: 1 })} />}</Field>
      </div>
      <Loaded query={log}>{({ data, meta }) => data.length === 0 ? <Nothing>Nothing in this period.</Nothing> : (
        <><DataList label="Audit log" rows={data} extra={[
          { key: 'what', label: 'Action', render: (e) => <>{readable(e.action)}{summary(e.after) && <span className="block max-w-xl break-words font-normal text-soft">{summary(e.after).slice(0, 200)}</span>}</> },
          { key: 'who', label: 'Who', render: (e) => <span className="whitespace-nowrap">{e.actor_name ?? readable(e.actor_type ?? 'system')}</span> },
          ...(businessId ? [] : [{ key: 'business', label: 'Business', render: (e: Entry) => e.business }]),
          { key: 'when', label: 'When', render: (e) => <When at={e.created_at} time /> },
        ]} /><Pager meta={meta} onPage={(page) => setF({ ...f, page })} /></>
      )}</Loaded>
    </>
  )
}
