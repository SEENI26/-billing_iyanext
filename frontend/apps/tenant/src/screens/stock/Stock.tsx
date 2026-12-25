import { buttonLook, DataList, LoadError, Loading, money, PageTitle, Pager, type PageMeta, Panel, Stat, Switch, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { Link, Navigate, Route, Routes } from 'react-router'
import { api, read } from '../../api'
import { useApp } from '../../session'
import { Empty, Filter, ListTools, SearchBox, TabLinks, useAct, useListPage } from '../../records'
import { Level, type StockStatus } from '../products/shared'
import { AdjustmentForm } from './AdjustmentForm'
import { Adjustments } from './Adjustments'

export default function Stock() {
  const { can } = useApp()
  return (
    <Routes>
      <Route index element={<Framed><Levels /></Framed>} />
      <Route path="adjustments" element={<Framed><Adjustments key="all" /></Framed>} />
      {can('stock.approve') && <Route path="waiting" element={<Framed><Adjustments key="waiting" waiting /></Framed>} />}
      {can('stock.create') && <Route path="new" element={<AdjustmentForm />} />}
      <Route path="*" element={<Navigate to="/stock" replace />} />
    </Routes>
  )
}

function Framed({ children }: { children: React.ReactNode }) {
  const { t } = useLanguage()
  const { can } = useApp()
  const waiting = useQuery({ queryKey: ['/stock/adjustments', 'count'], enabled: can('stock.approve'), queryFn: () => api.get<{ meta: PageMeta }>('/stock/adjustments', { params: { status: 'waiting' } }).then((r) => r.data.meta.total) })
  return (
    <>
      <PageTitle action={can('stock.create') && <Link to="/stock/new" className={buttonLook()}>{t('correct_stock')}</Link>}>{t('stock')}</PageTitle>
      <TabLinks label={t('stock')} tabs={[{ to: '/stock', label: t('levels') }, { to: '/stock/adjustments', label: t('corrections') }, ...(can('stock.approve') ? [{ to: '/stock/waiting', label: `${t('to_approve')} (${waiting.data ?? 0})` }] : [])]} />
      {children}
    </>
  )
}

export interface StockRow { id: number; name: string; code: string | null; unit: string; quantity: string; status: StockStatus; min_stock: string | null; value?: string }

function Levels() {
  const { t, language } = useLanguage()
  const { can } = useApp()
  const { list, text, setText, value, filter, setPage, narrowed } = useListPage<StockRow, { total_value?: string }>('/stock', ['status'])
  const rows = list.data?.data
  const total = list.data?.meta.total_value
  return (
    <>
      {total !== undefined && <div className="mb-5 max-w-sm"><Stat icon="wallet" label={t('all_stock_worth')} value={money(total, language)} /></div>}
      <ListTools on={value('status') ? 1 : 0} search={<SearchBox value={text} onChange={setText} hint={t('search_products')} />}>
        <Filter label={t('show')} value={value('status')} onChange={(v) => filter('status', v)} options={[{ value: '', label: t('everything') }, { value: 'low', label: t('stock_low') }, { value: 'out', label: t('stock_out') }, { value: 'over', label: t('stock_over') }]} />
      </ListTools>
      {list.error ? <LoadError error={list.error} onRetry={() => void list.refetch()} /> : !rows ? <Loading /> : rows.length === 0 ? <Empty {...(narrowed ? {} : { icon: 'boxes' })}>{t(narrowed ? 'nothing_matches' : 'no_stock')}</Empty> : (
        <DataList label={t('stock')} rows={rows} href={can('products.view') ? (r) => `/products/${r.id}` : undefined} extra={[
          { key: 'name', label: t('product'), render: (r) => r.name },
          { key: 'code', label: t('code'), render: (r) => r.code },
          { key: 'stock', label: t('stock'), numeric: true, render: (r) => <Level level={r} unit={r.unit} /> },
          ...(total !== undefined ? [{ key: 'value', label: t('worth'), numeric: true, render: (r: StockRow) => money(r.value, language) }] : []),
        ]} />
      )}
      {list.data && <Pager meta={list.data.meta} onPage={setPage} />}
      {can('settings.edit') && <BelowZero />}
    </>
  )
}

function BelowZero() {
  const { t } = useLanguage()
  const settings = useQuery({ queryKey: ['/settings/stock'], queryFn: () => read<{ allow_negative: boolean }>('/settings/stock') })
  const save = useAct((allow_negative: boolean) => api.put('/settings/stock', { allow_negative }))
  if (!settings.data) return null
  return (
    <Panel className="mt-8">
      <Switch label={t('allow_below_zero')} checked={save.isPending ? save.variables : settings.data.allow_negative} disabled={save.isPending} onChange={(on) => save.mutate(on)} />
      <p className="max-w-2xl text-soft">{t('allow_below_zero_about')}</p>
    </Panel>
  )
}
