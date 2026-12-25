import type { ColumnDefinition, FieldDefinition } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { api } from './api'

export interface CatalogueField extends FieldDefinition { is_searchable: boolean; show_in_list: boolean; sort_order: number }
export interface CatalogueModule {
  id: number; key: string; name: string; name_ta: string; description: string; description_ta: string; group: string; is_core: boolean; is_active: boolean; is_built: boolean; requires_gstin: boolean
  capabilities: string[]; needs: string[]; columns: ColumnDefinition[]; widgets: { key: string; label: string; is_standard: boolean }[]; fields: CatalogueField[]
}
export interface Catalogue { data: CatalogueModule[]; capabilities: { key: string; description: string }[]; document_types: { key: string; name: string }[] }

export const useCatalogue = () => useQuery({ queryKey: ['modules'], queryFn: () => api.get<Catalogue>('/modules').then((r) => r.data) })

/** The modules given and everything they need, as the server will save them. */
export function withNeeds(keys: Iterable<string>, all: CatalogueModule[]): Set<string> {
  const byKey = new Map(all.map((m) => [m.key, m]))
  const found = new Set<string>()
  const add = (key: string) => { if (found.has(key)) return; found.add(key); byKey.get(key)?.needs.forEach(add) }
  for (const key of keys) add(key)
  return found
}

/** What a business would get with these modules on. */
export function preview(on: Set<string>, all: CatalogueModule[]) {
  const modules = all.filter((m) => m.is_active && (m.is_core || on.has(m.key)))
  return {
    fields: modules.flatMap((m) => m.fields).filter((f) => f.entity === 'product').sort((a, b) => a.sort_order - b.sort_order),
    columns: modules.flatMap((m) => m.columns),
    widgets: modules.flatMap((m) => m.widgets.map((w) => ({ ...w, always: w.is_standard }))),
  }
}
