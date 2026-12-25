export type Language = 'en' | 'ta'

export interface Labelled { label: string; label_ta: string }
export interface Named { name: string; name_ta: string }

export type FieldType = 'text' | 'number' | 'decimal' | 'date' | 'boolean' | 'select' | 'multiselect'
export type Entity = 'product' | 'customer' | 'supplier' | 'document' | 'document_line'

export interface FieldDefinition extends Labelled {
  id: number
  entity: Entity
  key: string
  type: FieldType
  options: ({ value: string } & Labelled)[] | null
  rules: { min?: number; max?: number; regex?: string } | null
  unit: string | null
  is_required: boolean
  is_locked: boolean
  is_searchable: boolean
  show_in_list: boolean
  is_custom?: boolean
}

export interface ColumnDefinition extends Labelled { key: string; is_numeric: boolean }
export interface MenuEntry extends Labelled { screen: string; group: string; icon: string }

export interface EffectiveConfig {
  version: string
  modules: string[]
  capabilities: string[]
  menu: MenuEntry[]
  fields: Record<Entity, FieldDefinition[]>
  document_columns: Record<string, ColumnDefinition[]>
  document_types: ({ key: string } & Labelled)[]
  widgets: ({ key: string } & Labelled)[]
  permissions: string[]
  business: { name: string; code: string; status: string; currency: string; timezone: string; today: string; ends_on: string | null; ends_soon: boolean; has_logo: boolean }
}

export interface PageMeta { page: number; pages: number; total: number }
