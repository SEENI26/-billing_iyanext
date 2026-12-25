import { BillSheet, Button, type ColumnDefinition, Field, LoadError, Loading, messageOf, Notice, PageTitle, Panel, SaveBar, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { ArrowDown, ArrowUp } from 'lucide-react'
import { useState } from 'react'
import { api } from '../../api'
import { Logo } from '../../Shell'
import { useApp } from '../../session'
import { useSave } from './parts'

interface Series { prefix: string | null; next_number: number; digits: number; reset_yearly: boolean }
interface Settings { series: Record<string, Series>; paper: string; prices_include_tax: boolean; columns: Record<string, string[]>; terms: string | null; footer: string | null; payment_details: string | null; tax_presentation: string }

export default function Invoice() {
  const { t } = useLanguage()
  const settings = useQuery({ queryKey: ['settings', 'invoice'], queryFn: () => api.get<{ data: Settings; available_columns: ColumnDefinition[] }>('/settings/invoice').then((r) => r.data) })
  return (
    <>
      <PageTitle about={t('invoice_about')}>{t('invoice')}</PageTitle>
      {settings.isPending ? <Loading /> : settings.error ? <LoadError error={settings.error} onRetry={() => void settings.refetch()} /> : <Editor initial={settings.data.data} available={settings.data.available_columns} />}
    </>
  )
}

function Editor({ initial, available }: { initial: Settings; available: ColumnDefinition[] }) {
  const { t, label } = useLanguage()
  const { config, can } = useApp()
  const locked = !can('settings.edit')
  const [type, setType] = useState(config.document_types[0]!.key)
  const [value, setValue] = useState(initial)
  const [touched, setTouched] = useState<string[]>([])
  const save = useSave(() => api.put('/settings/invoice', { ...value, columns: Object.fromEntries(touched.map((k) => [k, value.columns[k]])) }), { onSaved: () => setTouched([]) })
  const set = <K extends keyof Settings>(key: K, next: Settings[K]) => setValue((v) => ({ ...v, [key]: next }))

  const document = config.document_types.find((d) => d.key === type)!
  const series = value.series[type]!
  const setSeries = (change: Partial<Series>) => set('series', { ...value.series, [type]: { ...series, ...change } })
  const known = new Map(available.map((c) => [c.key, c]))
  const columns = (value.columns[type] ?? value.columns.default ?? []).filter((k) => known.has(k))
  const setColumns = (next: string[]) => { set('columns', { ...value.columns, [type]: next }); setTouched((l) => [...new Set([...l, type])]) }
  const move = (index: number, by: number) => { const next = [...columns]; const [key] = next.splice(index, 1); next.splice(index + by, 0, key!); setColumns(next) }
  const badNumber = !Number.isInteger(series.next_number) || series.next_number < 1
  // The server leaves tax out where charging it is not allowed; the preview must agree.
  const taxShown = !(config.document_columns[type] ?? []).length || config.document_columns[type]!.some((c) => c.key === 'gst') || !(initial.columns[type] ?? initial.columns.default ?? []).includes('gst')

  return (
    <form onSubmit={(e) => { e.preventDefault(); if (!badNumber) save.mutate(undefined) }} noValidate>
      <Field label={t('document_type')} className="mb-5 max-w-xs">{(p) => <select {...p} className="control" value={type} onChange={(e) => setType(e.target.value)}>{config.document_types.map((d) => <option key={d.key} value={d.key}>{label(d)}</option>)}</select>}</Field>
      <BillSheet business={config.business.name} title={label(document)} logo={<Logo size="size-12" />} rows={2} columns={columns.filter((k) => k !== 'gst' || taxShown).map((k) => known.get(k)!)} />
      <fieldset disabled={locked} className="mt-6 space-y-6">
        <Panel>
          <h2 className="mb-1 text-xl">{t('columns_on', { document: label(document) })}</h2>
          <p className="mb-3 text-soft">{t('columns_about')}</p>
          <ul className="max-w-xl divide-y divide-rule">
            {[...columns, ...available.map((c) => c.key).filter((k) => !columns.includes(k))].map((key) => {
              const at = columns.indexOf(key)
              const name = label(known.get(key)!)
              return (
                <li key={key} className="flex items-center justify-between gap-3">
                  <label className="flex min-h-11 flex-1 items-center gap-3"><input type="checkbox" className="size-5 accent-carbon" checked={at >= 0} disabled={(at >= 0 && columns.length === 1) || (at < 0 && columns.length >= 12)} onChange={() => setColumns(at >= 0 ? columns.filter((k) => k !== key) : [...columns, key])} />{name}</label>
                  {at >= 0 && <span className="flex">
                    <button type="button" className="rounded-control p-3 text-carbon hover:bg-carbon-wash disabled:opacity-30" disabled={at === 0} aria-label={t('move_earlier', { name })} onClick={() => move(at, -1)}><ArrowUp size={18} /></button>
                    <button type="button" className="rounded-control p-3 text-carbon hover:bg-carbon-wash disabled:opacity-30" disabled={at === columns.length - 1} aria-label={t('move_later', { name })} onClick={() => move(at, 1)}><ArrowDown size={18} /></button>
                  </span>}
                </li>
              )
            })}
          </ul>
        </Panel>
        <Panel>
          <h2 className="mb-4 text-xl">{t('numbering_for', { document: label(document) })}</h2>
          <div className="grid gap-4 sm:grid-cols-3">
            <Field label={t('invoice_prefix')} hint={t('next_number_is', { number: `${series.prefix ?? ''}${String(series.next_number || 1).padStart(series.digits, '0')}` })}>{(p) => <input {...p} maxLength={10} className="control figures" value={series.prefix ?? ''} onChange={(e) => setSeries({ prefix: e.target.value })} />}</Field>
            <Field label={t('next_number')} error={badNumber ? t('whole_number') : undefined}>{(p) => <input {...p} inputMode="numeric" className="control figures" value={Number.isNaN(series.next_number) ? '' : series.next_number} onChange={(e) => setSeries({ next_number: e.target.value === '' ? NaN : Number(e.target.value) })} />}</Field>
            <Field label={t('digits')}>{(p) => <select {...p} className="control figures" value={series.digits} onChange={(e) => setSeries({ digits: Number(e.target.value) })}>{[1, 2, 3, 4, 5, 6, 7, 8].map((n) => <option key={n}>{n}</option>)}</select>}</Field>
          </div>
          <label className="mt-3 flex min-h-11 items-center gap-3"><input type="checkbox" className="size-5 accent-carbon" checked={series.reset_yearly} onChange={(e) => setSeries({ reset_yearly: e.target.checked })} />{t('reset_yearly')}</label>
        </Panel>
        <Panel>
          <h2 className="mb-4 text-xl">{t('on_every_document')}</h2>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label={t('paper')}>{(p) => <select {...p} className="control" value={value.paper} onChange={(e) => set('paper', e.target.value)}>{['a4', 'thermal_80', 'thermal_58'].map((v) => <option key={v} value={v}>{t(`paper_${v}`)}</option>)}</select>}</Field>
            <Field label={t('prices_include_tax')}>{(p) => <select {...p} className="control" value={value.prices_include_tax ? 'yes' : 'no'} onChange={(e) => set('prices_include_tax', e.target.value === 'yes')}><option value="no">{t('no_tax_added')}</option><option value="yes">{t('yes_tax_inside')}</option></select>}</Field>
            <Field label={t('tax_presentation')}>{(p) => <select {...p} className="control" value={value.tax_presentation} onChange={(e) => set('tax_presentation', e.target.value)}><option value="per_line">{t('tax_per_line')}</option><option value="summary">{t('tax_summary')}</option></select>}</Field>
            <Field className="sm:col-span-2" label={t('payment_details')} optional hint={t('payment_details_hint')}>{(p) => <textarea {...p} rows={2} maxLength={1000} className="control" value={value.payment_details ?? ''} onChange={(e) => set('payment_details', e.target.value)} />}</Field>
            <Field className="sm:col-span-2" label={t('terms')} optional>{(p) => <textarea {...p} rows={3} maxLength={5000} className="control" value={value.terms ?? ''} onChange={(e) => set('terms', e.target.value)} />}</Field>
            <Field className="sm:col-span-2" label={t('footer')} optional>{(p) => <input {...p} maxLength={500} className="control" value={value.footer ?? ''} onChange={(e) => set('footer', e.target.value)} />}</Field>
          </div>
        </Panel>
      </fieldset>
      {!locked && <SaveBar>{save.error && <div className="w-full"><Notice tone="bad">{messageOf(save.error, t('something_wrong'))}</Notice></div>}<Button type="submit" busy={save.isPending}>{t('save')}</Button></SaveBar>}
    </form>
  )
}
