import { LoadError, Loading, Tag, useLanguage } from '@iyanext/ui'
import type { UseQueryResult } from '@tanstack/react-query'
import type { ReactNode } from 'react'

export type Status = 'trial' | 'active' | 'suspended' | 'cancelled'
export const STATUS: Record<Status, string> = { trial: 'On trial', active: 'Active', suspended: 'Suspended', cancelled: 'Closed' }

export function StatusTag({ status }: { status: Status }) {
  return <Tag tone={status === 'active' ? 'good' : status === 'trial' ? 'info' : 'bad'}>{STATUS[status]}</Tag>
}

/** Draws a screen once its data is here. */
export function Loaded<T>({ query, children }: { query: UseQueryResult<T>; children: (data: T) => ReactNode }) {
  if (query.data !== undefined) return <>{children(query.data)}</>
  return query.isPending ? <Loading /> : <LoadError error={query.error} onRetry={() => void query.refetch()} />
}

export function Table({ head, children, label }: { head: string[]; children: ReactNode; label: string }) {
  return (
    <div className="overflow-x-auto rounded-control bg-white" role="region" aria-label={label} tabIndex={0}>
      <table className="w-full [&_td]:px-4 [&_td]:py-3 [&_td]:align-top [&_th]:px-4 [&_th]:py-3 [&_tr]:border-b [&_tr]:border-rule [&_tbody_tr:last-child]:border-0">
        <thead><tr className="text-left">{head.map((h) => <th key={h} className="whitespace-nowrap font-semibold">{h}</th>)}</tr></thead>
        <tbody>{children}</tbody>
      </table>
    </div>
  )
}

export function When({ at, time }: { at: string; time?: boolean }) {
  const { date } = useLanguage()
  return <time dateTime={at} className="figures whitespace-nowrap">{date(at, time)}</time>
}

export const Check = ({ label, checked, onChange, disabled }: { label: ReactNode; checked: boolean; onChange: (on: boolean) => void; disabled?: boolean }) => (
  <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-5 shrink-0 accent-carbon" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} /><span>{label}</span></label>
)
