import { buttonLook, DataList, LoadError, Loading, PageTitle, Pager, useLanguage } from '@iyanext/ui'
import { Link, Navigate, Route, Routes, useLocation } from 'react-router'
import { useApp } from '../../session'
import { Empty, Filter, ListTools, SearchBox, useListPage } from '../../records'
import { Import } from '../import/Import'
import { ProductForm } from './ProductForm'
import { ProductPage } from './ProductPage'
import { Level, type Product, Thumb, useProductLists } from './shared'

export default function Products() {
  const { can } = useApp()
  return (
    <Routes>
      <Route index element={<ProductTable />} />
      {can('products.create') && <Route path="new" element={<ProductForm />} />}
      {can('products.create') && <Route path="import" element={<Import kind="products" />} />}
      <Route path=":id" element={<ProductPage />} />
      {can('products.edit') && <Route path=":id/edit" element={<ProductForm />} />}
      <Route path="*" element={<Navigate to="/products" replace />} />
    </Routes>
  )
}

function ProductTable() {
  const { t } = useLanguage()
  const { config, can } = useApp()
  const { search } = useLocation()
  const { list, text, setText, value, filter, setPage, narrowed } = useListPage<Product>('/products', ['category', 'brand', 'active'])
  const lists = useProductLists().data
  const add = can('products.create') && <><Link to="/products/import" className={buttonLook('plain')}>{t('bring_in_list')}</Link><Link to="/products/new" className={buttonLook()}>{t('add_product')}</Link></>
  const under = (parent: number | null) => (lists?.categories ?? []).filter((c) => c.parent_id === parent)
  const categories = under(null).flatMap((c) => [{ value: String(c.id), label: c.name }, ...under(c.id).map((s) => ({ value: String(s.id), label: `${c.name} / ${s.name}` }))])
  const rows = list.data?.data

  return (
    <>
      <PageTitle action={rows && (rows.length > 0 || narrowed) && <div className="flex flex-wrap gap-3">{add}</div>}>{t('entity_product')}</PageTitle>
      <ListTools on={['category', 'brand', 'active'].filter(value).length} search={<SearchBox value={text} onChange={setText} hint={t('search_products')} />}>
        {categories.length > 0 && <Filter label={t('category')} value={value('category')} onChange={(v) => filter('category', v)} options={[{ value: '', label: t('all_categories') }, ...categories]} />}
        {(lists?.brands.length ?? 0) > 0 && <Filter label={t('brand')} value={value('brand')} onChange={(v) => filter('brand', v)} options={[{ value: '', label: t('all_brands') }, ...lists!.brands.map((b) => ({ value: String(b.id), label: b.name }))]} />}
        <Filter label={t('show')} value={value('active')} onChange={(v) => filter('active', v)} options={[{ value: '', label: t('sold_now') }, { value: '0', label: t('not_sold_now') }]} />
      </ListTools>
      {list.error ? <LoadError error={list.error} onRetry={() => void list.refetch()} /> : !rows ? <Loading /> : rows.length === 0 ? (
        narrowed ? <Empty>{t('nothing_matches')}</Empty> : <Empty icon="package" action={add}><p className="text-xl font-semibold text-heading">{t('no_products')}</p><p className="mt-1 text-soft">{t('no_products_about')}</p></Empty>
      ) : (
        <DataList label={t('entity_product')} fields={config.fields.product} rows={rows} href={(p) => `/products/${p.id}`} state={{ from: search }} lead={(p) => <Thumb product={p} />}
          extra={rows[0]!.stock ? [{ key: 'stock', label: t('stock'), numeric: true, render: (p) => p.stock && <Level level={p.stock} unit={p.values.unit as string} /> }] : []} />
      )}
      {list.data && <Pager meta={list.data.meta} onPage={setPage} />}
    </>
  )
}
