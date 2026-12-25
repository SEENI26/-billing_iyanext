import { DynamicForm, LoadError, Loading, PageTitle, useLanguage, useToast } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useMemo, useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { api, read } from '../../api'
import { useApp } from '../../session'
import { BackLink, refreshRecords } from '../../records'
import { type Product, useProductLists } from './shared'

/** Usually the same for the next product on the shelf. */
const KEPT = ['category', 'brand', 'unit', 'gst_rate']
const SECTIONS = [
  { name: 'section_basics', keys: ['name', 'code', 'barcode', 'category', 'subcategory', 'brand', 'unit', 'is_service'] },
  { name: 'section_price', keys: ['selling_price', 'purchase_price', 'mrp', 'wholesale_price', 'wholesale_min_qty', 'gst_rate', 'hsn_sac'] },
  { name: 'stock', keys: ['opening_stock', 'min_stock', 'max_stock', 'track_batches', 'expiry_alert_days', 'track_serials'] },
]
const unique = (names: string[]) => [...new Map(names.map((n) => [n.toLowerCase(), n])).values()]

export function ProductForm() {
  const { t } = useLanguage()
  const { config } = useApp()
  const { id } = useParams()
  const navigate = useNavigate()
  const { state } = useLocation()
  const toast = useToast()
  const lists = useProductLists()
  const product = useQuery({ queryKey: [`/products/${id}`], queryFn: () => read<Product>(`/products/${id}`), enabled: Boolean(id), staleTime: 0 })
  const [next, setNext] = useState<{ round: number; values: Record<string, unknown> }>({ round: 0, values: {} })
  const suggestions = useMemo(() => lists.data && {
    category: unique(lists.data.categories.filter((c) => c.parent_id === null).map((c) => c.name)), subcategory: unique(lists.data.categories.filter((c) => c.parent_id !== null).map((c) => c.name)),
    brand: lists.data.brands.map((b) => b.name), unit: unique([...lists.data.units.map((u) => u.name), ...lists.data.common_units]),
  }, [lists.data])

  const save = async (values: Record<string, unknown>) => {
    const saved = (await (id ? api.put<{ data: Product }>(`/products/${id}`, values) : api.post<{ data: Product }>('/products', values))).data.data
    toast.show(t('saved'))
    await refreshRecords()
    return saved
  }
  if (id && product.error) return <LoadError error={product.error} onRetry={() => void product.refetch()} />
  // An old copy must not be edited, so wait for the current one.
  if (id && (!product.data || (product.isFetching && !product.isFetchedAfterMount))) return <Loading />

  return (
    <>
      <BackLink to={id ? `/products/${id}` : '/products'} record={Boolean(id)} />
      <PageTitle>{id ? t('edit_person', { name: String(product.data!.values.name) }) : t('add_product')}</PageTitle>
        <DynamicForm sections={SECTIONS.map(({ name, keys }) => ({ title: t(name), keys }))} key={`${id}-${next.round}`} fields={config.fields.product} omit={id ? ['opening_stock'] : []} defaultValues={id ? product.data!.values : next.values} {...(suggestions ? { suggestions } : {})}
          onSubmit={async (values) => { const saved = await save(values); void navigate(`/products/${saved.id}`, { replace: true, state }) }}
          {...(id ? {} : { second: { label: t('save_and_add'), onSubmit: async (values) => { await save(values); setNext((n) => ({ round: n.round + 1, values: Object.fromEntries(KEPT.map((k) => [k, values[k]])) })); window.scrollTo(0, 0) } } })} />
    </>
  )
}
