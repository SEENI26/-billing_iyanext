import { LoadError, Loading, Tag, useLanguage } from '@iyanext/ui'
import type { UseQueryResult } from '@tanstack/react-query'
import type { ReactNode } from 'react'

export type State = 'draft' | 'pending' | 'trial' | 'active' | 'not_started' | 'trial_ended' | 'expired' | 'suspended' | 'archived'
export const STATE: Record<State, string> = {
  draft: 'Draft', pending: 'Waiting for activation', trial: 'On trial', active: 'Active', not_started: 'Not started yet',
  trial_ended: 'Trial ended', expired: 'Expired', suspended: 'Suspended', archived: 'Archived',
}
const TONE: Partial<Record<State, 'good' | 'info' | 'warn'>> = { active: 'good', trial: 'info', draft: 'info', pending: 'warn', not_started: 'warn' }
/** The colour each state takes in a chart: the healthy ones in carbon, the waiting ones in yellow, the stopped ones in pink. */
export const STATE_INK: Record<State, string> = {
  active: '#26399a', trial: '#6d7fd0', draft: '#b7c0ea', pending: '#e3c84a', not_started: '#f7e38b',
  trial_ended: '#e79fb6', expired: '#d4728f', suspended: '#b02323', archived: '#8a92ad',
}

export const StateTag = ({ state }: { state: State }) => <Tag tone={TONE[state] ?? 'bad'}>{STATE[state]}</Tag>

/** Draws a screen once its data is here. */
export function Loaded<T>({ query, children }: { query: UseQueryResult<T>; children: (data: T) => ReactNode }) {
  if (query.data !== undefined) return <>{children(query.data)}</>
  return query.isPending ? <Loading /> : <LoadError error={query.error} onRetry={() => void query.refetch()} />
}

export function Table({ head, children, label }: { head: string[]; children: ReactNode; label: string }) {
  return (
    <div className="overflow-x-auto rounded-control border border-rule bg-white" role="region" aria-label={label} tabIndex={0}>
      <table className="w-full [&_td]:px-4 [&_td]:py-3 [&_td]:align-top [&_th]:px-4 [&_th]:py-2.5 [&_tr]:border-b [&_tr]:border-rule [&_tbody_tr:last-child]:border-0 [&_tbody_tr:hover]:bg-desk/60">
        <thead className="bg-desk/70"><tr className="text-left">{head.map((h) => <th key={h} className="whitespace-nowrap text-[0.9rem] font-semibold text-soft">{h}</th>)}</tr></thead>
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
