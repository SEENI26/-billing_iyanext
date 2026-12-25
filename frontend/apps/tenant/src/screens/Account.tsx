import { Avatar, Button, LoadError, Loading, messageOf, PageTitle, Panel, Tag, useLanguage, useToast } from '@iyanext/ui'
import { useMutation, useQuery } from '@tanstack/react-query'
import { api, read } from '../api'
import { queryClient, useMe } from '../session'
import { PasswordForm } from './ChangePassword'

interface OwnSession { id: string; ip_address: string | null; user_agent: string | null; last_active_at: string; is_current: boolean }

/** "Chrome on Windows" is enough to recognise a device. */
export function deviceName(agent: string | null, unknown: string) {
  const browser = /Edg\//.test(agent ?? '') ? 'Edge' : /OPR\//.test(agent ?? '') ? 'Opera' : /Chrome\//.test(agent ?? '') ? 'Chrome' : /Firefox\//.test(agent ?? '') ? 'Firefox' : /Safari\//.test(agent ?? '') ? 'Safari' : null
  const system = /Android/.test(agent ?? '') ? 'Android' : /iPhone|iPad/.test(agent ?? '') ? 'iOS' : /Windows/.test(agent ?? '') ? 'Windows' : /Mac OS/.test(agent ?? '') ? 'macOS' : /Linux/.test(agent ?? '') ? 'Linux' : null
  return [browser, system].filter(Boolean).join(', ') || unknown
}

export function Account() {
  const { t, date } = useLanguage()
  const me = useMe().data!
  const toast = useToast()
  const sessions = useQuery({ queryKey: ['sessions'], queryFn: () => read<OwnSession[]>('/auth/sessions') })
  const end = useMutation({
    mutationFn: (id: string) => api.delete(`/auth/sessions/${id}`),
    onSuccess: () => { toast.show(t('signed_out_there')); void queryClient.invalidateQueries({ queryKey: ['sessions'] }) },
    onError: (e) => toast.show(messageOf(e, t('something_wrong')), 'bad'),
  })
  return (
    <>
      <div className="flex items-start gap-4"><Avatar name={me.name} className="size-14 text-2xl" /><PageTitle about={[me.email, me.mobile].filter(Boolean).join(', ')}>{me.name}</PageTitle></div>
      <div className="space-y-6">
        <Panel><h2 className="mb-4 text-xl">{t('change_password')}</h2><PasswordForm /></Panel>
        <Panel>
          <h2 className="text-xl">{t('where_signed_in')}</h2>
          {sessions.isPending ? <Loading /> : sessions.error ? <LoadError error={sessions.error} onRetry={() => void sessions.refetch()} /> : (
            <ul className="mt-2 divide-y divide-rule">
              {sessions.data.map((s) => (
                <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                  <div><p className="font-medium">{deviceName(s.user_agent, t('unknown_device'))}</p><p className="figures text-soft">{date(s.last_active_at, true)}{s.ip_address && `, ${s.ip_address}`}</p></div>
                  {s.is_current ? <Tag tone="good">{t('this_device')}</Tag> : <Button look="plain" busy={end.isPending && end.variables === s.id} onClick={() => end.mutate(s.id)}>{t('sign_out_there')}</Button>}
                </li>
              ))}
            </ul>
          )}
        </Panel>
      </div>
    </>
  )
}
