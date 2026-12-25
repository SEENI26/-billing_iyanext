import { Avatar, Button, buttonLook, DataList, Field, type PageMeta, PageTitle, Pager } from '@iyanext/ui'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { api, read } from '../api'
import { Loaded, Nothing, STATE, type State, StateTag, Under, When } from './parts'

interface Row { id: number; business_code: string; public_code: string; business_name: string; owner_name: string; mobile: string; email: string; district: string; state: State; ends_on: string | null; created_at: string; industry: string | null; plan: string | null; users_count: number; modules_count: number }

export function Businesses() {
  const [params, setParams] = useSearchParams()
  const [q, setQ] = useState(params.get('q') ?? '')
  const set = (name: string, value: string) => setParams((old) => { const next = new URLSearchParams(old); if (value) next.set(name, value); else next.delete(name); if (name !== 'page') next.delete('page'); return next }, { replace: true })
  useEffect(() => { const wait = setTimeout(() => { if (q !== (params.get('q') ?? '')) set('q', q) }, 300); return () => clearTimeout(wait) })

  const [more, setMore] = useState(false)
  const filters = Object.fromEntries(params)
  const used = ['state', 'industry_id', 'plan_id'].filter((name) => params.get(name)).length
  const list = useQuery({ queryKey: ['businesses', filters], placeholderData: keepPreviousData, queryFn: () => api.get<{ data: Row[]; meta: PageMeta }>('/businesses', { params: filters }).then((r) => r.data) })
  const industries = useQuery({ queryKey: ['industries'], queryFn: () => read<{ id: number; name: string }[]>('/industries') })
  const plans = useQuery({ queryKey: ['plans'], queryFn: () => read<{ id: number; name: string }[]>('/plans') })
  const pick = (label: string, name: string, options: [string, string][]) => (
    <Field label={label} className={more ? '' : 'max-sm:hidden'}>{(p) => <select {...p} className="control" value={params.get(name) ?? ''} onChange={(e) => set(name, e.target.value)}><option value="">All</option>{options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>}</Field>
  )
  return (
    <>
      <PageTitle action={<Link to="/businesses/new" className={buttonLook()}>New business</Link>}>Businesses</PageTitle>
      <div className="card mb-5 grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <Field label="Search">{(p) => <input {...p} type="search" className="control" placeholder="Name, mobile, email, GSTIN or ID" value={q} onChange={(e) => setQ(e.target.value)} />}</Field>
        {pick('Status', 'state', [...Object.entries(STATE), ['ending_soon', 'Ending soon']])}
        {pick('Industry', 'industry_id', (industries.data ?? []).map((i) => [String(i.id), i.name]))}
        {pick('Plan', 'plan_id', (plans.data ?? []).map((i) => [String(i.id), i.name]))}
        <Button look="plain" className="sm:hidden" aria-expanded={more} onClick={() => setMore(!more)}>{more ? 'Fewer filters' : `More filters${used ? ` (${used} in use)` : ''}`}</Button>
      </div>
      <Loaded query={list}>{({ data, meta }) => data.length === 0 ? <Nothing>No business matches.</Nothing> : (
        <>
          <DataList label="Businesses" rows={data} href={(b) => `/businesses/${b.id}`} lead={(b) => <Avatar name={b.business_name} />} extra={[
            { key: 'name', label: 'Business', render: (b) => <>{b.business_name}<Under>{b.owner_name}, {b.district}</Under></> },
            { key: 'state', label: 'Status', render: (b) => <StateTag state={b.state} /> },
            { key: 'code', label: 'Tenant ID', render: (b) => <span className="figures">{b.business_code}</span> },
            { key: 'industry', label: 'Industry', render: (b) => b.industry ?? 'Not chosen' },
            { key: 'plan', label: 'Plan', render: (b) => <>{b.plan ?? 'None'}<span className="whitespace-nowrap text-soft max-md:ml-1.5 md:block">{b.ends_on ? <>ends <When at={b.ends_on} /></> : 'no end'}</span></> },
            { key: 'users', label: 'Users', numeric: true, render: (b) => b.users_count },
            { key: 'modules', label: 'Modules', numeric: true, render: (b) => b.modules_count },
            { key: 'since', label: 'Registered', render: (b) => <When at={b.created_at} /> },
          ]} />
          <Pager meta={meta} onPage={(page) => set('page', String(page))} />
        </>
      )}</Loaded>
    </>
  )
}
