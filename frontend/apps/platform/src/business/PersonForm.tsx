import { Button, Field, Notice } from '@iyanext/ui'
import { type ReactNode, useState } from 'react'
import { useAct } from '../api'
import { restOf, wrongWith } from './types'

export interface Person { name: string; email: string; mobile: string; login_id: string; language: 'en' | 'ta'; role_id?: number }

/** Who is invited. They choose their own password from the link that is emailed to them. */
export function PersonForm<R>({ start, roles, about, saveLabel, said, send, onSaved }: { start: Person; roles?: { id: number; name: string }[]; about: ReactNode; saveLabel: string; said: string | ((result: R) => [string, 'good' | 'bad']); send: (person: Person) => Promise<R>; onSaved: () => void }) {
  const [v, setV] = useState(start)
  const save = useAct<void, R>(() => send(v), (result) => (typeof said === 'string' ? [said, 'good'] : said(result)), onSaved)
  const wrong = wrongWith(save.error)
  const problem = restOf(save.error, ['name', 'email', 'mobile', 'login_id', 'language', 'role_id'])
  const text = (key: 'name' | 'email' | 'mobile' | 'login_id', label: string, more: { optional?: boolean; hint?: string; type?: string } = {}) => (
    <Field label={label} error={wrong(key)} optional={more.optional ?? false} hint={more.hint}>{(p) => <input {...p} type={more.type ?? 'text'} autoCapitalize={key === 'login_id' ? 'none' : undefined} autoComplete="off" className="control" value={v[key]} onChange={(e) => setV({ ...v, [key]: e.target.value })} />}</Field>
  )
  return (
    <form noValidate className="space-y-5" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      <p className="max-w-2xl">{about}</p>
      {problem && <Notice tone="bad">{problem}</Notice>}
      <div className="grid gap-4 sm:grid-cols-2">
        {text('name', 'Name')}
        {text('email', 'Email', { type: 'email', hint: 'The invitation goes here' })}
        {text('mobile', 'Mobile', { type: 'tel', optional: true })}
        {text('login_id', 'Login ID', { optional: true, hint: 'Can be used to sign in, beside email and mobile' })}
        {roles && <Field label="Role" error={wrong('role_id')}>{(p) => <select {...p} className="control" value={v.role_id ?? ''} onChange={(e) => setV({ ...v, role_id: Number(e.target.value) })}><option value="" disabled>Choose</option>{roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select>}</Field>}
        <Field label="Language" error={wrong('language')}>{(p) => <select {...p} className="control" value={v.language} onChange={(e) => setV({ ...v, language: e.target.value as 'en' | 'ta' })}><option value="en">English</option><option value="ta">தமிழ்</option></select>}</Field>
      </div>
      <Button type="submit" busy={save.isPending}>{saveLabel}</Button>
    </form>
  )
}
