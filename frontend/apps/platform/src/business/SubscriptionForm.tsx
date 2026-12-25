import { Button, Field, Notice } from '@iyanext/ui'
import { useState } from 'react'
import { api, useAct } from '../api'
import { Loaded } from '../screens/parts'
import { type Detail, type LimitKey, LIMITS, type Plan, restOf, today, usePlans, wrongWith } from './types'

type Props = { business: Detail; renewing?: boolean; saveLabel: string; onSaved: () => void }

export const SubscriptionForm = (props: Props) => <Loaded query={usePlans()}>{(plans) => <Form {...props} plans={plans} />}</Loaded>

const limitsOf = (plan: Plan | undefined) => Object.fromEntries(LIMITS.map(([key, , column]) => [key, String(plan?.[column] ?? '')])) as Record<LimitKey, string>

function Form({ business: b, renewing = false, saveLabel, onSaved, plans }: Props & { plans: Plan[] }) {
  const now = b.subscription
  const first = plans.find((p) => p.id === now?.plan.id) ?? plans.find((p) => p.is_default) ?? plans[0]
  const [v, setV] = useState(() => ({
    plan_id: String(first?.id ?? ''),
    starts_on: renewing ? today() : now?.starts_on ?? '',
    trial_days: String(now?.trial_days ?? first?.trial_days ?? 0),
    ends_on: renewing ? '' : now?.ends_on ?? '',
    limits: now ? Object.fromEntries(LIMITS.map(([key]) => [key, String(b.usage[key].limit ?? '')])) as Record<LimitKey, string> : limitsOf(first),
  }))
  const save = useAct(() => {
    const body = {
      plan_id: Number(v.plan_id), starts_on: v.starts_on || null, ends_on: v.ends_on || null,
      // Not a number is sent as typed, so that the server says what is wrong with it.
      limits: Object.fromEntries(LIMITS.map(([key]) => [key, v.limits[key].trim() === '' ? null : v.limits[key].trim()])),
    }
    return renewing ? api.post(`/businesses/${b.id}/subscription/renew`, body) : api.put(`/businesses/${b.id}/subscription`, { ...body, trial_days: v.trial_days.trim() })
  }, renewing ? 'Subscription renewed' : 'Subscription saved', onSaved)
  const wrong = wrongWith(save.error)
  const problem = restOf(save.error, ['plan_id', 'starts_on', 'ends_on', 'trial_days', ...LIMITS.map(([key]) => `limits.${key}`)])

  // Another plan brings its own numbers, which can then be changed for this business.
  const choosePlan = (id: string) => { const plan = plans.find((p) => String(p.id) === id); setV({ ...v, plan_id: id, limits: limitsOf(plan), trial_days: b.activated_at ? v.trial_days : String(plan?.trial_days ?? 0) }) }
  const plan = plans.find((p) => String(p.id) === v.plan_id)
  const left = plan && !plan.includes_all_modules ? b.modules.filter((m) => m.chosen && !m.is_core && !plan.modules.includes(m.key)) : []
  return (
    <form noValidate className="space-y-6" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      {problem && <Notice tone="bad">{problem}</Notice>}
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Plan" error={wrong('plan_id')} className="sm:col-span-2">{(p) => <select {...p} className="control" value={v.plan_id} onChange={(e) => choosePlan(e.target.value)}>{plans.filter((x) => x.is_active || x.id === now?.plan.id).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select>}</Field>
        <Field label="First day" error={wrong('starts_on')} hint={b.activated_at ? undefined : 'Leave empty to start on the day of activation'}>{(p) => <input {...p} type="date" className="control" max={renewing ? today() : undefined} value={v.starts_on} onChange={(e) => setV({ ...v, starts_on: e.target.value })} />}</Field>
        <Field label="Last day" error={wrong('ends_on')} hint="Leave empty for no end">{(p) => <input {...p} type="date" className="control" min={today()} value={v.ends_on} onChange={(e) => setV({ ...v, ends_on: e.target.value })} />}</Field>
        {!renewing && <Field label="Trial days" error={wrong('trial_days')} hint="0 for no trial. Without a last day, access ends when the trial does.">{(p) => <input {...p} inputMode="numeric" className="control figures" value={v.trial_days} onChange={(e) => setV({ ...v, trial_days: e.target.value })} />}</Field>}
      </div>
      {left.length > 0 && <Notice tone="warn">This plan does not include {new Intl.ListFormat('en').format(left.map((m) => m.name))}. The business will not see {left.length > 1 ? 'them' : 'it'} until it is on a plan that does. Nothing is deleted.</Notice>}
      <fieldset>
        <legend className="mb-1 text-lg font-semibold">Limits for this business</legend>
        <p className="mb-3 text-soft">They start from the plan. Leave one empty for no limit. A lower limit removes nothing: it only stops more being added.</p>
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{LIMITS.map(([key, name]) => (
          <Field key={key} label={name} error={wrong(`limits.${key}`)} hint={b.activated_at ? `${b.usage[key].used} in use` : undefined}>{(p) => <input {...p} inputMode="numeric" className="control figures" value={v.limits[key]} onChange={(e) => setV({ ...v, limits: { ...v.limits, [key]: e.target.value } })} />}</Field>
        ))}</div>
      </fieldset>
      <Button type="submit" busy={save.isPending}>{saveLabel}</Button>
    </form>
  )
}
