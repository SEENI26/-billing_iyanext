import { ApiError, type EffectiveConfig, type Language, setRegion } from '@iyanext/ui'
import { MutationCache, QueryCache, QueryClient, useQuery } from '@tanstack/react-query'
import { api, page, read } from './api'

export interface Me { id: number; name: string; email: string | null; mobile: string | null; login_id: string | null; language: Language; must_change_password: boolean; email_verified: boolean
  business: { public_code: string; business_name: string } | null; must_choose_business: boolean; can_switch_business: boolean }

/** Answers that mean "this person cannot be in the app right now". */
const SHUT_OUT = ['unauthenticated', 'password_change_required', 'choose_business', 'business_changed', 'business_not_active', 'tenant_suspended', 'business_archived', 'subscription_not_started', 'trial_ended', 'subscription_expired']

function noticeShutOut(error: unknown, key?: unknown) {
  if (error instanceof ApiError && SHUT_OUT.includes(error.code) && key !== 'me') void queryClient.invalidateQueries({ queryKey: ['me'] })
}

export const queryClient: QueryClient = new QueryClient({
  queryCache: new QueryCache({ onError: (error, query) => noticeShutOut(error, query.queryKey[0]) }),
  mutationCache: new MutationCache({ onError: (error) => noticeShutOut(error) }),
  defaultOptions: { queries: { staleTime: 30_000, retry: (count, error) => count < 2 && (!(error instanceof ApiError) || error.status === 0 || error.status >= 500) } },
})

export const useMe = () => useQuery({ queryKey: ['me'], queryFn: () => read<Me>('/auth/me'), refetchOnWindowFocus: 'always' })
export const useConfig = () => useQuery({ queryKey: ['config'], queryFn: async () => {
  const config = await read<EffectiveConfig>('/tenant/config')
  setRegion(config.business)
  return config
} })

/** For screens inside the shell, where the configuration has always loaded. */
export function useApp() {
  const config = useConfig().data!
  return { config, can: (permission: string) => config.permissions.includes(permission) }
}

export const refreshConfig = () => Promise.all([queryClient.invalidateQueries({ queryKey: ['config'] }), queryClient.invalidateQueries({ queryKey: ['settings'] })])

/** One page, one business: when another tab has changed it, start again rather than show one and save into the other. */
export function stayIn(me: Me) {
  const now = me.business?.public_code
  if (page.business && now && now !== page.business) location.assign('/')
  else page.business = now
}

export async function signOut() {
  await api.post('/auth/logout').catch(() => undefined)
  queryClient.clear()
  location.assign('/login')
}
