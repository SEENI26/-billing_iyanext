import { ApiError, Button, Dialog, Field, Notice, PageTitle, Tag } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api, problemOf, read, useAct } from '../api'
import { useCatalogue } from '../catalogue'
import { Check, Loaded, Table } from './parts'

interface Plan { id: number; key: string; name: string; trial_days: number; user_limit: number | null; includes_all_modules: boolean; is_default: boolean; is_active: boolean; modules: string[] }

export function Plans() {
  const plans = useQuery({ queryKey: ['plans'], queryFn: () => read<Plan[]>('/plans') })
  const [editing, setEditing] = useState<Plan | 'new' | null>(null)
  return (
    <>
      <PageTitle about="New businesses start on the default plan. Move a business to another plan from its own page." action={<Button onClick={() => setEditing('new')}>Add plan</Button>}>Plans</PageTitle>
      <Loaded query={plans}>{(list) => (
        <Table label="Plans" head={['Plan', 'Trial', 'Users', 'Modules', '']}>
          {list.map((p) => <tr key={p.id}><td className="font-semibold">{p.name} {p.is_default && <Tag>Default</Tag>} {!p.is_active && <Tag tone="warn">Not offered</Tag>}</td><td className="figures">{p.trial_days} days</td><td className="figures">{p.user_limit ?? 'No limit'}</td><td>{p.includes_all_modules ? 'All' : p.modules.length}</td><td className="text-right"><Button look="plain" onClick={() => setEditing(p)} aria-label={`Edit ${p.name}`}>Edit</Button></td></tr>)}
        </Table>
      )}</Loaded>
      <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? 'Add plan' : editing ? `Edit ${editing.name}` : ''}>{editing && <PlanForm plan={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}</Dialog>
    </>
  )
}

function PlanForm({ plan, onDone }: { plan: Plan | null; onDone: () => void }) {
  const catalogue = useCatalogue()
  const [v, setV] = useState(() => ({ ...(plan ?? { name: '', includes_all_modules: true, is_default: false, is_active: true, modules: [] as string[] }), trial_days: String(plan?.trial_days ?? 14), user_limit: String(plan?.user_limit ?? '') }))
  const save = useAct(() => { const body = { ...v, trial_days: Number(v.trial_days), user_limit: v.user_limit === '' ? null : Number(v.user_limit) }; return plan ? api.put(`/plans/${plan.id}`, body) : api.post('/plans', body) }, plan ? 'Plan saved' : 'Plan added', onDone)
  const wrong = save.error instanceof ApiError ? save.error.errors : {}
  return (
    <form noValidate className="space-y-4" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      {save.error && <Notice tone="bad">{Object.values(wrong)[0]?.[0] ?? problemOf(save.error)}</Notice>}
      <Field label="Name" error={wrong.name?.[0]}>{(p) => <input {...p} className="control" value={v.name} onChange={(e) => setV({ ...v, name: e.target.value })} />}</Field>
      <div className="grid grid-cols-2 gap-4">
        <Field label="Trial days" error={wrong.trial_days?.[0]}>{(p) => <input {...p} inputMode="numeric" className="control figures" value={v.trial_days} onChange={(e) => setV({ ...v, trial_days: e.target.value })} />}</Field>
        <Field label="Most users" hint="Leave empty for no limit" error={wrong.user_limit?.[0]}>{(p) => <input {...p} inputMode="numeric" className="control figures" value={v.user_limit} onChange={(e) => setV({ ...v, user_limit: e.target.value })} />}</Field>
      </div>
      <div><Check label="Default for new businesses" checked={v.is_default} onChange={(is_default) => setV({ ...v, is_default })} /><Check label="Can be given to businesses" checked={v.is_active} onChange={(is_active) => setV({ ...v, is_active })} /><Check label="Includes every module" checked={v.includes_all_modules} onChange={(includes_all_modules) => setV({ ...v, includes_all_modules })} /></div>
      {!v.includes_all_modules && <fieldset><legend className="font-medium">Modules in this plan</legend>{catalogue.data?.data.filter((m) => !m.is_core).map((m) => <Check key={m.key} label={m.name} checked={v.modules.includes(m.key)} onChange={(on) => setV({ ...v, modules: on ? [...v.modules, m.key] : v.modules.filter((k) => k !== m.key) })} />)}</fieldset>}
      <Button type="submit" busy={save.isPending}>{plan ? 'Save plan' : 'Add plan'}</Button>
    </form>
  )
}
