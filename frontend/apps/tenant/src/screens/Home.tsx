import { BillSheet, DynamicForm, PageTitle, Panel, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { read } from '../api'
import { Logo, Reminders } from '../Shell'
import { useApp } from '../session'
import type { ModuleRow } from './settings/Modules'

export function Home() {
  const { t, label, named } = useLanguage()
  const { config, can } = useApp()
  const [type, setType] = useState(config.document_types[0]!.key)
  const modules = useQuery({ queryKey: ['settings', 'modules'], queryFn: () => read<ModuleRow[]>('/settings/modules'), enabled: can('settings.view') })
  const chosen = config.document_types.find((d) => d.key === type)!
  const own = modules.data?.filter((m) => m.enabled && !m.is_core) ?? []

  return (
    <>
      <Reminders />
      <PageTitle about={t('home_about')}>{t('your_setup')}</PageTitle>
      <div className="space-y-10">
        <section aria-labelledby="bill">
          <h2 id="bill" className="text-xl">{t('your_bill')}</h2>
          <div className="my-3 flex gap-1 overflow-x-auto pb-1" role="tablist" aria-label={t('document_type')}>
            {config.document_types.map((d) => <button key={d.key} type="button" role="tab" aria-selected={d.key === type} onClick={() => setType(d.key)} className={`min-h-11 shrink-0 rounded-control px-3 ${d.key === type ? 'bg-carbon font-semibold text-white' : 'text-carbon hover:bg-carbon-wash'}`}>{label(d)}</button>)}
          </div>
          <BillSheet key={type} business={config.business.name} title={label(chosen)} columns={config.document_columns[type] ?? []} logo={<Logo size="size-12" />} />
          {can('settings.edit') && <Link to="/settings/invoice" className="mt-2 inline-block py-2 text-carbon underline underline-offset-4">{t('change_bill_columns')}</Link>}
        </section>

        <section aria-labelledby="product">
          <h2 id="product" className="text-xl">{t('your_product_form')}</h2>
          <p className="mb-3 mt-1 max-w-2xl text-soft">{t('product_form_about')}</p>
          <Panel><DynamicForm key={config.version} fields={config.fields.product} readOnly /></Panel>
          {can('settings.edit') && <Link to="/settings/fields" className="mt-2 inline-block py-2 text-carbon underline underline-offset-4">{t('change_fields')}</Link>}
        </section>

        {own.length > 0 && (
          <section aria-labelledby="modules">
            <h2 id="modules" className="text-xl">{t('switched_on')}</h2>
            <ul className="mt-3 grid gap-x-8 gap-y-3 sm:grid-cols-2">{own.map((m) => <li key={m.key}><p className="font-semibold">{named(m)}</p><p className="text-soft">{aboutOf(m)}</p></li>)}</ul>
            <Link to="/settings/modules" className="mt-2 inline-block py-2 text-carbon underline underline-offset-4">{t('change_modules')}</Link>
          </section>
        )}
      </div>
    </>
  )

  function aboutOf(m: ModuleRow) { return label({ label: m.description, label_ta: m.description_ta }) }
}
