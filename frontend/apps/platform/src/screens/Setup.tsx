import { Button, buttonLook, Icon, Notice, PageTitle, Panel, useToast } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { Check as Tick } from 'lucide-react'
import { type ReactNode, useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router'
import { api, problemOf, read, useAct } from '../api'
import { chosenOf, ModulePicker } from '../business/ModulePicker'
import { PersonForm } from '../business/PersonForm'
import { ProfileForm } from '../business/ProfileForm'
import { SubscriptionForm } from '../business/SubscriptionForm'
import { type Detail, LIMITS, type Step, useBusiness } from '../business/types'
import { Loaded, When } from './parts'

const STEPS = [['business', 'Business'], ['industry', 'Industry'], ['modules', 'Modules'], ['owner', 'Owner'], ['subscription', 'Subscription'], ['review', 'Review']] as const
type StepKey = (typeof STEPS)[number][0]
const ABOUT: Record<StepKey, string> = {
  business: 'Who they are and where. Each step is saved, so you can stop and come back.',
  industry: 'Sets the recommended modules, product fields and bill layout. The business gets its own copy, so changing it later does not alter the industry.',
  modules: 'Only what is switched on here is given to the business.',
  owner: 'The person who runs the business. They get every permission in it.',
  subscription: 'How long they may use it, and how much.',
  review: 'Check everything, then activate.',
}

/** Setting up a business, from nothing to open. The address holds the step, so Back and reload work. */
export function Setup() {
  const { id, step } = useParams()
  const business = useBusiness(id)
  if (!id) return <Frame b={null} step="business"><Business b={null} /></Frame>
  return (
    <Loaded query={business}>{(b) => {
      if (b.activated_at || b.status === 'archived') return <Navigate to={`/businesses/${b.id}`} replace />
      const at = STEPS.find(([key]) => key === step)?.[0]
      if (!at) return <Navigate to={`/businesses/${b.id}/setup/${STEPS.find(([key]) => key in b.checklist! && b.checklist![key as Step])?.[0] ?? 'review'}`} replace />
      const Body = BODIES[at]
      return <Frame b={b} step={at}><Body key={at} b={b} /></Frame>
    }}</Loaded>
  )
}

function Frame({ b, step, children }: { b: Detail | null; step: StepKey; children: ReactNode }) {
  const done = (key: StepKey) => b !== null && (key === 'business' || (key !== 'review' && !b.checklist![key] && (key !== 'modules' || b.industry !== null)))
  const at = STEPS.findIndex(([key]) => key === step)
  const later = b && <Link to={`/businesses/${b.id}`} className="shrink-0 py-2 text-carbon underline decoration-carbon/40 underline-offset-4 hover:decoration-carbon">Finish later</Link>
  return (
    <>
      <PageTitle about={ABOUT[step]}>{b ? `Set up ${b.business_name}` : 'New business'}</PageTitle>
      <nav aria-label="Steps" className="mb-6">
        <div className="mb-2 flex items-center justify-between gap-4 sm:hidden"><p className="text-soft">Step {at + 1} of {STEPS.length}</p>{b && later}</div>
        <div className="flex items-center justify-between gap-4 border-b border-rule">
        <ol className="flex min-w-0 gap-1 overflow-x-auto">{STEPS.map(([key, name], i) => {
          const inside = <><span aria-hidden className={`figures grid size-6 shrink-0 place-items-center rounded-full text-[0.85rem] font-bold ${done(key) ? 'bg-good text-white' : key === step ? 'bg-carbon text-white' : 'bg-carbon-wash text-carbon'}`}>{done(key) ? <Tick size={14} strokeWidth={3} /> : i + 1}</span>{name}{done(key) && <span className="sr-only"> (done)</span>}</>
          const look = `flex min-h-11 shrink-0 items-center gap-2 border-b-[3px] px-3 ${key === step ? 'border-carbon font-semibold text-ink' : 'border-transparent text-soft'}`
          return <li key={key}>{b ? <Link to={`/businesses/${b.id}/setup/${key}`} aria-current={key === step ? 'step' : undefined} className={`${look} hover:text-ink`}>{inside}</Link> : <span aria-current={key === step ? 'step' : undefined} className={look}>{inside}</span>}</li>
        })}</ol>
        {b && <span className="hidden sm:block">{later}</span>}
        </div>
      </nav>
      {children}
    </>
  )
}

function useNext(b: Detail | null, step: StepKey) {
  const go = useNavigate()
  const next = STEPS[STEPS.findIndex(([key]) => key === step) + 1]![0]
  return (id = b?.id) => void go(`/businesses/${id}/setup/${next}`, { replace: b === null })
}

function Business({ b }: { b: Detail | null }) {
  const next = useNext(b, 'business')
  const toast = useToast()
  return <Panel className="border border-rule"><ProfileForm business={b} saveLabel="Save and continue" onSaved={(id, logoProblem) => { if (logoProblem) toast.show(`Saved, but not the logo. ${logoProblem}`, 'bad'); next(id) }} /></Panel>
}

interface Industry { id: number; name: string; summary: string; icon: string; is_active: boolean; modules: { key: string; on_by_default: boolean }[] }
const useIndustries = () => useQuery({ queryKey: ['industries'], queryFn: () => read<Industry[]>('/industries') })

function Industry({ b }: { b: Detail }) {
  const industries = useIndustries()
  const next = useNext(b, 'industry')
  const [chosen, setChosen] = useState(b.industry?.id ?? null)
  const save = useAct(() => api.put(`/businesses/${b.id}/industry`, { industry_id: chosen }), 'Industry chosen', () => next())
  const names = new Map(b.modules.map((m) => [m.key, m.name]))
  return (
    <Loaded query={industries}>{(list) => (
      <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); if (chosen === b.industry?.id) next(); else save.mutate() }}>
        {save.error && <Notice tone="bad">{problemOf(save.error)}</Notice>}
        <fieldset>
          <legend className="sr-only">Industry</legend>
          <div className="grid items-start gap-3 sm:grid-cols-2 xl:grid-cols-3">{list.filter((i) => i.is_active || i.id === b.industry?.id).map((i) => {
            const on = i.modules.filter((m) => m.on_by_default)
            return (
              <label key={i.id} className={`flex gap-3 rounded-control border bg-white p-4 has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-carbon ${chosen === i.id ? 'border-carbon ring-1 ring-carbon' : 'border-rule hover:border-carbon/50'}`}>
                <input type="radio" name="industry" className="mt-1 size-5 shrink-0 accent-carbon" checked={chosen === i.id} onChange={() => setChosen(i.id)} aria-label={i.name} />
                <span className="min-w-0"><span className="flex items-center gap-2 font-semibold"><Icon name={i.icon} />{i.name}</span><span className="block text-soft">{i.summary}</span>
                  <span className="mt-1.5 block text-[0.94rem]"><span className="figures font-semibold text-carbon">{on.length}</span> recommended modules{chosen === i.id && on.length > 0 && <>: {on.map((m) => names.get(m.key) ?? m.key).join(', ')}</>}</span></span>
              </label>
            )
          })}</div>
        </fieldset>
        {b.industry && chosen !== b.industry.id && <Notice tone="warn">Choosing another industry replaces the modules switched on so far with its own.</Notice>}
        <Button type="submit" disabled={chosen === null} busy={save.isPending}>Save and continue</Button>
      </form>
    )}</Loaded>
  )
}

