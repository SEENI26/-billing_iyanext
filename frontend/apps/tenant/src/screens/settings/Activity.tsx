import { LoadError, Loading, type PageMeta, PageTitle, Pager, Tag, useLanguage } from '@iyanext/ui'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../../api'
import { deviceName } from '../Account'

interface Entry { id: number; action: string; actor_name: string | null; after: Record<string, unknown> | null; before: Record<string, unknown> | null; created_at: string }
interface SignIn { id: number; user_name: string | null; outcome: 'success' | 'failed' | 'locked'; ip_address: string | null; user_agent: string | null; created_at: string }

const plain = (v: unknown) => (v === null || v === undefined || v === '' ? '' : typeof v === 'object' ? '' : String(v))

export default function Activity() {
  const { t, date } = useLanguage()
  const [tab, setTab] = useState<'activity' | 'login-history'>('activity')
  const [page, setPage] = useState(1)
  const list = useQuery({ queryKey: [tab, page], placeholderData: keepPreviousData, staleTime: 0, queryFn: () => api.get<{ data: (Entry | SignIn)[]; meta: PageMeta }>(`/${tab}`, { params: { page } }).then((r) => ({ ...r.data, tab })) })
  const rows = list.data?.tab === tab ? list.data.data : null

  /** The names a change is about, when they are short enough to help. */
  const detail = (e: Entry) => ['name', 'label', 'module', 'role', 'reason', 'note', 'file', 'business_name'].map((k) => { const v = plain(e.after?.[k] ?? e.before?.[k]); return k === 'reason' && v && e.action.startsWith('stock.') ? t(`reason_${v}`) : v }).filter(Boolean).slice(0, 2).join(', ')

  return (
    <>
      <PageTitle about={t('activity_about')}>{t('activity')}</PageTitle>
      <div role="tablist" aria-label={t('activity')} className="mb-5 flex gap-1">
        {(['activity', 'login-history'] as const).map((x) => <button key={x} type="button" role="tab" aria-selected={x === tab} onClick={() => { setTab(x); setPage(1) }} className={`min-h-11 rounded-control px-4 ${x === tab ? 'bg-carbon font-semibold text-white' : 'text-carbon hover:bg-carbon-wash'}`}>{t(x === 'activity' ? 'changes' : 'sign_ins')}</button>)}
      </div>
      {list.error ? <LoadError error={list.error} onRetry={() => void list.refetch()} /> : !rows ? <Loading /> : rows.length === 0 ? <p className="py-6 text-soft">{t('nothing_yet')}</p> : (
        <ul className="divide-y divide-rule rounded-control bg-white">
          {rows.map((row) => (
            <li key={row.id} className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 px-4 py-3 sm:px-6">
              {'action' in row ? <div><p><span className="font-semibold">{row.actor_name ?? t('system')}</span> {t(`did_${row.action}`)}</p>{detail(row) && <p className="break-words text-soft">{detail(row)}</p>}</div>
                : <div><p><span className="font-semibold">{row.user_name}</span> <Tag tone={row.outcome === 'success' ? 'good' : 'bad'}>{t(`outcome_${row.outcome}`)}</Tag></p><p className="figures text-soft">{deviceName(row.user_agent, t('unknown_device'))}{row.ip_address && `, ${row.ip_address}`}</p></div>}
              <time className="figures text-soft" dateTime={row.created_at}>{date(row.created_at, true)}</time>
            </li>
          ))}
        </ul>
      )}
      {list.data && <Pager meta={list.data.meta} onPage={setPage} />}
    </>
  )
}
