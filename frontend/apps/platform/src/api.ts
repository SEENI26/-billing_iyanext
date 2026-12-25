import { ApiError, createApiClient, messageOf, translate, useToast } from '@iyanext/ui'
import { MutationCache, QueryCache, QueryClient, useMutation, type UseMutationResult, useQuery } from '@tanstack/react-query'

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

type Said = [message: string, tone: 'good' | 'bad']
/** Do something, say it is done (or how it ended), and refresh every list it may have changed. */
export function useAct<T = void>(run: (value: T) => Promise<unknown>, said: string, done?: () => void): UseMutationResult<unknown, Error, T>
export function useAct<T = void, R = unknown>(run: (value: T) => Promise<R>, said: (result: R) => Said, done?: () => void): UseMutationResult<R, Error, T>
export function useAct<T>(run: (value: T) => Promise<unknown>, said: string | ((result: never) => Said), done?: () => void) {
  const toast = useToast()
  return useMutation({
    mutationFn: async (value: T) => { const result = await run(value); await queryClient.invalidateQueries({ predicate: (q) => q.queryKey[0] !== 'me' }); return result },
    onSuccess: (result) => { const [message, tone]: Said = typeof said === 'string' ? [said, 'good'] : said(result as never); toast.show(message, tone); done?.() },
  })
}
export const problemOf = (error: unknown) => (error ? messageOf(error, translate('something_wrong')) : null)
