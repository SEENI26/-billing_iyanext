import { Button, Dialog, Field, Notice, PageTitle, Panel, Switch, Tag } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { api, problemOf, read, useAct } from '../api'
import { readable } from './AuditLog'
import { Loaded, type State, StateTag, When } from './parts'

/** What each area of modules is called on the page. */
const AREA: Record<string, string> = { core: 'Core', products: 'Products', selling: 'Selling', buying: 'Buying', stock: 'Stock', people: 'People', accounts: 'Accounts', compliance: 'Compliance', service: 'Service' }

interface Detail {
  id: number; public_code: string; business_name: string; owner_name: string; mobile: string; email: string; address: string; district: string; pin_code: string; state: string
  status: State; created_at: string; gst_status: string; gstin: string | null; plan_id: number; suspended_at: string | null; suspension_reason: string | null; support_access_enabled: boolean
  industry: { id: number; name: string }; plan: { id: number; name: string; user_limit: number | null }; users_count: number
  modules: { key: string; name: string; group: string; is_core: boolean; is_active: boolean; is_built: boolean; needs: string[]; chosen: boolean; offered: boolean; working: boolean }[]
}
type Asking = 'suspend' | 'trial' | 'plan' | 'support'

export function Business() {
  const { id } = useParams()
  const business = useQuery({ queryKey: ['business', id], queryFn: () => read<Detail>(`/businesses/${id}`) })
  return <Loaded query={business}>{(b) => <View b={b} />}</Loaded>
}

function View({ b }: { b: Detail }) {
  const [asking, setAsking] = useState<Asking | null>(null)
  const activate = useAct(() => api.post(`/businesses/${b.id}/activate`), 'Business activated')
  const module = useAct(({ key, enabled }: { key: string; enabled: boolean }) => {
    // What a module needs comes with it. Taking away one that others need is refused, naming them.
    const byKey = new Map(b.modules.map((m) => [m.key, m]))
    const on = new Set(b.modules.filter((m) => m.chosen && !m.is_core && m.key !== key).map((m) => m.key))
    const add = (k: string) => { if (on.has(k) || byKey.get(k)?.is_core) return; on.add(k); byKey.get(k)?.needs.forEach(add) }
    if (enabled) add(key)
    return api.put(`/businesses/${b.id}/modules`, { modules: [...on] })
  }, 'Modules changed')
  type Row = [string, React.ReactNode]
  const groups: [string, Row[]][] = [
    ['Contact', [['Owner', b.owner_name], ['Mobile', b.mobile], ['Email', b.email]]],
    ['Location', [['Address', b.address], ['District', b.district], ['State and PIN', `${b.state} ${b.pin_code}`], ['GST', b.gstin ?? 'Not registered']]],
    ['Subscription', [['Plan', b.plan.name], ['Users', `${b.users_count}${b.plan.user_limit ? ` of ${b.plan.user_limit}` : ''}`], ['Industry', b.industry.name], ['Joined', <When key="j" at={b.created_at} />], ['Business code', b.public_code]]],
  ]
  const areas = [...new Set(b.modules.filter((m) => !m.is_core).map((m) => m.group))]
  return (
    <>
      <PageTitle action={<StateTag state={b.status} />}>{b.business_name}</PageTitle>
      <div className="space-y-6">
        {b.status === 'suspended' && <Notice tone="bad">Suspended {b.suspended_at && <>on <When at={b.suspended_at} /></>}: {b.suspension_reason}</Notice>}
        {activate.error && <Notice tone="bad">{problemOf(activate.error)}</Notice>}
        <div className="flex flex-wrap items-center gap-3">
          {b.status !== 'active' && <Button busy={activate.isPending} onClick={() => activate.mutate()}>Activate</Button>}
          <Button look="plain" onClick={() => setAsking('plan')}>Change plan</Button>
          <Button look="plain" onClick={() => setAsking('trial')}>Extend trial</Button>
          <Button look="plain" disabled={!b.support_access_enabled} onClick={() => setAsking('support')}>Open for support</Button>
          {!b.support_access_enabled && <p className="text-soft">The owner has not allowed support access.</p>}
          {b.status !== 'suspended' && <Button look="danger" className="sm:ml-auto" onClick={() => setAsking('suspend')}>Suspend</Button>}
        </div>
        <div className="grid gap-4 lg:grid-cols-3">
          {groups.map(([name, rows]) => (
            <Panel key={name} className="border border-rule">
              <h2 className="mb-3 text-lg">{name}</h2>
              <dl className="space-y-2.5">{rows.map(([k, v]) => <div key={k} className="grid grid-cols-[7.5rem_1fr] gap-3"><dt className="text-soft">{k}</dt><dd className="figures min-w-0 break-words">{v}</dd></div>)}</dl>
            </Panel>
          ))}
        </div>
        <section>
          <h2 className="mb-2 text-xl">Modules</h2>
          {module.error && <div className="mb-3"><Notice tone="bad">{problemOf(module.error)}</Notice></div>}
          <div className="grid gap-4 rounded-control border border-rule bg-white p-4 sm:grid-cols-2 sm:px-6 lg:grid-cols-3">
            {areas.map((area) => (
              <div key={area}>
                <h3 className="border-b border-rule pb-1.5 text-[0.9rem] font-semibold text-soft">{AREA[area] ?? readable(area)}</h3>
                <ul>{b.modules.filter((m) => !m.is_core && m.group === area).map((m) => (
                  <li key={m.key} className="flex items-center justify-between gap-3 border-b border-rule/60 py-1 last:border-0"><span>{m.name} {!m.is_built && <Tag>Not built yet</Tag>} {m.chosen && !m.working && <Tag tone="warn">Not available on this plan or GST status</Tag>}</span>
                    <Switch hideLabel label={m.name} checked={m.chosen} disabled={module.isPending} onChange={(enabled) => module.mutate({ key: m.key, enabled })} /></li>
                ))}</ul>
              </div>
            ))}
          </div>
        </section>
      </div>
      <Ask b={b} asking={asking} onClose={() => setAsking(null)} />
    </>
  )
}

