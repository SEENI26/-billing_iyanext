import { createApiClient, currentLanguage, translate } from '@iyanext/ui'

/** The business this page was opened for. Another tab may have changed to a different one since; the server then refuses rather than mix them. */
export const page: { business?: string } = {}

export const api = createApiClient({ baseURL: '/api/v1', csrfPath: '/sanctum/csrf-cookie', xsrfCookie: 'XSRF-TOKEN', language: currentLanguage, offline: () => translate('offline'), headers: (url): Record<string, string> => (page.business && url !== '/auth/me' ? { 'X-Business': page.business } : {}) })

/** Unwraps the `data` every endpoint answers with. */
export const read = <T,>(path: string, params?: object) => api.get<{ data: T }>(path, { params }).then((r) => r.data.data)
