import { Chip, LoadError, Loading, Panel, Tag, useLanguage } from '@iyanext/ui'
import type { UseQueryResult } from '@tanstack/react-query'
import type { ReactNode } from 'react'

export type State = 'draft' | 'pending' | 'trial' | 'active' | 'not_started' | 'trial_ended' | 'expired' | 'suspended' | 'archived'
export const STATE: Record<State, string> = {
  draft: 'Draft', pending: 'Waiting for activation', trial: 'On trial', active: 'Active', not_started: 'Not started yet',
  trial_ended: 'Trial ended', expired: 'Expired', suspended: 'Suspended', archived: 'Archived',
}
const TONE: Partial<Record<State, 'good' | 'info' | 'warn'>> = { active: 'good', trial: 'info', draft: 'info', pending: 'warn', not_started: 'warn' }
/** What the states come down to. The colours were checked to stay apart for colour-blind eyes, and each always stands beside its name. */
export const FAMILIES: { name: string; ink: string; states: State[] }[] = [
  { name: 'Working', ink: '#12805a', states: ['active', 'trial'] },
  { name: 'Being set up', ink: '#4c84f2', states: ['draft', 'pending'] },
  { name: 'Cannot sign in', ink: '#cf3f58', states: ['not_started', 'trial_ended', 'expired', 'suspended'] },
  { name: 'Archived', ink: '#8595b0', states: ['archived'] },
]

export const StateTag = ({ state }: { state: State }) => <Tag tone={TONE[state] ?? 'bad'}>{STATE[state]}</Tag>

/** Draws a screen once its data is here. */
export function Loaded<T>({ query, children }: { query: UseQueryResult<T>; children: (data: T) => ReactNode }) {
  if (query.data !== undefined) return <>{children(query.data)}</>
  return query.isPending ? <Loading /> : <LoadError error={query.error} onRetry={() => void query.refetch()} />
}

/** What stands under a name in a list. */
export const Under = ({ children }: { children: ReactNode }) => <span className="block font-normal text-soft">{children}</span>

export const Nothing = ({ children }: { children: ReactNode }) => <div className="card px-4 py-10 text-center text-soft">{children}</div>

export type Fact = [name: string, value: ReactNode]
/** Names with their values under them, two in a row. A long value takes the whole row. */
export const Facts = ({ rows, className = '' }: { rows: Fact[]; className?: string }) => (
  <dl className={`grid grid-cols-2 gap-x-5 gap-y-3.5 ${className}`}>{rows.map(([name, value]) => (
    <div key={name} className={`min-w-0 ${typeof value === 'string' && value.length > 18 ? 'col-span-2' : ''}`}><dt className="text-[0.94rem] text-soft">{name}</dt><dd className="figures break-words font-medium">{value}</dd></div>
  ))}</dl>
)

/** One group of facts, and the way to change them. */
export const FactCard = ({ icon, name, rows, action, className = '', wide }: { icon: string; name: string; rows: Fact[]; action?: ReactNode; className?: string; wide?: boolean }) => (
  <Panel className={className}>
    <div className="mb-4 flex items-center gap-3"><Chip icon={icon} className="size-10" /><h2 className="min-w-0 flex-1 text-lg">{name}</h2>{action}</div>
    <Facts rows={rows} className={wide ? 'lg:grid-cols-4' : ''} />
  </Panel>
)
export const changeLook = 'inline-flex min-h-11 items-center font-medium text-carbon underline-offset-4 hover:underline'

export function When({ at, time }: { at: string; time?: boolean }) {
  const { date } = useLanguage()
  return <time dateTime={at} className="figures whitespace-nowrap">{date(at, time)}</time>
}

export const Check = ({ label, checked, onChange, disabled }: { label: ReactNode; checked: boolean; onChange: (on: boolean) => void; disabled?: boolean }) => (
  <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-5 shrink-0 accent-carbon" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} /><span>{label}</span></label>
)
