import { Avatar, Button, Dialog, Field, LoadError, Loading, messageOf, Notice, PageTitle, placeErrors, Tabs, Tag, useLanguage, useToast } from '@iyanext/ui'
import { useMutation, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { api, read } from '../../api'
import { queryClient, refreshConfig, useApp, useMe } from '../../session'
import { PasswordInput } from '../PasswordInput'

interface Role { id: number; name: string; name_ta: string | null; is_owner: boolean; permissions: string[] }
interface Person { id: number; name: string; email: string | null; mobile: string | null; language: string; is_active: boolean; last_login_at: string | null; role: Omit<Role, 'permissions'> | null }
interface PermissionGroup { key: string; name: string; name_ta: string; permissions: { key: string; action: string; label: string; label_ta: string; is_special: boolean }[] }

const refresh = () => Promise.all([queryClient.invalidateQueries({ queryKey: ['staff'] }), queryClient.invalidateQueries({ queryKey: ['roles'] }), refreshConfig()])

export default function Users() {
  const { t } = useLanguage()
  const { can } = useApp()
  const [tab, setTab] = useState<'people' | 'roles'>('people')
  const [adding, setAdding] = useState(false)
  return (
    <>
      <PageTitle about={t('users_about')} action={can('users.create') && <Button onClick={() => setAdding(true)}>{t(tab === 'people' ? 'add_person' : 'add_role')}</Button>}>{t('users_and_roles')}</PageTitle>
      <Tabs label={t('users_and_roles')} value={tab} onChange={setTab} tabs={[{ key: 'people', label: t('people') }, { key: 'roles', label: t('roles') }]} />
      {tab === 'people' ? <People /> : <Roles />}
      <Dialog open={adding && tab === 'people'} onClose={() => setAdding(false)} title={t('add_person')}><PersonForm person={null} onDone={() => setAdding(false)} /></Dialog>
      <Dialog wide open={adding && tab === 'roles'} onClose={() => setAdding(false)} title={t('add_role')}><RoleForm role={null} from={null} onDone={() => setAdding(false)} /></Dialog>
    </>
  )
}

const useRoles = () => useQuery({ queryKey: ['roles'], queryFn: () => read<Role[]>('/roles') })

function People() {
  const { t, named, date } = useLanguage()
  const { can } = useApp()
  const [editing, setEditing] = useState<Person | null>(null)
  const staff = useQuery({ queryKey: ['staff'], queryFn: () => read<Person[]>('/staff') })
  if (staff.isPending) return <Loading />
  if (staff.error) return <LoadError error={staff.error} onRetry={() => void staff.refetch()} />
  return (
    <>
      <ul className="card divide-y divide-rule">
        {staff.data.map((p) => (
          <li key={p.id} className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 p-4 sm:px-6">
            <div className="flex min-w-48 flex-1 items-center gap-3"><Avatar name={p.name} /><div className="min-w-0"><p className="font-semibold">{p.name} {!p.is_active && <Tag tone="bad">{t('deactivated')}</Tag>}</p><p className="figures break-words text-soft">{[p.mobile, p.email].filter(Boolean).join(', ')}</p></div></div>
            <div className="min-w-32"><p>{p.role ? named(p.role) : t('no_role')}</p><p className="text-soft">{p.last_login_at ? t('last_seen', { date: date(p.last_login_at, true) }) : t('never_signed_in')}</p></div>
            {can('users.edit') && <Button look="plain" onClick={() => setEditing(p)} aria-label={t('edit_person', { name: p.name })}>{t('edit')}</Button>}
          </li>
        ))}
      </ul>
      <Dialog open={editing !== null} onClose={() => setEditing(null)} title={editing ? t('edit_person', { name: editing.name }) : ''}>
        {editing && <PersonForm key={editing.id} person={editing} onDone={() => setEditing(null)} />}
      </Dialog>
    </>
  )
}

function PersonForm({ person, onDone }: { person: Person | null; onDone: () => void }) {
  const { t, named } = useLanguage()
  const toast = useToast()
  const me = useMe().data!
  const roles = useRoles()
  const [problem, setProblem] = useState<string | null>(null)
  const { register, handleSubmit, setError, getValues, formState: { errors, isSubmitting } } = useForm({ defaultValues: { name: person?.name ?? '', mobile: person?.mobile ?? '', email: person?.email ?? '', role_id: String(person?.role?.id ?? ''), language: person?.language ?? 'en', password: '' } })
  const done = async (said: string) => { await refresh(); toast.show(said); onDone() }
  const act = useMutation({ mutationFn: async ({ run, said }: { run: () => Promise<unknown>; said: string }) => { await run(); await done(said) }, onError: (e) => setProblem(messageOf(e, t('something_wrong'))) })

  const submit = handleSubmit(async ({ password, ...v }) => {
    setProblem(null)
    const body = { ...v, role_id: Number(v.role_id), email: v.email || null, mobile: v.mobile || null }
    try {
      await (person ? api.patch(`/staff/${person.id}`, body) : api.post('/staff', { ...body, password }))
      await done(t(person ? 'saved' : 'person_added'))
    } catch (e) { setProblem(placeErrors(e, setError, ['name', 'mobile', 'email', 'role_id', 'password'])) }
  })

  if (roles.isPending) return <Loading />
  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      {problem && <Notice tone="bad">{problem}</Notice>}
      <Field label={t('name')} error={errors.name?.message}>{(p) => <input {...p} className="control" {...register('name', { required: t('fill_this') })} />}</Field>
      <Field label={t('mobile')} error={errors.mobile?.message}>{(p) => <input {...p} type="tel" className="control figures" {...register('mobile', { validate: (v) => Boolean(v || getValues('email')) || t('email_or_mobile_needed') })} />}</Field>
      <Field label={t('email')} error={errors.email?.message}>{(p) => <input {...p} type="email" className="control" {...register('email')} />}</Field>
      <Field label={t('role')} error={errors.role_id?.message}>{(p) => <select {...p} className="control" {...register('role_id', { required: t('fill_this') })}><option value="">{t('choose')}</option>{roles.data?.map((r) => <option key={r.id} value={r.id}>{named(r)}</option>)}</select>}</Field>
      <Field label={t('language')}>{(p) => <select {...p} className="control" {...register('language')}><option value="en">English</option><option value="ta">தமிழ்</option></select>}</Field>
      <Field label={t('temporary_password')} optional={Boolean(person)} hint={t(person ? 'reset_password_hint' : 'temporary_password_hint')} error={errors.password?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password', person ? {} : { required: t('fill_this') })} />}</Field>
      <div className="flex flex-wrap gap-3">
        <Button type="submit" busy={isSubmitting}>{t(person ? 'save' : 'add_person')}</Button>
        {person && <Button look="plain" disabled={act.isPending} onClick={() => { const password = getValues('password'); if (!password) return setError('password', { message: t('fill_this') }); act.mutate({ run: () => api.post(`/staff/${person.id}/reset-password`, { password }), said: t('password_reset_done') }) }}>{t('reset_password')}</Button>}
        {person && person.id !== me.id && <Button look={person.is_active ? 'danger' : 'plain'} disabled={act.isPending} onClick={() => act.mutate({ run: () => api.patch(`/staff/${person.id}`, { is_active: !person.is_active }), said: t(person.is_active ? 'person_deactivated' : 'person_activated') })}>{t(person.is_active ? 'deactivate' : 'activate')}</Button>}
      </div>
    </form>
  )
}

function Roles() {
  const { t, named } = useLanguage()
  const { can } = useApp()
  const [editing, setEditing] = useState<{ role: Role | null; from: Role } | null>(null)
  const roles = useRoles()
  if (roles.isPending) return <Loading />
  if (roles.error) return <LoadError error={roles.error} onRetry={() => void roles.refetch()} />
  return (
    <>
      <ul className="card divide-y divide-rule">
        {roles.data.map((r) => (
          <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-6">
            <div><p className="font-semibold">{named(r)}</p><p className="text-soft">{r.is_owner ? t('can_do_everything') : t('can_do_count', { count: r.permissions.length })}</p></div>
            <div className="flex gap-2">
              {can('users.create') && <Button look="quiet" onClick={() => setEditing({ role: null, from: r })}>{t('copy')}</Button>}
              {can('users.edit') && !r.is_owner && <Button look="plain" onClick={() => setEditing({ role: r, from: r })} aria-label={t('edit_person', { name: named(r) })}>{t('edit')}</Button>}
            </div>
          </li>
        ))}
      </ul>
      <Dialog wide open={editing !== null} onClose={() => setEditing(null)} title={editing?.role ? t('edit_person', { name: named(editing.role) }) : t('add_role')}>
        {editing && <RoleForm role={editing.role} from={editing.from} onDone={() => setEditing(null)} />}
      </Dialog>
    </>
  )
}

const ACTIONS = ['view', 'create', 'edit', 'delete', 'approve'] as const

function RoleForm({ role, from, onDone }: { role: Role | null; from: Role | null; onDone: () => void }) {
  const { t, named, label } = useLanguage()
  const { can } = useApp()
  const toast = useToast()
  const groups = useQuery({ queryKey: ['settings', 'permissions'], queryFn: () => read<PermissionGroup[]>('/permissions') })
  const [name, setName] = useState(role?.name ?? '')
  const [nameTa, setNameTa] = useState(role?.name_ta ?? '')
  const [allowed, setAllowed] = useState(new Set(from?.permissions ?? []))
  const save = useMutation({
    mutationFn: async (remove: boolean) => {
      const body = { name, name_ta: nameTa || null, permissions: [...allowed] }
      await (remove ? api.delete(`/roles/${role!.id}`) : role ? api.put(`/roles/${role.id}`, body) : api.post('/roles', body))
      await refresh()
    },
    onSuccess: () => { toast.show(t('saved')); onDone() },
  })
  const toggle = (key: string) => setAllowed((old) => { const next = new Set(old); if (!next.delete(key)) next.add(key); return next })
  const box = (key: string, text: string) => <input type="checkbox" aria-label={text} className="size-5 accent-carbon" checked={allowed.has(key)} disabled={!can(key) && !allowed.has(key)} onChange={() => toggle(key)} />

  if (groups.isPending) return <Loading />
  if (groups.error) return <LoadError error={groups.error} onRetry={() => void groups.refetch()} />
  const special = groups.data.flatMap((g) => g.permissions.filter((p) => p.is_special))
  return (
    <form onSubmit={(e) => { e.preventDefault(); if (name.trim()) save.mutate(false) }} className="space-y-5">
      {save.error && <Notice tone="bad">{messageOf(save.error, t('something_wrong'))}</Notice>}
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label={t('name_english')}>{(p) => <input {...p} required maxLength={100} className="control" value={name} onChange={(e) => setName(e.target.value)} />}</Field>
        <Field label={t('name_tamil')} optional>{(p) => <input {...p} lang="ta" maxLength={100} className="control" value={nameTa} onChange={(e) => setNameTa(e.target.value)} />}</Field>
      </div>
      <div className="overflow-x-auto" tabIndex={0} role="region" aria-label={t('permissions')}>
        <table className="w-full min-w-[36rem]">
          <thead><tr className="border-b border-rule text-left"><th className="py-2 pr-4 font-semibold">{t('area')}</th>{ACTIONS.map((a) => <th key={a} className="px-2 py-2 text-center font-semibold">{t(`action_${a}`)}</th>)}</tr></thead>
          <tbody>
            {groups.data.filter((g) => g.permissions.some((p) => !p.is_special)).map((g) => (
              <tr key={g.key} className="border-b border-rule/70"><th scope="row" className="py-1 pr-4 text-left font-medium">{named(g)}</th>
                {ACTIONS.map((a) => { const p = g.permissions.find((x) => x.action === a && !x.is_special); return <td key={a} className="px-2 text-center">{p && <label className="inline-grid size-11 place-items-center">{box(p.key, `${named(g)}: ${label(p)}`)}</label>}</td> })}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {special.length > 0 && <fieldset><legend className="mb-1 font-semibold">{t('special_permissions')}</legend><div className="grid gap-x-6 sm:grid-cols-2">{special.map((p) => <label key={p.key} className="flex min-h-11 items-center gap-3">{box(p.key, label(p))}{label(p)}</label>)}</div></fieldset>}
      <div className="flex flex-wrap gap-3">
        <Button type="submit" busy={save.isPending}>{t(role ? 'save' : 'add_role')}</Button>
        {role && can('users.delete') && <Button look="danger" disabled={save.isPending} onClick={() => save.mutate(true)}>{t('delete_role')}</Button>}
      </div>
    </form>
  )
}
