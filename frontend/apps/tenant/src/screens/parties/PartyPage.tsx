import { Button, buttonLook, Dialog, LoadError, Loading, PageTitle, Panel, Tag, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { api, read } from '../../api'
import { useApp } from '../../session'
import { BackLink, Details, useAct } from '../../records'
import type { Entity, Party } from './Parties'

export function PartyPage({ entity }: { entity: Entity }) {
  const { t } = useLanguage()
  const { config, can } = useApp()
  const { id } = useParams()
  const navigate = useNavigate()
  const { state } = useLocation()
  const [asking, setAsking] = useState(false)
  const kind = `${entity}s`
  const address = `/${kind}/${id}`
  const party = useQuery({ queryKey: [address], queryFn: () => read<Party>(address) })
  const active = useAct((on: boolean) => api.patch(`${address}/active`, { is_active: on }))
  const remove = useAct(() => api.delete(address), { said: t('deleted'), onDone: () => void navigate(`/${kind}`, { replace: true }) })
  if (party.error) return <LoadError error={party.error} onRetry={() => void party.refetch()} />
  if (!party.data) return <Loading />
  const p = party.data
  const name = String(p.values.name)
  return (
    <>
      <BackLink to={`/${kind}`} />
      <PageTitle action={
        <div className="flex flex-wrap gap-3">
          {can(`${kind}.delete`) && <Button look="quiet" onClick={() => setAsking(true)}>{t('delete')}</Button>}
          {can(`${kind}.edit`) && <Button look="plain" busy={active.isPending} onClick={() => active.mutate(!p.is_active)}>{t(p.is_active ? 'stop_using' : 'use_again')}</Button>}
          {can(`${kind}.edit`) && <Link to={`${address}/edit`} state={state} className={buttonLook()}>{t('edit')}</Link>}
        </div>
      }>{name} {!p.is_active && <Tag tone="warn">{t('not_in_use')}</Tag>}</PageTitle>
      <Panel>
        <Details fields={config.fields[entity].filter((f) => f.key !== 'name')} values={p.values} />
        {!config.fields[entity].some((f) => f.key !== 'name' && p.values[f.key]) && <p className="text-soft">{t('no_details')}</p>}
      </Panel>
      <Dialog open={asking} onClose={() => setAsking(false)} title={t('delete_this', { name })}>
        <p className="mb-5">{t('delete_about')}</p>
        <div className="flex flex-wrap gap-3"><Button look="danger" busy={remove.isPending} onClick={() => remove.mutate()}>{t('delete')}</Button><Button look="plain" onClick={() => setAsking(false)}>{t('keep')}</Button></div>
      </Dialog>
    </>
  )
}
