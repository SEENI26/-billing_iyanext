import { PageTitle, Panel, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { read } from '../api'
import { Loaded, STATE, type State, Table, When } from './parts'

interface Data { states: { state: State; total: number }[]; total: number; ending_soon: { days: number; total: number }; sign_ups: { date: string; total: number }[]; industries: { key: string; name: string; total: number }[] }

export function Overview() {
  const overview = useQuery({ queryKey: ['overview'], queryFn: () => read<Data>('/overview') })
  return (
    <>
      <PageTitle>Overview</PageTitle>
      <Loaded query={overview}>{(d) => (
        <div className="space-y-6">
          <dl className="flex flex-wrap gap-x-12 gap-y-4">
            <Figure name="Businesses" value={d.total} to="/businesses" />
            {d.states.filter((s) => s.total > 0).map((s) => <Figure key={s.state} name={STATE[s.state]} value={s.total} to={`/businesses?state=${s.state}`} />)}
            <Figure name={`Ending within ${d.ending_soon.days} days`} value={d.ending_soon.total} to="/businesses?state=ending_soon" />
          </dl>
          <div className="grid gap-6 lg:grid-cols-[3fr_2fr]">
            <SignUps days={d.sign_ups} />
            <Panel>
              <h2 className="mb-4 text-xl">Businesses in each industry</h2>
              {d.industries.length === 0 ? <p className="text-soft">No businesses yet.</p> : <ul className="space-y-3">{d.industries.map((i) => (
                <li key={i.key}><div className="flex justify-between gap-3"><span>{i.name}</span><span className="figures font-semibold">{i.total}</span></div>
                  <div aria-hidden className="mt-1 h-2 rounded-r-[4px] bg-carbon" style={{ width: `${(i.total / d.industries[0]!.total) * 100}%` }} /></li>
              ))}</ul>}
            </Panel>
          </div>
        </div>
      )}</Loaded>
    </>
  )
}

const Figure = ({ name, value, to }: { name: string; value: number; to: string }) => (
  <div className="flex flex-col-reverse"><dt><Link to={to} className="text-carbon underline underline-offset-4">{name}</Link></dt><dd className="text-4xl font-bold [font-stretch:80%]">{value}</dd></div>
)

function SignUps({ days }: { days: Data['sign_ups'] }) {
  const { date } = useLanguage()
  const [over, setOver] = useState<number | null>(null)
  const [asTable, setAsTable] = useState(false)
  const most = Math.max(...days.map((d) => d.total))
  const total = days.reduce((sum, d) => sum + d.total, 0)
  const shown = over ?? (most ? days.findIndex((d) => d.total === most) : null)
  return (
    <Panel>
      <div className="flex flex-wrap items-baseline justify-between gap-3">
        <h2 className="text-xl">New businesses, last 30 days: {total}</h2>
        <button type="button" className="py-2 text-carbon underline underline-offset-4" onClick={() => setAsTable(!asTable)}>{asTable ? 'Show as chart' : 'Show as table'}</button>
      </div>
      {asTable ? <Table label="New businesses by day" head={['Day', 'New businesses']}>{days.filter((d) => d.total).map((d) => <tr key={d.date}><td><When at={d.date} /></td><td className="figures">{d.total}</td></tr>)}</Table> : (
        <>
          <p className="figures mt-2 h-6 text-soft" aria-live="polite">{shown === null ? 'No sign-ups yet' : `${date(days[shown]!.date)}: ${days[shown]!.total}${over === null ? ' (the most in a day)' : ''}`}</p>
          <div role="img" aria-label={`${total} new businesses in 30 days, at most ${most} in one day`} className="mt-2 flex h-44 border-b border-soft" onMouseLeave={() => setOver(null)}>
            {days.map((d, i) => (
              <div key={d.date} className="flex h-full flex-1 items-end px-px" onMouseEnter={() => setOver(i)} onClick={() => setOver(i)}>
                <div className={`mx-auto w-full max-w-4 rounded-t-[4px] ${over === i ? 'bg-carbon-deep' : 'bg-carbon'}`} style={{ height: d.total ? `${(d.total / most) * 100}%` : 0 }} />
              </div>
            ))}
          </div>
          <div className="figures mt-1 flex justify-between text-soft"><When at={days[0]!.date} /><When at={days.at(-1)!.date} /></div>
        </>
      )}
    </Panel>
  )
}
