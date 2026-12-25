import { Button, Chip, DataList, Dialog, Field, Notice, PageTitle, Tag } from '@iyanext/ui'
import { useState } from 'react'
import { api, problemOf, useAct } from '../api'
import { useCatalogue } from '../catalogue'
import { LIMITS, type Plan, usePlans, wrongWith } from '../business/types'
import { Check, Loaded } from './parts'

export function Plans() {
  const plans = usePlans()
  const [editing, setEditing] = useState<Plan | 'new' | null>(null)
  return (
    <>
      <PageTitle about="New businesses start on the default plan, and take their limits from it. A change here does not alter businesses that already have it." action={<Button onClick={() => setEditing('new')}>Add plan</Button>}>Plans</PageTitle>
      <Loaded query={plans}>{(list) => (
        <DataList label="Plans" rows={list} lead={() => <Chip icon="clipboard" className="size-10" />} extra={[
          { key: 'name', label: 'Plan', render: (p) => <>{p.name} {p.is_default && <Tag>Default</Tag>} {!p.is_active && <Tag tone="warn">Not offered</Tag>}</> },
          { key: 'trial', label: 'Trial', render: (p) => <span className="figures">{p.trial_days} days</span> },
          ...LIMITS.map(([key, label, column]) => ({ key, label, render: (p: Plan) => <span className="figures">{p[column] ?? 'No limit'}</span> })),
          { key: 'modules', label: 'Modules', render: (p) => (p.includes_all_modules ? 'All' : p.modules.length) },
          { key: 'do', label: '', numeric: true, render: (p) => <Button look="plain" onClick={() => setEditing(p)} aria-label={`Edit ${p.name}`}>Edit</Button> },
        ]} />
      )}</Loaded>
      <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? 'Add plan' : editing ? `Edit ${editing.name}` : ''}>{editing && <PlanForm plan={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}</Dialog>
    </>
  )
}

function PlanForm({ plan, onDone }: { plan: Plan | null; onDone: () => void }) {
  const catalogue = useCatalogue()
  const [v, setV] = useState(() => ({ ...(plan ?? { name: '', includes_all_modules: true, is_default: false, is_active: true, modules: [] as string[] }), trial_days: String(plan?.trial_days ?? 14), limits: Object.fromEntries(LIMITS.map(([, , column]) => [column, String(plan?.[column] ?? '')])) as Record<string, string> }))
  const save = useAct(() => { const { limits, ...rest } = v; const body = { ...rest, trial_days: v.trial_days.trim(), ...Object.fromEntries(Object.entries(limits).map(([k, n]) => [k, n.trim() || null])) }; return plan ? api.put(`/plans/${plan.id}`, body) : api.post('/plans', body) }, plan ? 'Plan saved' : 'Plan added', onDone)
  const wrong = wrongWith(save.error)
  return (
    <form noValidate className="space-y-4" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      {save.error && <Notice tone="bad">{problemOf(save.error)}</Notice>}
      <Field label="Name" error={wrong('name')}>{(p) => <input {...p} className="control" value={v.name} onChange={(e) => setV({ ...v, name: e.target.value })} />}</Field>
      <div className="grid grid-cols-2 gap-4">
        <Field label="Trial days" error={wrong('trial_days')}>{(p) => <input {...p} inputMode="numeric" className="control figures" value={v.trial_days} onChange={(e) => setV({ ...v, trial_days: e.target.value })} />}</Field>
        {LIMITS.map(([key, name, column]) => <Field key={key} label={`Most ${name.charAt(0).toLowerCase()}${name.slice(1)}`} hint="Empty for no limit" error={wrong(column)}>{(p) => <input {...p} inputMode="numeric" className="control figures" value={v.limits[column]} onChange={(e) => setV({ ...v, limits: { ...v.limits, [column]: e.target.value } })} />}</Field>)}
      </div>
      <div><Check label="Default for new businesses" checked={v.is_default} onChange={(is_default) => setV({ ...v, is_default })} /><Check label="Can be given to businesses" checked={v.is_active} onChange={(is_active) => setV({ ...v, is_active })} /><Check label="Includes every module" checked={v.includes_all_modules} onChange={(includes_all_modules) => setV({ ...v, includes_all_modules })} /></div>
      {!v.includes_all_modules && <fieldset><legend className="font-medium">Modules in this plan</legend>{catalogue.data?.data.filter((m) => !m.is_core).map((m) => <Check key={m.key} label={m.name} checked={v.modules.includes(m.key)} onChange={(on) => setV({ ...v, modules: on ? [...v.modules, m.key] : v.modules.filter((k) => k !== m.key) })} />)}</fieldset>}
      <Button type="submit" busy={save.isPending}>{plan ? 'Save plan' : 'Add plan'}</Button>
    </form>
  )
}
