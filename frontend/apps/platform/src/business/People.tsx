import { Avatar, Button, DataList, Dialog, Field, Notice, Tag } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api, problemOf, read, useAct } from '../api'
import { Loaded, Under, When } from '../screens/parts'
import { PersonForm } from './PersonForm'
import type { Detail, Invitation } from './types'

interface Person { id: number; name: string; email: string | null; mobile: string | null; login_id: string | null; is_active: boolean; last_login_at: string | null; role: { id: number; name: string; is_owner: boolean } | null }
interface Data { users: Person[]; invitations: Invitation[]; roles: { id: number; name: string; is_owner: boolean }[] }
type Sent = { data: { email_sent: boolean } }
const reach = (p: { email: string | null; mobile: string | null; login_id: string | null }) => [p.email, p.mobile, p.login_id].filter(Boolean).join(', ')
const said = (sent: boolean): [string, 'good' | 'bad'] => (sent ? ['Invitation emailed', 'good'] : ['The invitation could not be emailed. Try sending it again later.', 'bad'])

/** The people of one business. Nobody here ever sees a password or a link. */
export function People({ b }: { b: Detail }) {
  const people = useQuery({ queryKey: ['business-users', b.id], queryFn: () => read<Data>(`/businesses/${b.id}/users`) })
  const [open, setOpen] = useState<Person | 'invite' | null>(null)
  const resend = useAct<number, boolean>((id) => api.post<Sent['data']>(`/businesses/${b.id}/invitations/${id}/resend`).then((r) => r.data.email_sent), said)
  const cancel = useAct((id: number) => api.delete(`/businesses/${b.id}/invitations/${id}`), 'Invitation cancelled')
  const live = b.activated_at !== null && b.status !== 'archived'
  return (
    <Loaded query={people}>{({ users, invitations, roles }) => (
      <div className="space-y-6">
        {(resend.error || cancel.error) && <Notice tone="bad">{problemOf(resend.error ?? cancel.error)}</Notice>}
        {live ? <div className="flex flex-wrap items-center justify-between gap-3"><p className="text-soft">The owner manages their own people too, in the business app.</p><Button onClick={() => setOpen('invite')}>Invite a user</Button></div> : b.activated_at === null && <Notice>People can be invited once the business has been activated. Until then only its owner is prepared.</Notice>}
        {users.length > 0 && (
          <DataList label="Users" rows={users} lead={(p) => <Avatar name={p.name} />} extra={[
            { key: 'name', label: 'Name', render: (p) => <>{p.name}<Under>{reach(p)}</Under></> },
            { key: 'role', label: 'Role', render: (p) => p.role?.name },
            { key: 'last', label: 'Last sign-in', render: (p) => (p.last_login_at ? <When at={p.last_login_at} time /> : 'Never') },
            { key: 'status', label: 'Status', render: (p) => (p.is_active ? <Tag tone="good">Active</Tag> : <Tag tone="bad">Switched off</Tag>) },
            ...(live ? [{ key: 'do', label: '', numeric: true, render: (p: Person) => <Button look="plain" aria-label={`Manage ${p.name}`} onClick={() => setOpen(p)}>Manage</Button> }] : []),
          ]} />
        )}
        {invitations.length > 0 && <section><h2 className="mb-3 text-xl">Invitations</h2>
          <DataList label="Invitations" rows={invitations} lead={(i) => <Avatar name={i.name} />} extra={[
            { key: 'name', label: 'Name', render: (i) => <>{i.name}<Under>{i.email}</Under></> },
            { key: 'role', label: 'Role', render: (i) => i.role?.name ?? (i.is_owner ? 'Owner' : '') },
            { key: 'sent', label: 'Sent', render: (i) => (i.sent_at ? <When at={i.sent_at} time /> : 'Not yet') },
            { key: 'until', label: 'Link lasts until', render: (i) => <>{i.expires_at ? <When at={i.expires_at} time /> : '–'} {i.state === 'expired' && <Tag tone="warn">Expired</Tag>}</> },
            ...(live ? [{ key: 'do', label: '', numeric: true, render: (i: Invitation) => <span className="whitespace-nowrap"><Button look="plain" disabled={resend.isPending} aria-label={`Send the invitation to ${i.name} again`} onClick={() => resend.mutate(i.id)}>Send again</Button> {!i.is_owner && <Button look="quiet" disabled={cancel.isPending} aria-label={`Cancel the invitation to ${i.name}`} onClick={() => cancel.mutate(i.id)}>Cancel</Button>}</span> }] : []),
          ]} />
        </section>}
        <Dialog open={open !== null} onClose={() => setOpen(null)} wide={open === 'invite'} title={open === 'invite' ? 'Invite a user' : open ? open.name : ''}>
          {open === 'invite' && <PersonForm start={{ name: '', email: '', mobile: '', login_id: '', language: b.language }} roles={roles} about="A link is emailed to them. It works once, and lets them choose their own password." saveLabel="Send invitation" said={said}
            send={(person) => api.post<Sent['data']>(`/businesses/${b.id}/invitations`, person).then((r) => r.data.email_sent)} onSaved={() => setOpen(null)} />}
          {open !== null && open !== 'invite' && <Manage b={b} person={open} roles={roles} onDone={() => setOpen(null)} />}
        </Dialog>
      </div>
    )}</Loaded>
  )
}

function Manage({ b, person, roles, onDone }: { b: Detail; person: Person; roles: Data['roles']; onDone: () => void }) {
  const at = `/businesses/${b.id}/users/${person.id}`
  const [role, setRole] = useState(person.role?.id ?? 0)
  const save = useAct((body: object) => api.put(at, body), 'User changed', onDone)
  const link = useAct(() => api.post(`${at}/password-link`), 'Password link emailed', onDone)
  const end = useAct(() => api.delete(`${at}/sessions`), 'Signed out everywhere', onDone)
  const busy = save.isPending || link.isPending || end.isPending
  const problem = problemOf(save.error ?? link.error ?? end.error)
  return (
    <div className="space-y-5">
      {problem && <Notice tone="bad">{problem}</Notice>}
      <form className="flex items-end gap-3" onSubmit={(e) => { e.preventDefault(); save.mutate({ role_id: role }) }}>
        <Field label="Role" className="flex-1">{(p) => <select {...p} className="control" value={role} onChange={(e) => setRole(Number(e.target.value))}>{!role && <option value={0}>None</option>}{roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select>}</Field>
        <Button type="submit" disabled={busy || role === (person.role?.id ?? 0)}>Change role</Button>
      </form>
      <div className="space-y-4 border-t border-rule pt-4">
        <Row about={person.email ? `Email a link to ${person.email} with which they choose a new password.` : 'They have no email, so their manager gives them a temporary password.'}><Button look="plain" disabled={busy || !person.email} onClick={() => link.mutate()}>Send password link</Button></Row>
        <Row about="Ends every place they are signed in."><Button look="plain" disabled={busy} onClick={() => end.mutate()}>Sign out everywhere</Button></Row>
        <Row about={person.is_active ? 'They can no longer use this business. What they did stays.' : 'They can use this business again.'}><Button look={person.is_active ? 'danger' : 'plain'} disabled={busy} onClick={() => save.mutate({ is_active: !person.is_active })}>{person.is_active ? 'Switch off' : 'Switch on'}</Button></Row>
      </div>
    </div>
  )
}

const Row = ({ about, children }: { about: string; children: React.ReactNode }) => <div className="flex flex-wrap items-center justify-between gap-3"><p className="min-w-0 flex-1 basis-56 text-soft">{about}</p>{children}</div>
