import { Avatar, Button, buttonLook, Chip, DataList, Dialog, Field, Notice, SaveBar, Tag, tabLook, useToast } from '@iyanext/ui'
import { ArrowLeft } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { api, problemOf, useAct } from '../api'
import { chosenOf, ModulePicker } from '../business/ModulePicker'
import { People } from '../business/People'
import { ProfileForm } from '../business/ProfileForm'
import { SubscriptionForm } from '../business/SubscriptionForm'
import { type Detail, LIMITS, useBusiness } from '../business/types'
import { Log } from './AuditLog'
import { changeLook, type Fact, FactCard, Loaded, StateTag, When } from './parts'

const TABS = [['details', 'Details'], ['modules', 'Modules'], ['users', 'Users'], ['history', 'History']] as const
type Asking = 'suspend' | 'support' | 'archive' | 'profile' | 'subscription' | 'renew'
const NOTES: Partial<Record<Detail['state'], string>> = {
  trial_ended: 'The trial has ended, so nobody can sign in to this business. Renew it to let them back.',
  expired: 'The subscription has ended, so nobody can sign in to this business. Renew it to let them back.',
  not_started: 'The subscription has not started yet, so nobody can sign in to this business.',
}

export function Business() {
  const business = useBusiness(useParams().id)
  return <Loaded query={business}>{(b) => <View key={b.id} b={b} />}</Loaded>
}

function View({ b }: { b: Detail }) {
  const [params, setParams] = useSearchParams()
  const [asking, setAsking] = useState<Asking | null>(null)
  const tab = TABS.find(([key]) => key === params.get('tab'))?.[0] ?? 'details'
  const activate = useAct(() => api.post(`/businesses/${b.id}/activate`), 'Business activated')
  const restore = useAct(() => api.post(`/businesses/${b.id}/restore`), 'Business restored')
  const settingUp = b.activated_at === null && b.status !== 'archived'
  const missing = Object.values(b.checklist ?? {}).filter((m) => m !== null)
  const problem = problemOf(activate.error ?? restore.error)
  return (
    <>
      <Link to="/businesses" className={`${changeLook} mb-1 gap-1.5`}><ArrowLeft size={18} strokeWidth={1.75} aria-hidden />All businesses</Link>
      <div className="space-y-5">
        <header className="card p-4 sm:p-6">
          <div className="flex items-center gap-4">
            {b.has_logo ? <img src={`/api/v1/platform/businesses/${b.id}/logo`} alt="" className="size-14 shrink-0 rounded-control border border-rule object-contain" /> : <Avatar name={b.business_name} className="size-14 text-2xl" />}
            <div className="min-w-0"><div className="flex flex-wrap items-center gap-x-3 gap-y-1"><h1 className="min-w-0 break-words text-[1.6rem] sm:text-[1.85rem]">{b.business_name}</h1><StateTag state={b.state} /></div><p className="text-soft">{[b.industry?.name, b.district, b.region].filter(Boolean).join(', ')}</p></div>
          </div>
          <div className="mt-4 flex flex-wrap items-center gap-3 border-t border-rule pt-4 empty:hidden">
            {b.status === 'suspended' && <Button busy={activate.isPending} onClick={() => activate.mutate()}>Activate</Button>}
            {b.status === 'archived' && <Button busy={restore.isPending} onClick={() => restore.mutate()}>Restore</Button>}
            {b.activated_at && b.status !== 'archived' && <>
              <Button look="plain" onClick={() => setAsking('renew')}>Renew subscription</Button>
              <Button look="plain" disabled={!b.support_access_enabled} onClick={() => setAsking('support')}>Open for support</Button>
              {!b.support_access_enabled && <p className="text-soft">The owner has not allowed support access.</p>}
            </>}
            {b.status !== 'archived' && <div className="flex flex-wrap gap-3 sm:ml-auto"><Button look="quiet" onClick={() => setAsking('archive')}>Archive</Button>{b.status === 'active' && <Button look="alarm" onClick={() => setAsking('suspend')}>Suspend</Button>}</div>}
          </div>
        </header>
        {settingUp && <Notice tone="warn" action={<Link to={`/businesses/${b.id}/setup${missing.length ? '' : '/review'}`} className={buttonLook()}>{missing.length ? 'Continue set-up' : 'Review and activate'}</Link>}>{b.created_via === 'sign_up' && 'This business asked to join on the sign-up page. '}{missing.length ? `Not open yet. Still to do: ${missing.join(' ')}` : 'Everything is filled in. It opens once it is activated.'}</Notice>}
        {b.status === 'suspended' && <Notice tone="bad">Suspended {b.suspended_at && <>on <When at={b.suspended_at} /></>}: {b.suspension_reason}</Notice>}
        {b.status === 'archived' && <Notice>Archived {b.archived_at && <>on <When at={b.archived_at} /></>}. Its records are kept. Nobody can sign in to it.</Notice>}
        {b.status === 'active' && NOTES[b.state] && <Notice tone="bad" action={b.state !== 'not_started' && <Button look="plain" onClick={() => setAsking('renew')}>Renew</Button>}>{NOTES[b.state]}</Notice>}
        {problem && <Notice tone="bad">{problem}</Notice>}
        <div role="tablist" aria-label="About this business" className={tabLook.strip}>{TABS.map(([key, name]) => (
          <button key={key} type="button" role="tab" id={`tab-${key}`} aria-controls="tab-panel" aria-selected={tab === key} onClick={() => setParams(key === 'details' ? {} : { tab: key }, { replace: true })} className={tabLook.tab(tab === key)}>{name}</button>
        ))}</div>
        <div role="tabpanel" id="tab-panel" aria-labelledby={`tab-${tab}`}>
          {tab === 'details' && <Details b={b} ask={setAsking} />}
          {tab === 'modules' && <Modules key={b.modules.filter((m) => m.chosen).map((m) => m.key).join()} b={b} />}
          {tab === 'users' && <People b={b} />}
          {tab === 'history' && <History b={b} />}
        </div>
      </div>
      <Ask b={b} asking={asking} onClose={() => setAsking(null)} />
    </>
  )
}

