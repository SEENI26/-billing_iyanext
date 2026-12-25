import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { money, quantity } from './format'
import { useLanguage } from './language'
import type { FieldDefinition } from './types'

export interface ExtraColumn<Row> { key: string; label: string; numeric?: boolean; render: (row: Row) => ReactNode }
interface Row { id: number | string; values?: Record<string, unknown> }

/** A field's value as a person would write it. */
export function useFieldText() {
  const { t, label, language, date } = useLanguage()
  return (field: FieldDefinition, value: unknown): string => {
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) return ''
    const option = (v: unknown) => { const found = field.options?.find((o) => o.value === v); return found ? label(found) : String(v) }
    switch (field.type) {
      case 'boolean': return t(value ? 'yes' : 'no')
      case 'select': return option(value)
      case 'multiselect': return (value as unknown[]).map(option).join(', ')
      case 'date': return date(String(value))
      case 'decimal': return field.unit === '₹' ? money(String(value), language) : quantity(String(value), field.unit)
      case 'number': return field.unit === 'days' || field.unit === 'months' ? `${String(value)} ${t(`unit_${field.unit}`)}` : quantity(String(value), field.unit)
      default: return String(value)
    }
  }
}

/** A table from tablet width up, which scrolls inside itself when a business lists many fields; on a phone each row is a card. The first column leads to the record. */
export function DataList<R extends Row>({ label: name, fields = [], rows, href, extra = [], state, lead }: { label: string; fields?: FieldDefinition[]; rows: R[]; href?: (row: R) => string; extra?: ExtraColumn<R>[]; state?: unknown; /** A picture beside the first column. */ lead?: (row: R) => ReactNode }) {
  const { label } = useLanguage()
  const text = useFieldText()
  const known = fields.filter((f) => f.show_in_list).map((f) => ({ key: f.key, label: label(f), numeric: f.type === 'decimal' || f.type === 'number', render: (row: R) => text(f, row.values?.[f.key]) }))
  // Straight after the name, so a shop's many fields never push them off the screen.
  const columns: ExtraColumn<R>[] = [...known.slice(0, 1), ...extra, ...known.slice(1)]
  // The roles are said aloud because a table drawn as blocks stops being one for some screen readers.
  return (
    <div className="card overflow-x-auto">
    <table role="table" aria-label={name} className="w-full max-md:block">
      <thead role="rowgroup" className="max-md:sr-only">
        <tr role="row" className="border-b border-rule bg-desk/70 text-left">{columns.map((c) => <th role="columnheader" key={c.key} className={`whitespace-nowrap px-4 py-3 text-[0.94rem] font-semibold text-soft ${c.numeric ? 'text-right' : ''}`}>{c.label}</th>)}</tr>
      </thead>
      <tbody role="rowgroup" className="divide-y divide-rule max-md:block">
        {rows.map((row) => (
          <tr role="row" key={row.id} className={`relative max-md:flex max-md:flex-wrap max-md:gap-x-5 max-md:gap-y-1 max-md:px-4 max-md:py-3.5 ${href ? 'transition-colors hover:bg-carbon-wash/60' : ''}`}>
            {columns.map((c, i) => {
              const content = c.render(row)
              const blank = content === '' || content === null || content === undefined
              return (
                <td role="cell" key={c.key} className={`md:px-4 md:py-3 ${i === 0 ? `break-words font-semibold max-md:w-full ${lead ? 'md:min-w-60' : 'md:min-w-44'}` : blank ? 'max-md:hidden' : ''} ${c.numeric ? 'figures md:text-right' : ''}`}>
                  {i > 0 && c.label && <span aria-hidden className="mr-1.5 text-soft md:hidden">{c.label}</span>}
                  {i > 0 ? content : (
                    <div className="flex items-center gap-3">
                      {lead?.(row)}
                      <div className="min-w-0 break-words">{href ? <Link to={href(row)} state={state} className="text-carbon after:absolute after:inset-0">{content}</Link> : content}</div>
                    </div>
                  )}
                </td>
              )
            })}
          </tr>
        ))}
      </tbody>
    </table>
    </div>
  )
}
