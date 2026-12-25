import { buttonLook, Chip, DataList, Notice, PageTitle, Panel, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { type ComponentProps, useState } from 'react'
import { Link } from 'react-router'
import { read } from '../api'
import { changeLook, FAMILIES, Loaded, STATE, type State, When } from './parts'

interface Data { states: { state: State; total: number }[]; total: number; ending_soon: { days: number; total: number }; sign_ups: { date: string; total: number }[]; industries: { key: string; name: string; total: number }[] }

const sum = (list: { total: number }[]) => list.reduce((all, one) => all + one.total, 0)

export function Overview() {
  const overview = useQuery({ queryKey: ['overview'], queryFn: () => read<Data>('/overview') })
  return (
    <>
      <PageTitle about="Every business on the platform, and how each one stands today." action={<Link to="/businesses/new" className={buttonLook()}>New business</Link>}>Overview</PageTitle>
      <Loaded query={overview}>{(d) => {
        const families = FAMILIES.map((f) => ({ ...f, states: d.states.filter((s) => s.total > 0 && f.states.includes(s.state)) })).map((f) => ({ ...f, total: sum(f.states) }))
        const waiting = d.states.find((s) => s.state === 'pending')?.total ?? 0
        const shut = families[2]!.total
        return (
          <div className="space-y-5">
            {waiting > 0 && <Notice tone="warn" action={<Link to="/businesses?state=pending" className={buttonLook('plain')}>See who is waiting</Link>}><span className="figures font-semibold">{waiting}</span> {waiting === 1 ? 'business is' : 'businesses are'} waiting for you to activate {waiting === 1 ? 'it' : 'them'}.</Notice>}
            <section aria-label="At a glance" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
              <Count icon="store" name="Businesses" value={d.total} to="/businesses" />
              <Count icon="sparkles" tone="good" name="New in the last 30 days" value={sum(d.sign_ups)} />
              <Count icon="history" tone="warn" name={`Ending within ${d.ending_soon.days} days`} value={d.ending_soon.total} to="/businesses?state=ending_soon" />
              <Count icon="ban" tone={shut ? 'bad' : 'good'} name="Cannot sign in now" value={shut} />
            </section>
            {d.total > 0 && <Standing families={families.filter((f) => f.total > 0)} total={d.total} />}
            <div className="grid grid-cols-[minmax(0,1fr)] items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
              <SignUps days={d.sign_ups} />
              <Industries list={d.industries} />
            </div>
          </div>
        )
      }}</Loaded>
    </>
  )
}

/** One figure. With `to` the whole card leads to its list, though only its name is read out as the link. */
const Count = ({ icon, tone, name, value, to }: { icon: string; tone?: NonNullable<ComponentProps<typeof Chip>['tone']>; name: string; value: number; to?: string }) => (
  <div className={`card relative flex items-center gap-3.5 p-4 max-sm:flex-col max-sm:items-start max-sm:gap-2.5 ${to ? 'transition hover:-translate-y-0.5 hover:border-carbon/50 hover:shadow-lift' : ''}`}>
    <Chip icon={icon} {...(tone ? { tone } : {})} />
    <div className="flex min-w-0 flex-col">
      <p className="leading-snug text-soft">{to ? <Link to={to} className="after:absolute after:inset-0 after:rounded-card">{name}</Link> : name}</p>
      <p className="figures text-3xl font-bold leading-tight text-heading [font-stretch:85%]">{value}</p>
    </div>
  </div>
)

type Family = Omit<(typeof FAMILIES)[number], 'states'> & { states: Data['states']; total: number }

/** Where every business stands: the four that matter as one bar, and under each the states it is made of. */
function Standing({ families, total }: { families: Family[]; total: number }) {
  return (
    <section aria-label="Businesses by state" className="card p-4 sm:p-6">
      <h2 className="text-xl">How they stand</h2>
      <div role="img" aria-label={families.map((f) => `${f.name}: ${f.total}`).join(', ')} className="mt-4 flex h-3.5 gap-0.5 overflow-hidden rounded-[4px]">
        {families.map((f) => <div key={f.name} title={`${f.name}: ${f.total}`} className="h-full min-w-1.5" style={{ width: `${(f.total / total) * 100}%`, background: f.ink }} />)}
      </div>
      <div className="mt-5 grid gap-x-8 gap-y-5 sm:grid-cols-2 lg:grid-cols-4">{families.map((f) => (
        <div key={f.name}>
          <h3 className="flex items-center gap-2 text-base"><span aria-hidden className="size-3 shrink-0 rounded-[4px]" style={{ background: f.ink }} />{f.name}<span className="figures ml-auto">{f.total}</span></h3>
          <ul className="mt-1 border-t border-rule">{f.states.map((s) => <li key={s.state} className="flex items-center justify-between gap-3"><Link to={`/businesses?state=${s.state}`} className={changeLook}>{STATE[s.state]}</Link><span className="figures text-soft">{s.total}</span></li>)}</ul>
        </div>
      ))}</div>
    </section>
  )
}

function SignUps({ days }: { days: Data['sign_ups'] }) {
  const { date } = useLanguage()
  const [over, setOver] = useState<number | null>(null)
  const [asTable, setAsTable] = useState(false)
  const most = Math.max(...days.map((d) => d.total))
  const total = sum(days)
  const shown = over ?? Math.max(0, days.findIndex((d) => d.total === most))
  const lines = [0.25, 0.5, 0.75]
  return (
    <Panel>
      <div className="flex flex-wrap items-center justify-between gap-x-4">
        <h2 className="text-xl">New businesses, last 30 days</h2>
        {total > 0 && <button type="button" className={changeLook} onClick={() => setAsTable(!asTable)}>{asTable ? 'Show as chart' : 'Show as table'}</button>}
      </div>
      {total === 0 ? <p className="mt-2 text-soft">None yet. New businesses will show here day by day.</p> : asTable ? <div className="mt-3"><DataList label="New businesses by day" rows={days.filter((d) => d.total).map((d) => ({ ...d, id: d.date }))} extra={[{ key: 'day', label: 'Day', render: (d) => <When at={d.date} /> }, { key: 'total', label: 'New businesses', numeric: true, render: (d) => d.total }]} /></div> : (
        <>
          <p className="figures mt-2 h-6 text-soft" aria-live="polite">{`${date(days[shown]!.date)}: ${days[shown]!.total}${over === null ? ' (the most in a day)' : ''}`}</p>
          <div role="img" aria-label={`${total} new businesses in 30 days, at most ${most} in one day`} className="relative mt-3 h-44 border-b border-rule" onMouseLeave={() => setOver(null)}>
            {lines.map((l) => <div key={l} aria-hidden className="absolute inset-x-0 border-t border-dashed border-rule/80" style={{ bottom: `${l * 100}%` }} />)}
            <div className="relative flex h-full">
              {days.map((d, i) => (
                <div key={d.date} className="flex h-full flex-1 items-end px-px" onMouseEnter={() => setOver(i)} onClick={() => setOver(i)}>
                  <div className={`mx-auto w-full max-w-4 rounded-t-[4px] transition-colors ${over === i ? 'bg-carbon-deep' : shown === i ? 'bg-carbon' : 'bg-carbon/55'}`} style={{ height: d.total ? `${(d.total / most) * 100}%` : 0 }} />
                </div>
              ))}
            </div>
          </div>
          <div className="figures mt-1.5 flex justify-between text-[0.9rem] text-soft"><When at={days[0]!.date} /><When at={days.at(-1)!.date} /></div>
        </>
      )}
    </Panel>
  )
}

function Industries({ list }: { list: Data['industries'] }) {
  const most = list[0]?.total ?? 1
  return (
    <Panel>
      <h2 className="text-xl">Businesses in each industry</h2>
      {list.length === 0 ? <p className="mt-3 text-soft">No businesses yet. Industries appear here with the first one.</p> : (
        <ol className="mt-4 space-y-3.5">{list.map((i) => (
          <li key={i.key}>
            <div className="flex justify-between gap-3"><span>{i.name}</span><span className="figures font-semibold">{i.total}</span></div>
            <div aria-hidden className="mt-1.5 h-2 overflow-hidden rounded-[4px] bg-carbon-wash"><div className="h-full rounded-[4px] bg-carbon" style={{ width: `${(i.total / most) * 100}%` }} /></div>
          </li>
        ))}</ol>
      )}
    </Panel>
  )
}
