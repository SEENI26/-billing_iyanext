import { Avatar, Button, DataList, Notice, PageTitle, tabLook, Tag } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { api, read, useAct } from '../api'
import { readable } from './AuditLog'
import { changeLook, Loaded, Nothing, When } from './parts'

interface Session { id: number; reason: string; expires_at: string; ended_at: string | null; created_at: string; is_open: boolean; business: { id: number; business_name: string }; views: string[] }

const useSessions = () => useQuery({ queryKey: ['support'], queryFn: () => read<Session[]>('/support-sessions') })

export function Support() {
  return (
    <>
      <PageTitle about="To start, open a business and choose Open for support. The owner must have allowed it.">Support access</PageTitle>
      <Loaded query={useSessions()}>{(list) => list.length === 0 ? <Nothing>You have not opened any business for support.</Nothing> : (
        <DataList label="Support sessions" rows={list} lead={(s) => <Avatar name={s.business.business_name} />} extra={[
          { key: 'name', label: 'Business', render: (s) => s.business.business_name },
          { key: 'reason', label: 'Reason', render: (s) => <span className="inline-block max-w-md break-words">{s.reason}</span> },
          { key: 'when', label: 'Started', render: (s) => <When at={s.created_at} time /> },
          { key: 'do', label: '', numeric: true, render: (s) => (s.is_open ? <Link className={changeLook} to={`/support/${s.id}`}>Continue</Link> : <Tag>Ended</Tag>) },
        ]} />
      )}</Loaded>
    </>
  )
}

export function SupportSession() {
  const { id } = useParams()
  return <Loaded query={useSessions()}>{(list) => { const session = list.find((s) => String(s.id) === id); return session ? <Session session={session} /> : <Notice tone="bad">There is no such session.</Notice> }}</Loaded>
}

function Session({ session }: { session: Session }) {
  const [view, setView] = useState(session.views[0]!)
  const content = useQuery({ queryKey: ['support', session.id, view], queryFn: () => read<unknown>(`/support-sessions/${session.id}/${view}`), enabled: session.is_open })
  const end = useAct(() => api.delete(`/support-sessions/${session.id}`), 'Support session ended')
  return (
    <>
      <PageTitle about={session.reason} action={session.is_open && <Button look="danger" busy={end.isPending} onClick={() => end.mutate()}>End session</Button>}>{session.business.business_name}</PageTitle>
      {!session.is_open ? <Notice>This session has ended.</Notice> : (
        <>
          <Notice tone="warn">You are looking at this business’s own settings. You cannot change anything. This ends at <When at={session.expires_at} time />.</Notice>
          <div role="tablist" aria-label="What to look at" className={`mt-5 ${tabLook.strip}`}>{session.views.map((v) => <button key={v} type="button" role="tab" aria-selected={v === view} onClick={() => setView(v)} className={tabLook.tab(v === view)}>{readable(v)}</button>)}</div>
          <Loaded query={content}>{(data) => <div className="card overflow-x-auto p-4 sm:p-6"><Value value={data} /></div>}</Loaded>
        </>
      )}
    </>
  )
}

const SHOWN = ['name', 'label', 'action', 'user_name', 'business_name']

/** Whatever the business's own screen is given, written out plainly. */
function Value({ value }: { value: unknown }) {
  if (value === null || value === '') return <span className="text-soft">None</span>
  if (typeof value === 'boolean') return <>{value ? 'Yes' : 'No'}</>
  if (typeof value !== 'object') return <span className="break-words">{String(value)}</span>
  if (Array.isArray(value)) {
    if (value.length === 0) return <span className="text-soft">None</span>
    if (value.every((v) => typeof v !== 'object')) return <>{value.join(', ')}</>
    return <ul className="divide-y divide-rule">{value.map((v, i) => { const name = SHOWN.map((k) => (v as Record<string, unknown>)[k]).find(Boolean); return <li key={i}><details><summary className="cursor-pointer py-2.5 font-medium">{String(name ?? i + 1)}</summary><div className="pb-3 pl-4"><Value value={v} /></div></details></li> })}</ul>
  }
  return <dl className="grid gap-x-6 gap-y-1.5 sm:grid-cols-[14rem_1fr]">{Object.entries(value).map(([k, v]) => <div key={k} className="contents"><dt className="text-soft">{readable(k)}</dt><dd className="mb-2 min-w-0 sm:mb-0"><Value value={v} /></dd></div>)}</dl>
}
