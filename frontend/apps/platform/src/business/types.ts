import { ApiError } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { read } from '../api'
import type { State } from '../screens/parts'

export interface BusinessModule { key: string; name: string; description: string | null; group: string; needs: string[]; is_core: boolean; is_active: boolean; is_built: boolean; requires_gstin: boolean; chosen: boolean; offered: boolean; working: boolean }
export interface Invitation { id: number; name: string; email: string; mobile: string | null; login_id: string | null; language: 'en' | 'ta'; is_owner: boolean; expires_at: string | null; sent_at: string | null; state: string; role: { id: number; name: string } | null }
export type LimitKey = 'users' | 'storage_mb' | 'products' | 'customers'
export const LIMITS: [key: LimitKey, name: string, plan: 'user_limit' | 'storage_limit_mb' | 'product_limit' | 'customer_limit'][] = [
  ['users', 'Users', 'user_limit'], ['products', 'Products', 'product_limit'], ['customers', 'Customers', 'customer_limit'], ['storage_mb', 'Storage in MB', 'storage_limit_mb'],
]
export interface Plan { id: number; key: string; name: string; trial_days: number; user_limit: number | null; storage_limit_mb: number | null; product_limit: number | null; customer_limit: number | null; includes_all_modules: boolean; is_default: boolean; is_active: boolean; modules: string[] }

export interface Profile {
  business_name: string; owner_name: string; mobile: string; email: string; address: string; state_id: number | null; district: string; pin_code: string
  gst_status: 'registered' | 'composition' | 'unregistered'; gstin: string | null; financial_year_start_month: number; language: 'en' | 'ta'
  business_code: string | null; timezone: string; currency: string
}
export type Step = 'industry' | 'modules' | 'owner' | 'subscription'
export interface Detail extends Profile {
  id: number; public_code: string; business_code: string; state_id: number; status: 'draft' | 'pending' | 'active' | 'suspended' | 'archived'; state: State; region: string; created_via: string; created_at: string
  activated_at: string | null; suspended_at: string | null; suspension_reason: string | null; archived_at: string | null; support_access_enabled: boolean; has_logo: boolean
  industry: { id: number; key: string; name: string } | null
  subscription: { plan: { id: number; name: string }; starts_on: string | null; trial_days: number; trial_ends_on: string | null; ends_on: string | null } | null
  periods: { plan: string; starts_on: string | null; trial_ends_on: string | null; ends_on: string | null; is_current: boolean | null; created_at: string }[]
  usage: Record<LimitKey, { used: number; limit: number | null }>
  users_count: number; owner: Invitation | null; checklist: Record<Step, string | null> | null; modules: BusinessModule[]
}

export const useBusiness = (id: string | undefined) => useQuery({ queryKey: ['business', id], enabled: id !== undefined, queryFn: () => read<Detail>(`/businesses/${id}`) })
export const usePlans = () => useQuery({ queryKey: ['plans'], queryFn: () => read<Plan[]>('/plans') })
export const useOptions = () => useQuery({ queryKey: ['business-options'], staleTime: Infinity, queryFn: () => read<{ states: { id: number; gst_code: string; name: string }[]; currencies: { key: string; name: string }[]; timezones: string[] }>('/business-options') })

/** What the server says is wrong with one box. Limits come as "limits.users". */
export const wrongWith = (error: unknown) => (key: string) => (error instanceof ApiError ? error.errors[key]?.[0] : undefined)
/** The message to show above a form: none when every complaint already stands beside its box. */
export const restOf = (error: unknown, boxes: readonly string[]) => {
  if (!error) return null
  if (!(error instanceof ApiError)) return 'Something went wrong. Please try again.'
  const keys = Object.keys(error.errors)
  const loose = keys.find((k) => !boxes.includes(k))
  return loose ? error.errors[loose]![0]! : keys.length ? null : error.message
}
/** Today where this browser is, as the server writes dates. */
export const today = () => new Date().toLocaleDateString('en-CA')
