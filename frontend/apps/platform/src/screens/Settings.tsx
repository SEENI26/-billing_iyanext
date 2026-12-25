import { Button, DataList, Field, Notice, PageTitle, Panel, Tag } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { type ReactNode, useState } from 'react'
import { api, problemOf, read, useAct, useMe } from '../api'
import { restOf, wrongWith } from '../business/types'
import { Check, Loaded, When } from './parts'
import { Authenticator } from './SignIn'

interface Data { sign_up_open: boolean; invitation_hours: number; expiry_warning_days: number; support_email: string | null; support_phone: string | null }
interface Session { id: string; ip_address: string | null; user_agent: string | null; last_active_at: string; is_current: boolean }

export function Settings() {
  const settings = useQuery({ queryKey: ['settings'], queryFn: () => read<Data>('/settings') })
  return (
    <>
      <PageTitle>Settings</PageTitle>
      <div className="space-y-8">
        <Part name="Platform" about="How businesses join, and what they are told. This applies to every business."><Loaded query={settings}>{(data) => <Platform data={data} />}</Loaded></Part>
        <Part name="Your sign-in" about="Only for you. Check where you are signed in, and end any sign-in you do not know."><SignInSafety /></Part>
        <Part name="Your password" about="Only for you. A new password signs you out everywhere else."><PasswordChange /></Part>
      </div>
    </>
  )
}

/** What a group of settings is for, beside the settings themselves. */
const Part = ({ name, about, children }: { name: string; about: string; children: ReactNode }) => (
  <section className="grid grid-cols-[minmax(0,1fr)] gap-x-8 gap-y-3 border-t border-rule pt-8 first:border-0 first:pt-0 lg:grid-cols-[15rem_minmax(0,1fr)]">
    <div><h2 className="text-xl">{name}</h2><p className="mt-1 text-soft">{about}</p></div>
    <div className="min-w-0">{children}</div>
  </section>
)

function Platform({ data }: { data: Data }) {
  const [v, setV] = useState({ ...data, invitation_hours: String(data.invitation_hours), expiry_warning_days: String(data.expiry_warning_days), support_email: data.support_email ?? '', support_phone: data.support_phone ?? '' })
  const save = useAct(() => api.put('/settings', { ...v, support_email: v.support_email.trim() || null, support_phone: v.support_phone.trim() || null }), 'Settings saved')
  const wrong = wrongWith(save.error)
  const problem = restOf(save.error, Object.keys(v))
  const box = (key: 'invitation_hours' | 'expiry_warning_days' | 'support_email' | 'support_phone', label: string, hint: string, numeric = false) => (
    <Field label={label} hint={hint} error={wrong(key)}>{(p) => <input {...p} className="control figures" inputMode={numeric ? 'numeric' : undefined} value={v[key]} onChange={(e) => setV({ ...v, [key]: e.target.value })} />}</Field>
  )
  return (
    <Panel>
      <form noValidate className="space-y-5" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
        {problem && <Notice tone="bad">{problem}</Notice>}
        <Check label="Businesses can ask to join on the sign-up page. You still activate each one." checked={v.sign_up_open} onChange={(sign_up_open) => setV({ ...v, sign_up_open })} />
        <div className="grid gap-4 sm:grid-cols-2">
          {box('invitation_hours', 'An invitation link lasts (hours)', 'From 1 to 720', true)}
          {box('expiry_warning_days', 'Warn before a subscription ends (days)', 'Shown to the business and counted on the overview', true)}
          {box('support_email', 'Support email', 'Shown to businesses that cannot sign in')}
          {box('support_phone', 'Support phone', 'Shown to businesses that cannot sign in')}
        </div>
        <Button type="submit" busy={save.isPending}>Save settings</Button>
      </form>
    </Panel>
  )
}

const browser = (agent: string | null) => {
  const name = /Edg\//.test(agent ?? '') ? 'Edge' : /Firefox\//.test(agent ?? '') ? 'Firefox' : /Chrome\//.test(agent ?? '') ? 'Chrome' : /Safari\//.test(agent ?? '') ? 'Safari' : 'Unknown browser'
  const on = /iPhone|iPad/.test(agent ?? '') ? 'iPhone or iPad' : /Android/.test(agent ?? '') ? 'Android' : /Windows/.test(agent ?? '') ? 'Windows' : /Mac OS/.test(agent ?? '') ? 'Mac' : /Linux/.test(agent ?? '') ? 'Linux' : null
  return on ? `${name} on ${on}` : name
}

function SignInSafety() {
  const me = useMe()
  const [settingUp, setSettingUp] = useState(false)
  const sessions = useQuery({ queryKey: ['sessions'], queryFn: () => read<Session[]>('/auth/sessions') })
  const end = useAct((id: string) => api.delete(`/auth/sessions/${id}`), 'Signed out there')
  const protectedByApp = me.data?.totp_enabled
  return (
    <div className="space-y-4">
      {protectedByApp ? <Notice tone="good">An authenticator app protects your sign-in.</Notice> : settingUp ? <Authenticator />
        : <Notice tone="warn" action={<Button look="plain" onClick={() => setSettingUp(true)}>Set up authenticator app</Button>}>Your sign-in is protected by a password only.</Notice>}
      {end.error && <Notice tone="bad">{problemOf(end.error)}</Notice>}
      <Loaded query={sessions}>{(list) => (
        <DataList label="Where you are signed in" rows={list} extra={[
          { key: 'where', label: 'Where you are signed in', render: (s) => <>{browser(s.user_agent)} {s.is_current && <Tag tone="good">This one</Tag>}</> },
          { key: 'address', label: 'Address', render: (s) => <span className="figures">{s.ip_address}</span> },
          { key: 'last', label: 'Last used', render: (s) => <When at={s.last_active_at} time /> },
          { key: 'do', label: '', numeric: true, render: (s) => !s.is_current && <Button look="plain" disabled={end.isPending} aria-label={`Sign out ${browser(s.user_agent)}`} onClick={() => end.mutate(s.id)}>Sign out</Button> },
        ]} />
      )}</Loaded>
    </div>
  )
}

const EMPTY = { current_password: '', password: '', password_confirmation: '' }

/** A new password for the administrator who is signed in. Other sign-ins of theirs end. */
function PasswordChange() {
  const [v, setV] = useState(EMPTY)
  const save = useAct(() => api.post('/auth/password', v), 'Password saved', () => setV(EMPTY))
  const wrong = wrongWith(save.error)
  const problem = restOf(save.error, Object.keys(v))
  const box = (key: keyof typeof EMPTY, label: string, complete: string, hint?: string) => (
    <Field label={label} hint={hint} error={wrong(key)}>{(p) => <input {...p} type="password" autoComplete={complete} className="control" value={v[key]} onChange={(e) => setV({ ...v, [key]: e.target.value })} />}</Field>
  )
  return (
    <Panel>
      <form noValidate className="max-w-md space-y-5" onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
        {problem && <Notice tone="bad">{problem}</Notice>}
        {box('current_password', 'Current password', 'current-password')}
        {box('password', 'New password', 'new-password', 'At least 12 characters, with letters and numbers')}
        {box('password_confirmation', 'Repeat the new password', 'new-password')}
        <Button type="submit" busy={save.isPending}>Save password</Button>
      </form>
    </Panel>
  )
}
