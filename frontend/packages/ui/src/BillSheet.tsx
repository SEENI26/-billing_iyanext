import type { ReactNode } from 'react'
import { moneySign } from './format'
import { useLanguage } from './language'
import type { ColumnDefinition } from './types'

/**
 * A blank page of this business's own bill book. It never shows made-up sales:
 * rows stay empty, as they are in a new book.
 */
export function BillSheet({ business, title, columns, logo, rows = 4 }: { business: string; title: string; columns: ColumnDefinition[]; logo?: ReactNode; rows?: number }) {
  const { t, label, language } = useLanguage()
  const width = (c: ColumnDefinition) => (c.key === 'product' ? 'minmax(9rem, 2.4fr)' : 'minmax(4.6rem, 1fr)')
  const grid = { gridTemplateColumns: columns.map(width).join(' ') }

  return (
    <figure className="bill" aria-label={t('bill_preview_of', { title })}>
      <div className="bill-sheet">
        <div className="flex items-start justify-between gap-4 px-4 pb-3 pt-4 sm:px-5">
          <div className="flex min-w-0 items-center gap-3">{logo}<p className="min-w-0 break-words text-2xl font-bold leading-tight [font-stretch:80%]">{business || t('your_business_name')}</p></div>
          <p className="shrink-0 text-right font-semibold">{title}</p>
        </div>
        <div className="flex justify-between gap-6 px-4 pb-3 sm:px-5">
          {[t('bill_to'), t('bill_date')].map((name, i) => <p key={name} className={`flex items-end gap-2 ${i ? 'w-2/5' : 'flex-1'}`}>{name}<span className="mb-1.5 h-0 flex-1 border-b border-dotted border-carbon/60" /></p>)}
        </div>
        <div className="overflow-x-auto border-y border-carbon/45" tabIndex={0} role="region" aria-label={t('bill_columns')}>
          <div role="table" className="min-w-full" style={{ width: 'max-content' }}>
            <div role="row" className="grid border-b border-carbon/45 bg-carbon-wash/70" style={grid}>
              {columns.map((c) => <div role="columnheader" key={c.key} className={`bill-cell px-2 py-1.5 text-[0.94rem] font-semibold leading-snug ${c.is_numeric ? 'text-right' : ''}`}>{label(c)}</div>)}
            </div>
            {Array.from({ length: rows }, (_, row) => (
              <div role="row" aria-hidden key={row} className="grid h-8 border-b border-dotted border-carbon/30 last:border-0" style={grid}>
                {columns.map((c) => <div key={c.key} className="bill-cell" />)}
              </div>
            ))}
          </div>
        </div>
        <div className="flex justify-end gap-4 px-4 py-3 font-semibold sm:px-5"><span>{t('bill_total')}</span><span className="flex w-28 items-end">{moneySign(language)}<span className="mb-1.5 ml-2 h-0 flex-1 border-b border-dotted border-carbon/60" /></span></div>
      </div>
    </figure>
  )
}
