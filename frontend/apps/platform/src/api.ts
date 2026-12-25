import { ApiError, createApiClient, messageOf, translate, useToast } from '@iyanext/ui'
import { MutationCache, QueryCache, QueryClient, useMutation, useQuery } from '@tanstack/react-query'

export const api = createApiClient({ baseURL: '/api/v1/platform', csrfPath: '/api/v1/platform/csrf', xsrfCookie: 'XSRF-PLATFORM', language: () => 'en', offline: () => translate('offline') })
export const read = <T,>(path: string, params?: object) => api.get<{ data: T }>(path, { params }).then((r) => r.data.data)

export interface Admin { id: number; name: string; email: string; totp_enabled: boolean; must_set_totp: boolean }

const signedOut = (error: unknown, key?: unknown) => { if (error instanceof ApiError && error.status === 401 && key !== 'me') void queryClient.invalidateQueries({ queryKey: ['me'] }) }
export const queryClient: QueryClient = new QueryClient({
  queryCache: new QueryCache({ onError: (error, query) => signedOut(error, query.queryKey[0]) }),
  mutationCache: new MutationCache({ onError: (error) => signedOut(error) }),
  defaultOptions: { queries: { staleTime: 10_000, retry: (count, error) => count < 2 && (!(error instanceof ApiError) || error.status === 0 || error.status >= 500) } },
})

export const useMe = () => useQuery({ queryKey: ['me'], queryFn: () => read<Admin>('/auth/me') })

/** Do something, say it is done, and refresh every list it may have changed. */
export function useAct<T = void>(run: (value: T) => Promise<unknown>, said: string, done?: () => void) {
  const toast = useToast()
  return useMutation({
    mutationFn: async (value: T) => { await run(value); await queryClient.invalidateQueries({ predicate: (q) => q.queryKey[0] !== 'me' }) },
    onSuccess: () => { toast.show(said); done?.() },
  })
}
export const problemOf = (error: unknown) => (error ? messageOf(error, translate('something_wrong')) : null)
