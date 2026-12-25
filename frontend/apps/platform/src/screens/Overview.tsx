import { PageTitle, Panel, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { read } from '../api'
import { Loaded, STATE, STATE_INK, type State, Table, When } from './parts'

interface Data { states: { state: State; total: number }[]; total: number; ending_soon: { days: number; total: number }; sign_ups: { date: string; total: number }[]; industries: { key: string; name: string; total: number }[] }

export function Overview() {
  const overview = useQuery({ queryKey: ['overview'], queryFn: () => read<Data>('/overview') })
  return (
    <>
      <PageTitle about="Every business on the platform, and how each one stands today.">Overview</PageTitle>
      <Loaded query={overview}>{(d) => (
        <div className="space-y-6">
          <Ledger d={d} />
          <div className="grid gap-6 lg:grid-cols-[3fr_2fr]">
            <SignUps days={d.sign_ups} />
            <Industries list={d.industries} />
          </div>
        </div>
      )}</Loaded>
    </>
  )
}

/** The top sheet of the bill book: the count in carbon ink, and underneath it, where every business stands. */
function Ledger({ d }: { d: Data }) {
  const states = d.states.filter((s) => s.total > 0)
  return (
    <div className="bill">
      <section className="bill-sheet rounded-[3px] p-5 sm:p-7" aria-label="Businesses by state">
        <dl className="flex flex-wrap items-end justify-between gap-x-10 gap-y-5">
          <Figure name="Businesses" value={d.total} to="/businesses" big />
          <Figure name={`Ending within ${d.ending_soon.days} days`} value={d.ending_soon.total} to="/businesses?state=ending_soon" />
        </dl>
        {states.length > 0 && (
          <>
            <div role="img" aria-label={states.map((s) => `${STATE[s.state]}: ${s.total}`).join(', ')} className="mt-6 flex h-3 overflow-hidden rounded-[2px] bg-carbon-wash">
              {states.map((s) => <div key={s.state} className="h-full border-r-2 border-white last:border-0" style={{ width: `${(s.total / d.total) * 100}%`, background: STATE_INK[s.state] }} />)}
            </div>
            <ul className="mt-4 flex flex-wrap gap-x-7 gap-y-2">
              {states.map((s) => (
                <li key={s.state} className="flex items-center gap-2">
                  <span aria-hidden className="size-2.5 rounded-[2px]" style={{ background: STATE_INK[s.state] }} />
                  <Link to={`/businesses?state=${s.state}`} className="text-ink underline decoration-carbon/40 underline-offset-4 hover:decoration-carbon">{STATE[s.state]}</Link>
                  <span className="figures font-semibold text-carbon">{s.total}</span>
                </li>
              ))}
            </ul>
          </>
        )}
      </section>
    </div>
  )
}

const Figure = ({ name, value, to, big }: { name: string; value: number; to: string; big?: boolean }) => (
  <div className="flex flex-col-reverse">
    <dt className="mt-1"><Link to={to} className="text-ink underline decoration-carbon/40 underline-offset-4 hover:decoration-carbon">{name}</Link></dt>
    <dd className={`figures font-bold leading-none text-carbon [font-stretch:78%] ${big ? 'text-6xl sm:text-7xl' : 'text-4xl sm:text-5xl'}`}>{value}</dd>
  </div>
)

function SignUps({ days }: { days: Data['sign_ups'] }) {
  const { date } = useLanguage()
  const [over, setOver] = useState<number | null>(null)
  const [asTable, setAsTable] = useState(false)
  const most = Math.max(...days.map((d) => d.total))
  const total = days.reduce((sum, d) => sum + d.total, 0)
  const shown = over ?? (most ? days.findIndex((d) => d.total === most) : null)
  const lines = [0.25, 0.5, 0.75]
  return (
    <Panel className="border border-rule">
      <div className="flex flex-wrap items-baseline justify-between gap-3">
        <h2 className="text-xl">New businesses, last 30 days: <span className="figures text-carbon">{total}</span></h2>
        <button type="button" className="py-2 text-carbon underline decoration-carbon/40 underline-offset-4 hover:decoration-carbon" onClick={() => setAsTable(!asTable)}>{asTable ? 'Show as chart' : 'Show as table'}</button>
      </div>
      {asTable ? <div className="mt-4"><Table label="New businesses by day" head={['Day', 'New businesses']}>{days.filter((d) => d.total).map((d) => <tr key={d.date}><td><When at={d.date} /></td><td className="figures">{d.total}</td></tr>)}</Table></div> : (
        <>
          <p className="figures mt-2 h-6 text-soft" aria-live="polite">{shown === null ? 'No sign-ups yet. New registrations will show here day by day.' : `${date(days[shown]!.date)}: ${days[shown]!.total}${over === null ? ' (the most in a day)' : ''}`}</p>
          <div role="img" aria-label={`${total} new businesses in 30 days, at most ${most} in one day`} className="relative mt-3 h-44 border-b border-rule" onMouseLeave={() => setOver(null)}>
            {lines.map((l) => <div key={l} aria-hidden className="absolute inset-x-0 border-t border-dashed border-rule/80" style={{ bottom: `${l * 100}%` }} />)}
            <div className="relative flex h-full">
              {days.map((d, i) => (
                <div key={d.date} className="flex h-full flex-1 items-end px-px" onMouseEnter={() => setOver(i)} onClick={() => setOver(i)}>
                  <div className={`mx-auto w-full max-w-4 rounded-t-[3px] transition-colors ${over === i ? 'bg-carbon-deep' : shown === i ? 'bg-carbon' : 'bg-carbon/70'}`} style={{ height: d.total ? `${(d.total / most) * 100}%` : 0 }} />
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
    <Panel className="border border-rule">
      <h2 className="text-xl">Businesses in each industry</h2>
      {list.length === 0 ? <p className="mt-3 text-soft">No businesses yet. Industries appear here once the first business registers.</p> : (
        <ol className="mt-4 space-y-3.5">{list.map((i) => (
          <li key={i.key}>
            <div className="flex justify-between gap-3"><span>{i.name}</span><span className="figures font-semibold text-carbon">{i.total}</span></div>
            <div aria-hidden className="mt-1.5 h-2 rounded-[2px] bg-carbon-wash"><div className="h-full rounded-[2px] bg-carbon" style={{ width: `${(i.total / most) * 100}%` }} /></div>
          </li>
        ))}</ol>
      )}
    </Panel>
  )
}