const TITLES: Record<Asking, string> = { suspend: 'Suspend this business', trial: 'Extend the trial', plan: 'Change the plan', support: 'Open for support' }

function Ask({ b, asking, onClose }: { b: Detail; asking: Asking | null; onClose: () => void }) {
  return <Dialog open={asking !== null} onClose={onClose} title={asking ? TITLES[asking] : ''}>{asking && <AskForm key={asking} b={b} asking={asking} onClose={onClose} />}</Dialog>
}

function AskForm({ b, asking, onClose }: { b: Detail; asking: Asking; onClose: () => void }) {
  const go = useNavigate()
  const [value, setValue] = useState(asking === 'plan' ? String(b.plan_id) : '')
  const [missing, setMissing] = useState<string>()
  const plans = useQuery({ queryKey: ['plans'], queryFn: () => read<{ id: number; name: string; is_active: boolean }[]>('/plans'), enabled: asking === 'plan' })
  const act = useAct(async () => {
    if (asking === 'suspend') return api.post(`/businesses/${b.id}/suspend`, { reason: value })
    if (asking === 'trial') return api.post(`/businesses/${b.id}/extend-trial`, { until: value })
    if (asking === 'plan') return api.put(`/businesses/${b.id}/plan`, { plan_id: Number(value) })
    const { data } = await api.post('/support-sessions', { business_id: b.id, reason: value })
    void go(`/support/${data.data.id}`)
  }, { suspend: 'Business suspended', trial: 'Trial extended', plan: 'Plan changed', support: 'Support session opened' }[asking], onClose)

  const submit = () => {
    const least = asking === 'suspend' ? 5 : asking === 'support' ? 10 : 1
    if (value.trim().length < least) return setMissing(asking === 'trial' ? 'Choose a date' : `Write a reason of at least ${least} characters`)
    setMissing(undefined)
    act.mutate()
  }
  return (
    <form noValidate className="space-y-4" onSubmit={(e) => { e.preventDefault(); submit() }}>
      {act.error && <Notice tone="bad">{problemOf(act.error)}</Notice>}
      {asking === 'suspend' && <p>Everyone in {b.business_name} is shut out at once. Nothing is deleted, and you can activate it again.</p>}
      {asking === 'support' && <p>You can look, not change, for 60 minutes. The owner sees your reason in their activity.</p>}
      {(asking === 'suspend' || asking === 'support') && <Field label="Reason" error={missing}>{(p) => <textarea {...p} rows={3} maxLength={500} className="control" value={value} onChange={(e) => setValue(e.target.value)} />}</Field>}
      {asking === 'trial' && <Field label="Trial runs until" error={missing}>{(p) => <input {...p} type="date" className="control" value={value} onChange={(e) => setValue(e.target.value)} />}</Field>}
      {asking === 'plan' && <Field label="Plan">{(p) => <select {...p} className="control" value={value} onChange={(e) => setValue(e.target.value)}>{plans.data?.filter((x) => x.is_active || x.id === b.plan_id).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select>}</Field>}
      <Button type="submit" look={asking === 'suspend' ? 'danger' : 'primary'} busy={act.isPending}>{{ suspend: 'Suspend', trial: 'Extend trial', plan: 'Change plan', support: 'Open for support' }[asking]}</Button>
    </form>
  )
}
