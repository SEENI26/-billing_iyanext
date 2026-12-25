import { Button, buttonLook, DataList, Dialog, Field, LoadError, Loading, money, PageTitle, Pager, type PageMeta, Panel, Picker, quantity, Tag, useLanguage } from '@iyanext/ui'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { api, read } from '../../api'
import { useApp } from '../../session'
import { BackLink, Details, refreshRecords, useAct } from '../../records'
import { ImagePicker } from '../ImagePicker'
import type { Party } from '../parties/Parties'
import { Level, type Product } from './shared'

export function ProductPage() {
  const { t, language } = useLanguage()
  const { config, can } = useApp()
  const { id } = useParams()
  const navigate = useNavigate()
  const { state } = useLocation()
  const [asking, setAsking] = useState(false)
  const product = useQuery({ queryKey: [`/products/${id}`], queryFn: () => read<Product>(`/products/${id}`) })
  const active = useAct((on: boolean) => api.patch(`/products/${id}/active`, { is_active: on }))
  const remove = useAct(() => api.delete(`/products/${id}`), { said: t('deleted'), onDone: () => void navigate('/products', { replace: true }) })
  if (product.error) return <LoadError error={product.error} onRetry={() => void product.refetch()} />
  if (!product.data) return <Loading />
  const p = product.data
  const name = String(p.values.name)
  const unit = p.values.unit as string

  return (
    <>
      <BackLink to="/products" />
      <PageTitle action={
        <div className="flex flex-wrap gap-3">
          {can('products.delete') && !p.has_history && <Button look="quiet" onClick={() => setAsking(true)}>{t('delete')}</Button>}
          {can('products.edit') && <Button look="plain" busy={active.isPending} onClick={() => active.mutate(!p.is_active)}>{t(p.is_active ? 'stop_selling' : 'sell_again')}</Button>}
          {can('products.edit') && <Link to={`/products/${id}/edit`} state={state} className={buttonLook()}>{t('edit')}</Link>}
        </div>
      }>{name} {!p.is_active && <Tag tone="warn">{t('not_sold_now')}</Tag>}</PageTitle>
      <div className="space-y-6">
        <Panel>
          <Details fields={config.fields.product.filter((f) => f.key !== 'name')} values={p.values}>
            {p.stock && p.stock.status !== 'service' && <div><dt className="text-soft">{t('stock')}</dt><dd className="font-medium md:[&>span]:justify-start"><Level level={p.stock} unit={unit} /></dd></div>}
            {p.stock?.value && p.stock.status !== 'service' && <div><dt className="text-soft">{t('worth')}</dt><dd className="figures font-medium">{money(p.stock.value, language)}</dd></div>}
          </Details>
        </Panel>
        {(can('products.edit') || p.has_image) && <Panel><ImagePicker label={t('product_image')} path={`/products/${p.id}/image`} present={p.has_image} version={p.updated_at} disabled={!can('products.edit')} onChanged={refreshRecords} /></Panel>}
        {p.suppliers && (can('products.edit') || p.suppliers.length > 0) && <Suppliers key={p.suppliers.map((s) => `${s.supplier_id}${s.supplier_code}`).join()} product={p} />}
        {can('stock.view') && p.stock?.status !== 'service' && <History id={p.id} unit={unit} />}
      </div>
      <Dialog open={asking} onClose={() => setAsking(false)} title={t('delete_this', { name })}>
        <p className="mb-5">{t('delete_about')}</p>
        <div className="flex flex-wrap gap-3"><Button look="danger" busy={remove.isPending} onClick={() => remove.mutate()}>{t('delete')}</Button><Button look="plain" onClick={() => setAsking(false)}>{t('keep')}</Button></div>
      </Dialog>
    </>
  )
}

function Suppliers({ product }: { product: Product }) {
  const { t } = useLanguage()
  const { can } = useApp()
  const locked = !can('products.edit')
  const [rows, setRows] = useState(product.suppliers!)
  const [changed, setChanged] = useState(false)
  const save = useAct(() => api.put(`/products/${product.id}/suppliers`, { suppliers: rows.map((r) => ({ supplier_id: r.supplier_id, supplier_code: r.supplier_code || null })) }), { onDone: () => setChanged(false) })
  const set = (next: typeof rows) => { setRows(next); setChanged(true) }
  return (
    <Panel>
      <h2 className="mb-3 text-xl">{t('entity_supplier')}</h2>
      {rows.length > 0 && (
        <ul className="mb-4 divide-y divide-rule">
          {rows.map((r) => (
            <li key={r.supplier_id} className="flex flex-wrap items-end gap-3 py-3">
              <p className="min-w-40 flex-1 self-center font-medium">{r.name}</p>
              <Field label={t('their_code')} className="w-48">{(props) => <input {...props} aria-label={`${t('their_code')}, ${r.name}`} maxLength={60} readOnly={locked} className="control" value={r.supplier_code ?? ''} onChange={(e) => set(rows.map((x) => (x === r ? { ...x, supplier_code: e.target.value } : x)))} />}</Field>
              {!locked && <Button look="quiet" aria-label={`${t('remove')}, ${r.name}`} onClick={() => set(rows.filter((x) => x !== r))}>{t('remove')}</Button>}
            </li>
          ))}
        </ul>
      )}
      {!locked && (
        <div className="max-w-md space-y-4">
          <Picker<Party> label={t('add_a_supplier')} search={(q) => read<Party[]>('/suppliers', { q })} name={(s) => String(s.values.name)} about={(s) => s.values.mobile as string}
            onPick={(s) => { if (!rows.some((r) => r.supplier_id === s.id)) set([...rows, { supplier_id: s.id, name: String(s.values.name), supplier_code: null }]) }} />
          {changed && <Button busy={save.isPending} onClick={() => save.mutate()}>{t('save_suppliers')}</Button>}
        </div>
      )}
    </Panel>
  )
}

interface Movement { id: number; kind: string; quantity: string; balance_after: string; reason: string | null; note: string | null; user: string | null; happened_on: string }

function History({ id, unit }: { id: number; unit: string }) {
  const { t, date } = useLanguage()
  const [page, setPage] = useState(1)
  const path = `/stock/${id}/movements`
  const list = useQuery({ queryKey: [path, page], placeholderData: keepPreviousData, queryFn: () => api.get<{ data: Movement[]; meta: PageMeta }>(path, { params: { page } }).then((r) => r.data) })
  return (
    <section aria-labelledby="history">
      <h2 id="history" className="mb-3 text-xl">{t('stock_history')}</h2>
      {list.error ? <LoadError error={list.error} onRetry={() => void list.refetch()} /> : !list.data ? <Loading /> : list.data.data.length === 0 ? <p className="text-soft">{t('nothing_yet')}</p> : (
        <DataList label={t('stock_history')} rows={list.data.data} extra={[
          { key: 'why', label: t('what_happened_short'), render: (m) => <>{t(m.reason ? `reason_${m.reason}` : `moved_${m.kind}`)}{m.note && <span className="block font-normal text-soft">{m.note}</span>}</> },
          { key: 'date', label: t('bill_date'), render: (m) => date(m.happened_on) },
          { key: 'change', label: t('change'), numeric: true, render: (m) => `${m.quantity.startsWith('-') ? '' : '+'}${quantity(m.quantity)}` },
          { key: 'after', label: t('stock_after'), numeric: true, render: (m) => quantity(m.balance_after, unit) },
          { key: 'who', label: t('by'), render: (m) => m.user ?? t('system') },
        ]} />
      )}
      {list.data && <Pager meta={list.data.meta} onPage={setPage} />}
    </section>
  )
}
