import { Button, LoadError, Loading, messageOf, Notice, useLanguage } from '@iyanext/ui'
import { useMutation, useQuery } from '@tanstack/react-query'
import { ArrowRight } from 'lucide-react'
import { api, read } from '../api'
import { signOut } from '../session'
import { SignInFrame } from './sign-in/SignInFrame'

interface Choice { code: string; name: string; problem: { code: string; message: string } | null }

export const useBusinesses = () => useQuery({ queryKey: ['businesses'], queryFn: () => read<Choice[]>('/auth/businesses'), staleTime: 0 })

/** For people who work in more than one business. */
export function ChooseBusiness({ onCancel }: { onCancel?: () => void }) {
  const { t } = useLanguage()
  return (
    <SignInFrame title={t('choose_business')} about={t('choose_business_about')} foot={onCancel ? <Button look="quiet" onClick={onCancel}>{t('back')}</Button> : <Button look="quiet" onClick={() => void signOut()}>{t('sign_out')}</Button>}>
      <BusinessList />
    </SignInFrame>
  )
}

/** Only the server knows which businesses are theirs, and it checks the one chosen. */
export function BusinessList({ current, onStay }: { current?: string; onStay?: () => void }) {
  const { t } = useLanguage()
  const businesses = useBusinesses()
  // A fresh page, so nothing of the business before stays in it.
  const choose = useMutation({ mutationFn: (code: string) => api.post('/auth/businesses/select', { code }), onSuccess: () => location.assign('/') })
  return (
    <>
      {choose.error && <div className="mb-4"><Notice tone="bad">{messageOf(choose.error, t('something_wrong'))}</Notice></div>}
      {businesses.isPending ? <Loading /> : businesses.error ? <LoadError error={businesses.error} onRetry={() => void businesses.refetch()} /> : (
        <ul className="space-y-2.5">
          {businesses.data.map(({ code, name, problem }) => (
            <li key={code}>
              <button type="button" disabled={problem !== null || choose.isPending} aria-current={code === current || undefined} onClick={() => (code === current && onStay ? onStay() : choose.mutate(code))}
                className="flex min-h-14 w-full items-center justify-between gap-3 rounded-control border border-rule px-4 py-3 text-left enabled:hover:border-carbon enabled:hover:bg-carbon-wash aria-[current]:border-carbon disabled:bg-desk">
                <span className="min-w-0"><span className="block break-words font-semibold">{name}</span>{code === current ? <span className="block text-soft">{t('open_now')}</span> : problem && <span className="block text-soft">{problem.message}</span>}</span>
                {!problem && <ArrowRight size={20} aria-hidden className="shrink-0 text-carbon" />}
              </button>
            </li>
          ))}
        </ul>
      )}
    </>
  )
}