const USAGE_ICONS = { users: 'users', products: 'package', customers: 'user', storage_mb: 'layers' } as const

function Details({ b, ask }: { b: Detail; ask: (what: Asking) => void }) {
  const s = b.subscription
  const groups: [string, string, Fact[], Asking][] = [
    ['user', 'Contact', [['Owner', b.owner_name], ['Mobile', b.mobile], ['Email', b.email], ['Address', `${b.address}, ${b.district}`], ['State and PIN', `${b.region} ${b.pin_code}`]], 'profile'],
    ['store', 'Business', [['Business code', b.business_code], ['Tenant ID', b.public_code], ['Industry', b.industry?.name ?? 'Not chosen'], ['GST', b.gstin ?? 'Not registered'], ['Currency', b.currency], ['Time zone', b.timezone.replace(/_/g, ' ')], ['Registered', <When key="r" at={b.created_at} />]], 'profile'],
    ['wallet', 'Subscription', s ? [['Plan', s.plan.name], ['First day', s.starts_on ? <When key="f" at={s.starts_on} /> : 'The day of activation'], ['Trial', s.trial_ends_on ? <>until <When at={s.trial_ends_on} /></> : s.trial_days ? `${s.trial_days} days` : 'None'], ['Last day', s.ends_on ? <When key="l" at={s.ends_on} /> : s.trial_days ? 'When the trial ends' : 'No end']] : [['Plan', 'Not chosen']], 'subscription'],
  ]
  return (
    <div className="space-y-5">
      <section aria-label="In use">
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">{LIMITS.map(([key, name]) => {
          const { used, limit } = b.usage[key]
          const full = limit !== null && used >= limit
          return (
            <div key={key} className="card p-4">
              <div className="flex items-center gap-3 max-sm:flex-col max-sm:items-start max-sm:gap-2"><Chip icon={USAGE_ICONS[key]} tone={full ? 'bad' : 'info'} />
                <div className="min-w-0"><p className="text-soft">{name}</p><p className="figures leading-tight"><span className="text-2xl font-bold text-heading">{used}</span> <span className="text-soft">{limit === null ? 'no limit' : `of ${limit}`}</span></p></div></div>
              {limit !== null && <div aria-hidden className="mt-3 h-2 overflow-hidden rounded-[4px] bg-carbon-wash"><div className={`h-full rounded-[4px] ${full ? 'bg-bad' : 'bg-carbon'}`} style={{ width: `${Math.min(100, (used / limit) * 100)}%` }} /></div>}
            </div>
          )
        })}</div>
      </section>
      <div className="grid items-start gap-5 md:grid-cols-2 xl:grid-cols-3">{groups.map(([icon, name, rows, edit]) => (
        <FactCard key={name} icon={icon} name={name} rows={rows} action={b.status !== 'archived' && <button type="button" className={changeLook} aria-label={`Edit ${name.toLowerCase()}`} onClick={() => ask(edit)}>Edit</button>} />
      ))}</div>
    </div>
  )
}

function Modules({ b }: { b: Detail }) {
  const saved = chosenOf(b.modules)
  const [on, setOn] = useState(saved)
  const save = useAct(() => api.put(`/businesses/${b.id}/modules`, { modules: [...on] }), 'Modules changed')
  const removed = b.modules.filter((m) => saved.has(m.key) && !on.has(m.key))
  const changed = removed.length + [...on].filter((k) => !saved.has(k)).length
  return (
    <div className="space-y-4">
      {save.error && <Notice tone="bad">{problemOf(save.error)}</Notice>}
      <ModulePicker saved modules={b.modules} on={on} onChange={setOn} unregistered={b.gst_status === 'unregistered'} />
      {changed > 0 && (
        <SaveBar>
          <p className="min-w-0 flex-[1_1_16rem] self-center px-1">{removed.length > 0 ? `The business loses ${new Intl.ListFormat('en').format(removed.map((m) => m.name))} at once. Its records are kept, and come back if you switch it on again.` : `${changed} ${changed === 1 ? 'change' : 'changes'} not saved yet.`}</p>
          <Button look="plain" onClick={() => setOn(saved)}>Undo</Button><Button busy={save.isPending} onClick={() => save.mutate()}>Save modules</Button>
        </SaveBar>
      )}
    </div>
  )
}

