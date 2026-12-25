import { ApiError, type EffectiveConfig, type Language } from '@iyanext/ui'
import { MutationCache, QueryCache, QueryClient, useQuery } from '@tanstack/react-query'
import { api, read } from './api'

export interface Me { id: number; name: string; email: string | null; mobile: string | null; language: Language; must_change_password: boolean; email_verified: boolean }

/** Answers that mean "this person cannot be in the app right now". */
const SHUT_OUT = ['unauthenticated', 'tenant_suspended', 'trial_ended', 'password_change_required']

function noticeShutOut(error: unknown, key?: unknown) {
  if (error instanceof ApiError && SHUT_OUT.includes(error.code) && key !== 'me') void queryClient.invalidateQueries({ queryKey: ['me'] })
}

export const queryClient: QueryClient = new QueryClient({
  queryCache: new QueryCache({ onError: (error, query) => noticeShutOut(error, query.queryKey[0]) }),
  mutationCache: new MutationCache({ onError: (error) => noticeShutOut(error) }),
  defaultOptions: { queries: { staleTime: 30_000, retry: (count, error) => count < 2 && (!(error instanceof ApiError) || error.status === 0 || error.status >= 500) } },
})

export const useMe = () => useQuery({ queryKey: ['me'], queryFn: () => read<Me>('/auth/me'), refetchOnWindowFocus: 'always' })
export const useConfig = () => useQuery({ queryKey: ['config'], queryFn: () => read<EffectiveConfig>('/tenant/config') })

/** For screens inside the shell, where the configuration has always loaded. */
export function useApp() {
  const config = useConfig().data!
  return { config, can: (permission: string) => config.permissions.includes(permission) }
}

export const refreshConfig = () => Promise.all([queryClient.invalidateQueries({ queryKey: ['config'] }), queryClient.invalidateQueries({ queryKey: ['settings'] })])

export async function signOut() {
  await api.post('/auth/logout').catch(() => undefined)
  queryClient.clear()
  location.assign('/login')
}
