import axios, { type AxiosInstance, type InternalAxiosRequestConfig, isAxiosError } from 'axios'

/** Every failed request arrives as one of these. */
export class ApiError extends Error {
  constructor(message: string, readonly status: number, readonly code: string, readonly errors: Record<string, string[]> = {}) {
    super(message)
  }
}

interface Options { baseURL: string; csrfPath: string; xsrfCookie: string; language: () => string; offline: () => string; headers?: (url?: string) => Record<string, string> }

export function createApiClient({ baseURL, csrfPath, xsrfCookie, language, offline, headers }: Options): AxiosInstance {
  const client = axios.create({ baseURL, withCredentials: true, withXSRFToken: true, xsrfCookieName: xsrfCookie, xsrfHeaderName: 'X-XSRF-TOKEN', headers: { Accept: 'application/json' } })
  const refreshToken = () => axios.get(csrfPath, { withCredentials: true })

  client.interceptors.request.use(async (config) => {
    config.headers.set({ 'Accept-Language': language(), ...headers?.(config.url) })
    if (config.method !== 'get' && !document.cookie.includes(`${xsrfCookie}=`)) await refreshToken().catch(() => undefined)
    return config
  })

  client.interceptors.response.use(undefined, async (error: unknown) => {
    if (!isAxiosError(error)) throw error
    const response = error.response
    const config = error.config as (InternalAxiosRequestConfig & { retried?: boolean }) | undefined

    // The security token ran out: fetch a new one and try once more.
    if (response?.status === 419 && config && !config.retried) {
      config.retried = true
      await refreshToken()
      return client(config)
    }
    const body = response?.data as { message?: string; code?: string; errors?: Record<string, string[]> } | undefined
    throw new ApiError(body?.message ?? offline(), response?.status ?? 0, body?.code ?? 'offline', body?.errors ?? {})
  })

  return client
}
