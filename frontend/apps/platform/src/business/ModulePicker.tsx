import { Chip, Notice, Switch, Tag } from '@iyanext/ui'
import { useState } from 'react'
import { readable } from '../screens/AuditLog'
import type { BusinessModule } from './types'

/** What each area of modules is called on the page. */
const AREA: Record<string, string> = { core: 'Core', products: 'Products', selling: 'Selling', buying: 'Buying', stock: 'Stock', people: 'People', accounts: 'Accounts', compliance: 'Compliance', service: 'Service' }
const AREA_ICONS: Record<string, string> = { products: 'package', selling: 'receipt', buying: 'shopping-cart', stock: 'boxes', people: 'users', accounts: 'wallet', compliance: 'shield', service: 'wrench' }

export const chosenOf = (modules: BusinessModule[]) => new Set(modules.filter((m) => m.chosen && !m.is_core).map((m) => m.key))

/** Switching one on brings what it needs. Switching off one that others need is refused, naming them. */
export function change(modules: BusinessModule[], on: Set<string>, key: string, enable: boolean): { on: Set<string>; said: string | null; refused?: boolean } {
  const byKey = new Map(modules.map((m) => [m.key, m]))
  const name = (k: string) => byKey.get(k)?.name ?? k
  const list = (keys: string[]) => new Intl.ListFormat('en', { type: 'conjunction' }).format(keys.map(name))
  if (!enable) {
    const users = modules.filter((m) => on.has(m.key) && m.key !== key && m.needs.includes(key)).map((m) => m.key)
    if (users.length) return { on, refused: true, said: `${name(key)} is needed by ${list(users)}. Switch ${users.length > 1 ? 'those' : 'that'} off first.` }
    return { on: new Set([...on].filter((k) => k !== key)), said: null }
  }
  const next = new Set(on)
  const add = (k: string) => { if (next.has(k) || !byKey.has(k) || byKey.get(k)!.is_core) return; next.add(k); byKey.get(k)!.needs.forEach(add) }
  add(key)
  const brought = [...next].filter((k) => !on.has(k) && k !== key)
  return { on: next, said: brought.length ? `${name(key)} needs ${list(brought)}, so ${brought.length > 1 ? 'they were' : 'it was'} switched on too.` : null }
}

export function ModulePicker({ modules, on, onChange, recommended, saved, unregistered }: { modules: BusinessModule[]; on: Set<string>; onChange: (on: Set<string>) => void; recommended?: Set<string> | undefined; saved?: boolean; unregistered: boolean }) {
  const [said, setSaid] = useState<{ text: string; refused: boolean } | null>(null)
  const choosable = modules.filter((m) => !m.is_core && (m.is_active || m.chosen))
  const flip = (key: string, enable: boolean) => { const r = change(modules, on, key, enable); setSaid(r.said ? { text: r.said, refused: Boolean(r.refused) } : null); if (!r.refused) onChange(r.on) }
  return (
    <div className="space-y-3">
      <p className="text-soft">Always on: {modules.filter((m) => m.is_core).map((m) => m.name).join(', ')}. {on.size} more switched on.</p>
      {/* The list is long: the answer stays in sight wherever the switch was. */}
      <div aria-live="polite" className="sticky top-16 z-10 lg:top-3">{said && <Notice tone={said.refused ? 'warn' : 'info'}>{said.text}</Notice>}</div>
      <div className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
        {[...new Set(choosable.map((m) => m.group))].map((area) => (
          <div key={area} className="card p-4 sm:p-5">
            <h3 className="flex items-center gap-3 text-lg"><Chip icon={AREA_ICONS[area] ?? 'layers'} className="size-10" />{AREA[area] ?? readable(area)}</h3>
            <ul className="mt-2 divide-y divide-rule">{choosable.filter((m) => m.group === area).map((m) => (
              <li key={m.key} className="flex items-center justify-between gap-3 py-1">
                <span title={m.description ?? undefined}>{m.name} {recommended?.has(m.key) && !on.has(m.key) && <Tag tone="good">Recommended</Tag>} {!m.is_built && <Tag>Not built yet</Tag>} {!m.is_active ? <Tag tone="warn">Withdrawn</Tag> : on.has(m.key) && m.requires_gstin && unregistered ? <Tag tone="warn">Works once GST registered</Tag> : saved && m.chosen && on.has(m.key) && !m.working && <Tag tone="warn">Not in this plan</Tag>}</span>
                <Switch hideLabel label={m.name} checked={on.has(m.key)} onChange={(enable) => flip(m.key, enable)} />
              </li>
            ))}</ul>
          </div>
        ))}
      </div>
    </div>
  )
}