function Modules({ b }: { b: Detail }) {
  const industries = useIndustries()
  const next = useNext(b, 'modules')
  const [on, setOn] = useState(() => chosenOf(b.modules))
  const save = useAct(() => api.put(`/businesses/${b.id}/modules`, { modules: [...on] }), 'Modules saved', () => next())
  if (!b.industry) return <First b={b} step="industry">Choose the industry first. It brings the recommended modules.</First>
  const mine = industries.data?.find((i) => i.id === b.industry!.id)?.modules.filter((m) => m.on_by_default).map((m) => m.key)
  return (
    <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      {save.error && <Notice tone="bad">{problemOf(save.error)}</Notice>}
      {b.checklist!.modules && <Notice tone="warn">{b.checklist!.modules}</Notice>}
      <ModulePicker modules={b.modules} on={on} onChange={setOn} recommended={mine && new Set(mine)} unregistered={b.gst_status === 'unregistered'} />
      <div className="flex flex-wrap gap-3"><Button type="submit" busy={save.isPending}>Save and continue</Button><Button look="plain" disabled={!mine} onClick={() => setOn(new Set(mine))}>Back to recommended</Button></div>
    </form>
  )
}

function Owner({ b }: { b: Detail }) {
  const next = useNext(b, 'owner')
  const o = b.owner
  return (
    <Panel className="border border-rule">
      <PersonForm start={o ? { name: o.name, email: o.email, mobile: o.mobile ?? '', login_id: o.login_id ?? '', language: o.language } : { name: b.owner_name, email: b.email, mobile: b.mobile, login_id: '', language: b.language }}
        about="When the business is activated, a link is emailed to them. It works once, for a limited time, and lets them choose their own password. Nobody else sees the link. If they already sign in to another business here, they keep that account."
        saveLabel="Save and continue" said="Owner saved" send={(person) => api.put(`/businesses/${b.id}/owner`, person)} onSaved={() => next()} />
    </Panel>
  )
}

function Subscription({ b }: { b: Detail }) {
  const next = useNext(b, 'subscription')
  return <Panel className="border border-rule"><SubscriptionForm business={b} saveLabel="Save and continue" onSaved={() => next()} /></Panel>
}

