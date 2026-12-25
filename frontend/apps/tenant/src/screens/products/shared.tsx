import { quantity, Tag, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { read } from '../../api'

export type StockStatus = 'ok' | 'low' | 'out' | 'over' | 'service'
export interface StockLevel { quantity: string; status: StockStatus; average_cost?: string; value?: string }
export interface Product {
  id: number; is_active: boolean; has_image: boolean; values: Record<string, unknown>; updated_at: string; stock?: StockLevel
  has_history?: boolean; suppliers?: { supplier_id: number; name: string; supplier_code: string | null }[]
}
interface Lists { categories: { id: number; name: string; parent_id: number | null }[]; brands: { id: number; name: string }[]; units: { id: number; name: string }[]; common_units: string[] }

export const useProductLists = () => useQuery({ queryKey: ['/product-lists'], queryFn: () => read<Lists>('/product-lists') })

const tones = { ok: 'good', low: 'warn', out: 'bad', over: 'info', service: 'info' } as const

/** The amount with a word for what it means, so colour is never the only sign. */
export function Level({ level, unit }: { level: Pick<StockLevel, 'quantity' | 'status'>; unit?: string | null }) {
  const { t } = useLanguage()
  if (level.status === 'service') return <Tag>{t('stock_service')}</Tag>
  return <span className="inline-flex flex-wrap items-center gap-2 md:justify-end"><span className="figures">{quantity(level.quantity, unit)}</span><Tag tone={tones[level.status]}>{t(`stock_${level.status}`)}</Tag></span>
}