function History({ b }: { b: Detail }) {
  return (
    <div className="space-y-6">
      {b.periods.length > 0 && <section><h2 className="mb-3 text-xl">Subscriptions</h2>
        <DataList label="Subscriptions" rows={b.periods.map((p, id) => ({ ...p, id }))} extra={[
          { key: 'plan', label: 'Plan', render: (p) => <>{p.plan} {p.is_current && <Tag tone="good">Current</Tag>}</> },
          ...([['starts_on', 'First day'], ['trial_ends_on', 'Trial until'], ['ends_on', 'Last day']] as const).map(([key, label]) => ({ key, label, render: (p: Detail['periods'][number]) => (p[key] ? <When at={p[key]} /> : '–') })),
        ]} />
      </section>}
      <section><h2 className="mb-3 text-xl">What was done</h2><Log businessId={b.id} /></section>
    </div>
  )
}

const TITLES: Record<Asking, string> = { suspend: 'Suspend this business', support: 'Open for support', archive: 'Archive this business', profile: 'Edit business', subscription: 'Edit subscription', renew: 'Renew subscription' }

function Ask({ b, asking, onClose }: { b: Detail; asking: Asking | null; onClose: () => void }) {
  const toast = useToast()
  return (
    <Dialog open={asking !== null} onClose={onClose} title={asking ? TITLES[asking] : ''} wide={asking === 'profile' || asking === 'subscription' || asking === 'renew'}>
      {asking === 'profile' && <ProfileForm business={b} saveLabel="Save" onSaved={(_, logoProblem) => { toast.show(logoProblem ? `Saved, but not the logo. ${logoProblem}` : 'Business saved', logoProblem ? 'bad' : 'good'); onClose() }} />}
      {(asking === 'subscription' || asking === 'renew') && <>
        {asking === 'renew' && <p className="mb-4">This starts a new period and keeps the present one as history.</p>}
        <SubscriptionForm business={b} renewing={asking === 'renew'} saveLabel={asking === 'renew' ? 'Renew' : 'Save'} onSaved={onClose} />
      </>}
      {(asking === 'suspend' || asking === 'support' || asking === 'archive') && <AskForm key={asking} b={b} asking={asking} onClose={onClose} />}
    </Dialog>
  )
}

function AskForm({ b, asking, onClose }: { b: Detail; asking: 'suspend' | 'support' | 'archive'; onClose: () => void }) {
  const go = useNavigate()
  const [reason, setReason] = useState('')
  const [missing, setMissing] = useState<string>()
  const act = useAct(async () => {
    if (asking === 'suspend') return api.post(`/businesses/${b.id}/suspend`, { reason })
    if (asking === 'archive') return api.post(`/businesses/${b.id}/archive`)
    const { data } = await api.post('/support-sessions', { business_id: b.id, reason })
    void go(`/support/${data.data.id}`)
  }, { suspend: 'Business suspended', support: 'Support session opened', archive: 'Business archived' }[asking], onClose)

  const submit = () => {
    const least = { suspend: 5, support: 10, archive: 0 }[asking]
    if (reason.trim().length < least) return setMissing(`Write a reason of at least ${least} characters`)
    setMissing(undefined)
    act.mutate()
  }
  return (
    <form noValidate className="space-y-4" onSubmit={(e) => { e.preventDefault(); submit() }}>
      {act.error && <Notice tone="bad">{problemOf(act.error)}</Notice>}
      {asking === 'suspend' && <p>Everyone in {b.business_name} is shut out at once. Nothing is deleted, and you can activate it again.</p>}
      {asking === 'archive' && <p>For a business that has left. Everyone in {b.business_name} is shut out at once. Nothing is deleted, and you can restore it.</p>}
      {asking === 'support' && <p>You can look, not change, for 60 minutes. The owner sees your reason in their activity.</p>}
      {asking !== 'archive' && <Field label="Reason" error={missing}>{(p) => <textarea {...p} rows={3} maxLength={500} className="control" value={reason} onChange={(e) => setReason(e.target.value)} />}</Field>}
      <Button type="submit" look={asking === 'support' ? 'primary' : 'danger'} busy={act.isPending}>{{ suspend: 'Suspend', support: 'Open for support', archive: 'Archive' }[asking]}</Button>
    </form>
  )
}
