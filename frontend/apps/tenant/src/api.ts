import { createApiClient, currentLanguage, translate } from '@iyanext/ui'

export const api = createApiClient({ baseURL: '/api/v1', csrfPath: '/sanctum/csrf-cookie', xsrfCookie: 'XSRF-TOKEN', language: currentLanguage, offline: () => translate('offline') })

/** Unwraps the `data` every endpoint answers with. */
export const read = <T,>(path: string, params?: object) => api.get<{ data: T }>(path, { params }).then((r) => r.data.data)