const First = ({ b, step, children }: { b: Detail; step: StepKey; children: ReactNode }) => <Notice action={<Link to={`/businesses/${b.id}/setup/${step}`} className={buttonLook('plain')}>Go there</Link>}>{children}</Notice>

function Review({ b }: { b: Detail }) {
  const go = useNavigate()
  const missing = STEPS.filter(([key]) => key in b.checklist! && b.checklist![key as Step])
  const submit = useAct(() => api.post(`/businesses/${b.id}/submit`), 'Sent for activation')
  const activate = useAct(async () => {
    if (b.status === 'draft') await api.post(`/businesses/${b.id}/submit`)
    const { data } = await api.post<{ data: { email_sent: boolean | null } }>(`/businesses/${b.id}/activate`)
    return data.data.email_sent
  }, (sent) => (sent === false ? ['Activated, but the invitation could not be emailed. Send it again under Users.', 'bad'] : ['Business activated', 'good']), () => void go(`/businesses/${b.id}`))
  const s = b.subscription
  const parts: [StepKey, string, [string, ReactNode][]][] = [
    ['business', 'Business', [['Name', b.business_name], ['Code', b.business_code], ['Tenant ID', b.public_code], ['Contact', `${b.mobile}, ${b.email}`], ['Address', `${b.address}, ${b.district}, ${b.region} ${b.pin_code}`], ['GST', b.gstin ?? 'Not registered']]],
    ['industry', 'Industry', [['Industry', b.industry?.name ?? 'Not chosen']]],
    ['modules', 'Modules', [['Switched on', b.modules.filter((m) => m.chosen && !m.is_core).map((m) => m.name).join(', ') || 'None besides the ones always on']]],
    ['owner', 'Owner', b.owner ? [['Name', b.owner.name], ['Email', b.owner.email], ['Mobile', b.owner.mobile ?? 'None'], ['Login ID', b.owner.login_id ?? 'None']] : [['Name', 'Not added']]],
    ['subscription', 'Subscription', s ? [['Plan', s.plan.name], ['First day', s.starts_on ? <When at={s.starts_on} /> : 'The day of activation'], ['Trial', s.trial_days ? `${s.trial_days} days` : 'None'], ['Last day', s.ends_on ? <When at={s.ends_on} /> : s.trial_days ? 'When the trial ends' : 'No end'], ['Limits', LIMITS.map(([key, name]) => `${name}: ${b.usage[key].limit ?? 'no limit'}`).join(', ')]] : [['Plan', 'Not chosen']]],
  ]
  const problem = problemOf(activate.error ?? submit.error)
  return (
    <div className="space-y-5">
      {problem && <Notice tone="bad">{problem}</Notice>}
      {b.status === 'pending' && missing.length === 0 && <Notice>Everything is filled in. This business is waiting for activation.</Notice>}
      {missing.length > 0 && <Notice tone="warn"><p className="font-semibold">Before it can be activated:</p><ul className="mt-1">{missing.map(([key]) => <li key={key}><Link className="underline underline-offset-4" to={`/businesses/${b.id}/setup/${key}`}>{b.checklist![key as Step]}</Link></li>)}</ul></Notice>}
      <div className="grid gap-4 lg:grid-cols-2">{parts.map(([key, name, rows]) => (
        <Panel key={key} className={`border border-rule ${key === 'subscription' ? 'lg:col-span-2' : ''}`}>
          <div className="mb-3 flex items-center justify-between gap-3"><h2 className="text-lg">{name}</h2><Link to={`/businesses/${b.id}/setup/${key}`} aria-label={`Change ${name}`} className="py-2 text-carbon underline underline-offset-4">Change</Link></div>
          <dl className={`gap-x-8 gap-y-2.5 ${key === 'subscription' ? 'grid lg:grid-cols-2' : 'space-y-2.5'}`}>{rows.map(([k, value]) => <div key={k} className="grid grid-cols-[7.5rem_1fr] gap-3"><dt className="text-soft">{k}</dt><dd className="figures min-w-0 break-words">{value}</dd></div>)}</dl>
        </Panel>
      ))}</div>
      <div className="flex flex-wrap items-center gap-3">
        <Button disabled={missing.length > 0 || submit.isPending} busy={activate.isPending} onClick={() => activate.mutate()}>Activate and invite the owner</Button>
        {b.status === 'draft' && <Button look="plain" disabled={missing.length > 0 || activate.isPending} busy={submit.isPending} onClick={() => submit.mutate()}>Submit without activating</Button>}
      </div>
    </div>
  )
}

const BODIES: Record<StepKey, (props: { b: Detail }) => ReactNode> = { business: Business, industry: Industry, modules: Modules, owner: Owner, subscription: Subscription, review: Review }
