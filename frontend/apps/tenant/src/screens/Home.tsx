import { BillSheet, buttonLook, Chip, LoadError, Loading, money, type PageMeta, PageTitle, Panel, quantity, Stat, Tabs, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { type ReactNode, useState } from 'react'
import { Link } from 'react-router'
import { api, read } from '../api'
import { Empty } from '../records'
import { visibleMenu } from '../screenRegistry'
import { useApp, useMe } from '../session'
import { Logo, Reminders } from '../Shell'
import { Level } from './products/shared'
import type { ModuleRow } from './settings/Modules'
import type { StockRow } from './stock/Stock'

/** Whether this person has the screen in their menu. */
function useHas() {
  const { config } = useApp()
  const screens = visibleMenu(config.menu).map((m) => m.screen)
  return (screen: string) => screens.includes(screen)
}

export function Home() {
  const { t, date } = useLanguage()
  const me = useMe().data!
  const { can } = useApp()
  const has = useHas()
  return (
    <>
      <Reminders />
      <PageTitle about={date(new Date().toISOString())}>{t('hello', { name: me.name })}</PageTitle>
      <div className="space-y-8">
        <QuickActions />
        {has('stock') && can('stock.view') && <StockToday />}
        <Setup />
      </div>
    </>
  )
}

function QuickActions() {
  const { t } = useLanguage()
  const { can } = useApp()
  const has = useHas()
  const actions = [
    { to: '/products/new', icon: 'package', name: t('add_product'), shown: has('products') && can('products.create') },
    { to: '/customers/new', icon: 'users', name: t('add_customer'), shown: has('customers') && can('customers.create') },
    { to: '/suppliers/new', icon: 'truck', name: t('add_supplier'), shown: has('suppliers') && can('suppliers.create') },
    { to: '/stock/new', icon: 'clipboard', name: t('correct_stock'), shown: has('stock') && can('stock.create') },
  ].filter((a) => a.shown)
  if (actions.length === 0) return null
  return (
    <section aria-label={t('quick_actions')} className="grid grid-cols-2 gap-3 lg:grid-cols-4">
      {actions.map((a) => <Link key={a.to} to={a.to} className="card flex items-center gap-3 p-3 font-semibold leading-snug text-heading transition hover:-translate-y-0.5 hover:border-carbon/50 hover:shadow-lift max-sm:flex-col max-sm:items-start"><Chip icon={a.icon} />{a.name}</Link>)}
    </section>
  )
}

type Answer = { data: StockRow[]; meta: PageMeta & { total_value?: string } }

function StockToday() {
  const { t, language } = useLanguage()
  const { can } = useApp()
  // Kept apart from the lists themselves, so opening Stock right after Home still asks for the latest.
  const ask = (path: string, params: Record<string, string>) => ({ queryKey: [`/home${path}`, params], staleTime: 0, queryFn: () => api.get<Answer>(path, { params }).then((r) => r.data) })
  const all = useQuery(ask('/stock', {}))
  const low = useQuery(ask('/stock', { status: 'low' }))
  const out = useQuery(ask('/stock', { status: 'out' }))
  const waiting = useQuery({ ...ask('/stock/adjustments', { status: 'waiting' }), enabled: can('stock.approve') })
  // A shop that only sells services has products but no stock.
  const products = useQuery({ ...ask('/products', {}), enabled: all.data?.meta.total === 0 && can('products.create') })
  const failed = [all, low, out].find((q) => q.error)
  if (failed) return <LoadError error={failed.error} onRetry={() => { for (const q of [all, low, out]) void q.refetch() }} />
  if (!all.data || !low.data || !out.data) return <Loading />

  if (all.data.meta.total === 0) {
    return products.data?.meta.total === 0 ? <Empty icon="package" action={<Link to="/products/import" className={buttonLook('plain')}>{t('bring_in_list')}</Link>}><p className="text-xl font-semibold text-heading">{t('no_products')}</p><p className="mt-1 text-soft">{t('no_products_about')}</p></Empty> : null
  }
  // What is out counts as low too, so it is in both answers.
  const short = [...out.data.data, ...low.data.data.filter((row) => row.status !== 'out')].slice(0, 6)
  const worth = all.data.meta.total_value
  return (
    <>
      <section aria-label={t('stock')} className="grid grid-cols-2 gap-3 max-sm:[&>:first-child]:col-span-2 max-sm:[&>:nth-child(4)]:col-span-2 lg:grid-cols-4">
        {worth !== undefined ? <Stat icon="wallet" label={t('stock_value')} value={money(worth, language)} to="/stock" /> : <Stat icon="package" label={t('entity_product')} value={quantity(String(all.data.meta.total))} to="/stock" />}
        <Stat icon="ban" tone={out.data.meta.total ? 'bad' : 'good'} label={t('stock_out')} value={quantity(String(out.data.meta.total))} to="/stock?status=out" />
        <Stat icon="alert" tone={low.data.meta.total ? 'warn' : 'good'} label={t('low_or_out')} value={quantity(String(low.data.meta.total))} to="/stock?status=low" />
        {waiting.data && <Stat icon="clipboard" tone="violet" label={t('to_approve')} value={quantity(String(waiting.data.meta.total))} to="/stock/waiting" />}
      </section>
      <Panel>
        <div className="flex flex-wrap items-start justify-between gap-x-4">
          <div><h2 className="text-xl">{t('running_low')}</h2>{short.length > 0 && <p className="text-soft">{t('running_low_about')}</p>}</div>
          <Link to="/stock" className="inline-flex min-h-11 items-center font-medium text-carbon underline-offset-4 hover:underline">{t('see_all')}</Link>
        </div>
        {short.length === 0 ? <p className="mt-2">{t('enough_stock')}</p> : (
          <ul className="mt-2 divide-y divide-rule">
            {short.map((row) => (
              <li key={row.id} className="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 py-3">
                <div className="min-w-0 flex-[1_1_12rem]">{can('products.view') ? <Link to={`/products/${row.id}`} className="break-words font-semibold text-carbon underline-offset-4 hover:underline">{row.name}</Link> : <p className="break-words font-semibold">{row.name}</p>}{row.min_stock && <p className="figures text-soft">{t('minimum_is', { amount: quantity(row.min_stock, row.unit) })}</p>}</div>
                <Level level={row} unit={row.unit} />
              </li>
            ))}
          </ul>
        )}
      </Panel>
    </>
  )
}

const change = 'inline-flex min-h-11 items-center font-medium text-carbon underline-offset-4 hover:underline'

/** How the software is arranged for this business: its bill, what it notes about a product, and what is switched on. */
function Setup() {
  const { t, label, named } = useLanguage()
  const { config, can } = useApp()
  const [type, setType] = useState(config.document_types[0]!.key)
  const modules = useQuery({ queryKey: ['settings', 'modules'], queryFn: () => read<ModuleRow[]>('/settings/modules'), enabled: can('settings.view') })
  const chosen = config.document_types.find((d) => d.key === type)!
  const own = modules.data?.filter((m) => m.enabled && m.is_built && !m.is_core) ?? []
  const pill = (key: string, content: ReactNode) => <li key={key} className="rounded-full border border-rule bg-desk px-3 py-1">{content}</li>

  return (
    <section aria-labelledby="setup" className="border-t border-rule pt-8">
      <h2 id="setup" className="text-2xl">{t('your_setup')}</h2>
      <p className="mb-5 mt-1 max-w-2xl text-soft">{t('home_about')}</p>
      <div className="grid grid-cols-[minmax(0,1fr)] items-start gap-5 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <Panel>
          <div className="mb-3 flex flex-wrap items-center justify-between gap-x-4"><h3 id="bill" className="text-xl">{t('your_bill')}</h3>{can('settings.edit') && <Link to="/settings/invoice" className={change}>{t('change_bill_columns')}</Link>}</div>
          {config.document_types.length > 1 && <Tabs label={t('document_type')} value={type} onChange={setType} tabs={config.document_types.map((d) => ({ key: d.key, label: label(d) }))} />}
          <BillSheet key={type} business={config.business.name} title={label(chosen)} columns={config.document_columns[type] ?? []} logo={<Logo size="size-12" />} />
        </Panel>
        <div className="space-y-5">
          <section aria-labelledby="product" className="card p-4 sm:p-6">
            <div className="flex flex-wrap items-center justify-between gap-x-4"><h3 id="product" className="text-xl">{t('your_product_form')}</h3>{can('settings.edit') && <Link to="/settings/fields" className={change}>{t('change_fields')}</Link>}</div>
            <p className="mb-3 text-soft">{t('product_form_about')}</p>
            <ul className="flex flex-wrap gap-2">{config.fields.product.map((f) => pill(f.key, label(f)))}</ul>
          </section>
          {own.length > 0 && (
            <section aria-labelledby="modules" className="card p-4 sm:p-6">
              <div className="mb-2 flex flex-wrap items-center justify-between gap-x-4"><h3 id="modules" className="text-xl">{t('switched_on')}</h3><Link to="/settings/modules" className={change}>{t('change_modules')}</Link></div>
              <ul className="flex flex-wrap gap-2">{own.map((m) => pill(m.key, named(m)))}</ul>
            </section>
          )}
        </div>
      </div>
    </section>
  )
}
