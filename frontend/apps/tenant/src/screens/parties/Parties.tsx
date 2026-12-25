import { Avatar, buttonLook, DataList, DynamicForm, LoadError, Loading, PageTitle, Pager, useLanguage, useToast } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { Link, Navigate, Route, Routes, useLocation, useNavigate, useParams } from 'react-router'
import { api, read } from '../../api'
import { useApp } from '../../session'
import { BackLink, Empty, Filter, ListTools, refreshRecords, SearchBox, useListPage } from '../../records'
import { Import } from '../import/Import'
import { PartyPage } from './PartyPage'

export interface Party { id: number; is_active: boolean; values: Record<string, unknown>; updated_at: string }
export type Entity = 'customer' | 'supplier'

/** Customers and suppliers: one set of screens. */
function Parties({ entity }: { entity: Entity }) {
  const { can } = useApp()
  const kind = `${entity}s` as const
  return (
    <Routes>
      <Route index element={<PartyTable entity={entity} />} />
      {can(`${kind}.create`) && <Route path="new" element={<PartyForm entity={entity} />} />}
      {can(`${kind}.create`) && <Route path="import" element={<Import kind={kind} />} />}
      <Route path=":id" element={<PartyPage entity={entity} />} />
      {can(`${kind}.edit`) && <Route path=":id/edit" element={<PartyForm entity={entity} />} />}
      <Route path="*" element={<Navigate to={`/${kind}`} replace />} />
    </Routes>
  )
}
export const Customers = () => <Parties entity="customer" />
export const Suppliers = () => <Parties entity="supplier" />

function PartyTable({ entity }: { entity: Entity }) {
  const { t } = useLanguage()
  const { config, can } = useApp()
  const { search } = useLocation()
  const path = `/${entity}s`
  const { list, text, setText, value, filter, setPage, narrowed } = useListPage<Party>(path, ['active'])
  const add = can(`${entity}s.create`) && <><Link to={`${path}/import`} className={buttonLook('plain')}>{t('bring_in_list')}</Link><Link to={`${path}/new`} className={buttonLook()}>{t(`add_${entity}`)}</Link></>
  const rows = list.data?.data
  return (
    <>
      <PageTitle action={rows && (rows.length > 0 || narrowed) && <div className="flex flex-wrap gap-3">{add}</div>}>{t(`entity_${entity}`)}</PageTitle>
      <ListTools on={value('active') ? 1 : 0} search={<SearchBox value={text} onChange={setText} hint={t('search_parties')} />}>
        <Filter label={t('show')} value={value('active')} onChange={(v) => filter('active', v)} options={[{ value: '', label: t('in_use') }, { value: '0', label: t('not_in_use') }]} />
      </ListTools>
      {list.error ? <LoadError error={list.error} onRetry={() => void list.refetch()} /> : !rows ? <Loading /> : rows.length === 0 ? (
        narrowed ? <Empty>{t('nothing_matches')}</Empty> : <Empty icon={entity === 'customer' ? 'users' : 'truck'} action={add}><p className="text-xl font-semibold text-heading">{t(`no_${entity}s`)}</p><p className="mt-1 text-soft">{t(`no_${entity}s_about`)}</p></Empty>
      ) : <DataList label={t(`entity_${entity}`)} fields={config.fields[entity]} rows={rows} href={(p) => `${path}/${p.id}`} state={{ from: search }} lead={(p) => <Avatar name={String(p.values.name)} />} />}
      {list.data && <Pager meta={list.data.meta} onPage={setPage} />}
    </>
  )
}

const SECTIONS = [
  { name: 'section_contact', keys: ['name', 'mobile', 'email'] },
  { name: 'address', keys: ['billing_address', 'shipping_address', 'address', 'city', 'district', 'pin_code'] },
  { name: 'module_group_compliance', keys: ['gstin', 'state_code'] },
]

function PartyForm({ entity }: { entity: Entity }) {
  const { t } = useLanguage()
  const { config } = useApp()
  const { id } = useParams()
  const navigate = useNavigate()
  const { state } = useLocation()
  const toast = useToast()
  const path = `/${entity}s`
  const fields = config.fields[entity]
  const party = useQuery({ queryKey: [`${path}/${id}`], queryFn: () => read<Party>(`${path}/${id}`), enabled: Boolean(id), staleTime: 0 })
  // A GSTIN begins with the code of its state.
  const states = fields.find((f) => f.key === 'state_code')?.options?.map((o) => o.value) ?? []
  const derive = (key: string, value: string) => (key === 'gstin' && states.includes(value.trim().slice(0, 2)) ? { state_code: value.trim().slice(0, 2) } : undefined)

  if (id && party.error) return <LoadError error={party.error} onRetry={() => void party.refetch()} />
  if (id && (!party.data || (party.isFetching && !party.isFetchedAfterMount))) return <Loading />
  return (
    <>
      <BackLink to={id ? `${path}/${id}` : path} record={Boolean(id)} />
      <PageTitle>{id ? t('edit_person', { name: String(party.data!.values.name) }) : t(`add_${entity}`)}</PageTitle>
        <DynamicForm fields={fields} sections={SECTIONS.map(({ name, keys }) => ({ title: t(name), keys }))} derive={derive} {...(id ? { defaultValues: party.data!.values } : {})} onSubmit={async (values) => {
          const saved = (await (id ? api.put<{ data: Party }>(`${path}/${id}`, values) : api.post<{ data: Party }>(path, values))).data.data
          toast.show(t('saved'))
          await refreshRecords()
          void navigate(`${path}/${saved.id}`, { replace: true, state })
        }} />
    </>
  )
}
