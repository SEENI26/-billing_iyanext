import { LoadError, Loading, PageTitle, Switch, Tag, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { api, read } from '../../api'
import { useApp } from '../../session'
import { useSave } from './parts'

export interface ModuleRow { key: string; name: string; name_ta: string; description: string; description_ta: string; group: string; is_core: boolean; requires_gstin: boolean; enabled: boolean; needs: { key: string; name: string; name_ta: string }[]; adds_fields: { label: string; label_ta: string }[] }

export default function Modules() {
  const { t, named, label, text } = useLanguage()
  const { can } = useApp()
  const modules = useQuery({ queryKey: ['settings', 'modules'], queryFn: () => read<ModuleRow[]>('/settings/modules') })
  const save = useSave(({ key, enabled }: { key: string; enabled: boolean }) => api.put(`/settings/modules/${key}`, { enabled }))
  if (modules.isPending) return <Loading />
  if (modules.error) return <LoadError error={modules.error} onRetry={() => void modules.refetch()} />

  const optional = modules.data.filter((m) => !m.is_core)
  const core = modules.data.filter((m) => m.is_core)
  return (
    <>
      <PageTitle about={t('modules_about')}>{t('modules')}</PageTitle>
      {[...new Set(optional.map((m) => m.group))].map((group) => (
        <section key={group} className="mb-8">
          <h2 className="mb-2 text-xl">{t(`module_group_${group}`)}</h2>
          <ul className="card divide-y divide-rule">
            {optional.filter((m) => m.group === group).map((m) => (
              <li key={m.key} className="flex items-start justify-between gap-4 p-4 sm:px-6">
                <div className="min-w-0">
                  <p className="font-semibold">{named(m)} {m.requires_gstin && <Tag tone="warn">{t('needs_gstin')}</Tag>}</p>
                  <p className="text-soft">{text(m.description, m.description_ta)}</p>
                  {m.adds_fields.length > 0 && <p className="mt-1">{t('adds_fields', { fields: m.adds_fields.map(label).join(', ') })}</p>}
                  {m.needs.length > 0 && <p className="mt-1">{t('works_with', { modules: m.needs.map(named).join(', ') })}</p>}
                </div>
                <Switch hideLabel label={named(m)} checked={save.isPending && save.variables.key === m.key ? save.variables.enabled : m.enabled} disabled={!can('settings.edit') || save.isPending} onChange={(enabled) => save.mutate({ key: m.key, enabled })} />
              </li>
            ))}
          </ul>
        </section>
      ))}
      <h2 className="mb-2 text-xl">{t('always_on')}</h2>
      <ul className="flex flex-wrap gap-2">{core.map((m) => <li key={m.key} className="rounded-full border border-rule bg-white px-3 py-1">{named(m)}</li>)}</ul>
    </>
  )
}
