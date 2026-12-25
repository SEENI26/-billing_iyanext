import { buttonLook, Field, type PageMeta, PageTitle, Pager } from '@iyanext/ui'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { api, read } from '../api'
import { Loaded, STATE, type State, StateTag, Table, When } from './parts'

interface Row { id: number; business_code: string; public_code: string; business_name: string; owner_name: string; mobile: string; email: string; district: string; state: State; ends_on: string | null; created_at: string; industry: string | null; plan: string | null; users_count: number; modules_count: number }

export function Businesses() {
  const [params, setParams] = useSearchParams()
  const [q, setQ] = useState(params.get('q') ?? '')
  const set = (name: string, value: string) => setParams((old) => { const next = new URLSearchParams(old); if (value) next.set(name, value); else next.delete(name); if (name !== 'page') next.delete('page'); return next }, { replace: true })
  useEffect(() => { const wait = setTimeout(() => { if (q !== (params.get('q') ?? '')) set('q', q) }, 300); return () => clearTimeout(wait) })

  const filters = Object.fromEntries(params)
  const list = useQuery({ queryKey: ['businesses', filters], placeholderData: keepPreviousData, queryFn: () => api.get<{ data: Row[]; meta: PageMeta }>('/businesses', { params: filters }).then((r) => r.data) })
  const industries = useQuery({ queryKey: ['industries'], queryFn: () => read<{ id: number; name: string }[]>('/industries') })
  const plans = useQuery({ queryKey: ['plans'], queryFn: () => read<{ id: number; name: string }[]>('/plans') })
  const pick = (label: string, name: string, options: [string, string][]) => (
    <Field label={label}>{(p) => <select {...p} className="control" value={params.get(name) ?? ''} onChange={(e) => set(name, e.target.value)}><option value="">All</option>{options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>}</Field>
  )
  return (
    <>
      <PageTitle action={<Link to="/businesses/new" className={buttonLook()}>New business</Link>}>Businesses</PageTitle>
      <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Field label="Search">{(p) => <input {...p} type="search" className="control" placeholder="Name, mobile, email, GSTIN or ID" value={q} onChange={(e) => setQ(e.target.value)} />}</Field>
        {pick('Status', 'state', [...Object.entries(STATE), ['ending_soon', 'Ending soon']])}
        {pick('Industry', 'industry_id', (industries.data ?? []).map((i) => [String(i.id), i.name]))}
        {pick('Plan', 'plan_id', (plans.data ?? []).map((i) => [String(i.id), i.name]))}
      </div>
      <Loaded query={list}>{({ data, meta }) => data.length === 0 ? <p className="py-6 text-soft">No business matches.</p> : (
        <>
          <Table label="Businesses" head={['Business', 'Tenant ID', 'Industry', 'Plan', 'Ends', 'Users', 'Modules', 'Registered', 'Status']}>
            {data.map((b) => (
              <tr key={b.id}>
                <td className="min-w-52"><Link to={`/businesses/${b.id}`} className="font-semibold text-carbon underline underline-offset-4">{b.business_name}</Link><p className="text-soft">{b.owner_name}, {b.district}</p></td>
                <td className="figures">{b.business_code}</td><td>{b.industry ?? 'Not chosen'}</td><td>{b.plan ?? 'None'}</td><td>{b.ends_on ? <When at={b.ends_on} /> : 'No end'}</td>
                <td className="figures">{b.users_count}</td><td className="figures">{b.modules_count}</td><td><When at={b.created_at} /></td><td><StateTag state={b.state} /></td>
              </tr>
            ))}
          </Table>
          <Pager meta={meta} onPage={(page) => set('page', String(page))} />
        </>
      )}</Loaded>
    </>
  )
}
