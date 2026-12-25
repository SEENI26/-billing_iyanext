import { ApiError, useToast } from '@iyanext/ui'
import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { beforeEach, expect, it, vi } from 'vitest'
import { api, queryClient } from './api'
import { App } from './App'

const me = { id: 1, name: 'Admin', email: 'a@example.test', totp_enabled: true, must_set_totp: false }
const column = (key: string) => ({ key, label: key, label_ta: '-', is_numeric: false })
const field = (id: number, label: string) => ({ id, entity: 'product', key: label, type: 'text', label, label_ta: '-', options: null, rules: null, unit: null, is_required: false, is_locked: false, sort_order: id })
const module = (key: string, more: object) => ({ id: 1, key, name: key, name_ta: '-', description: '', description_ta: '', group: 'products', is_core: false, is_active: true, requires_gstin: false, capabilities: [], needs: [], columns: [], widgets: [], fields: [], ...more })
const mod = (key: string, more: object = {}) => ({ key, name: key, description: null, group: 'products', needs: [], is_core: false, is_active: true, is_built: true, requires_gstin: false, chosen: false, offered: true, working: true, ...more })
const usage = Object.fromEntries(['users', 'storage_mb', 'products', 'customers'].map((k) => [k, { used: 1, limit: k === 'users' ? 5 : null }]))
const business = {
  id: 5, public_code: 'X', business_code: 'SHOP-1', business_name: 'Shop', owner_name: 'O', mobile: '9', email: 'o@x.test', address: 'A', district: 'D', pin_code: '1', state_id: 1, region: 'TN', status: 'active', state: 'active', created_via: 'platform', created_at: '2026-12-01T00:00:00Z',
  gst_status: 'unregistered', gstin: null, financial_year_start_month: 4, language: 'en', timezone: 'Asia/Kolkata', currency: 'INR', activated_at: '2026-12-02T00:00:00Z', suspended_at: null, suspension_reason: null, archived_at: null, support_access_enabled: false, has_logo: false,
  industry: { id: 1, key: 'k', name: 'I' }, subscription: { plan: { id: 1, name: 'P' }, starts_on: '2026-12-02', trial_days: 0, trial_ends_on: null, ends_on: null }, periods: [], usage, users_count: 1, owner: null, checklist: null, modules: [mod('home', { is_core: true, chosen: true }), mod('batches'), mod('medicine', { needs: ['batches'] })],
}
const plan = { id: 1, key: 'p', name: 'P', trial_days: 14, user_limit: 5, storage_limit_mb: null, product_limit: 100, customer_limit: null, includes_all_modules: true, is_default: true, is_active: true, modules: [] }

let answers: Record<string, unknown>
beforeEach(() => {
  queryClient.clear()
  window.scrollTo = vi.fn() as never
  answers = {
    '/auth/me': me, '/businesses/5': business, '/plans': [plan], '/business-options': { states: [{ id: 1, gst_code: '33', name: 'Tamil Nadu' }], currencies: [{ key: 'INR', name: 'Indian rupee' }], timezones: ['Asia/Kolkata'] }, '/industries': [{ id: 1, key: 'k', name: 'Corner shop', name_ta: '-', summary: '', summary_ta: '', icon: 'store', is_active: true, modules: [], document_columns: { default: ['item', 'batch'] }, widgets: [] }],
    '/modules': [module('base', { is_core: true, columns: [column('item')], fields: [field(1, 'Item name')] }), module('batches', { columns: [column('batch')], fields: [field(2, 'Batch number')] }), module('medicine', { needs: ['batches'], fields: [field(3, 'Composition')] })],
  }
  vi.spyOn(api, 'get').mockImplementation(async (path: string) => {
    if (answers[path] instanceof ApiError) throw answers[path]
    return { data: { data: answers[path], capabilities: [], document_types: [] } }
  })
})
const open = (path: string) => render(<QueryClientProvider client={queryClient}><MemoryRouter initialEntries={[path]}><App /></MemoryRouter></QueryClientProvider>)

it('asks for the authenticator code only after the password is right', async () => {
  answers['/auth/me'] = new ApiError('Sign in', 401, 'unauthenticated')
  const post = vi.spyOn(api, 'post').mockRejectedValueOnce(new ApiError('Code', 422, 'totp_required')).mockResolvedValueOnce({ data: { data: me } })
  open('/plans')
  await userEvent.type(await screen.findByLabelText('Email'), 'a@example.test')
  await userEvent.type(screen.getByLabelText('Password'), 'long-password-1')
  expect(screen.queryByLabelText(/Code from/)).toBeNull()
  await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
  await userEvent.type(await screen.findByLabelText(/Code from/), '123456')
  await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
  expect(await screen.findByRole('navigation', { name: 'Console' })).toBeInTheDocument()
  expect(post).toHaveBeenLastCalledWith('/auth/login', expect.objectContaining({ code: '123456' }))
})

it('shows how many businesses are in each state, and opens that list', async () => {
  answers['/overview'] = { states: [{ state: 'pending', total: 3 }, { state: 'expired', total: 0 }], total: 3, ending_soon: { days: 14, total: 1 }, sign_ups: [{ date: '2026-12-25', total: 3 }], industries: [] }
  answers['/businesses'] = [{ ...business, business_code: 'SHOP-1', state: 'pending', ends_on: null, industry: 'Solar', plan: 'P', modules_count: 12 }]
  answers['/plans'] = []
  vi.mocked(api.get).mockImplementation(async (path: string) => ({ data: { data: answers[path], meta: { page: 1, pages: 1, total: 1 } } }))
  open('/')
  expect(await screen.findByRole('link', { name: 'Ending within 14 days' })).toHaveAttribute('href', '/businesses?state=ending_soon')
  expect(screen.queryByRole('link', { name: 'Expired' })).toBeNull()
  await userEvent.click(screen.getByRole('link', { name: 'Waiting for activation' }))
  expect(await screen.findByRole('cell', { name: 'SHOP-1' })).toBeInTheDocument()
  expect(api.get).toHaveBeenCalledWith('/businesses', { params: { state: 'pending' } })
})

it('will not suspend a business without a reason', async () => {
  const post = vi.spyOn(api, 'post').mockResolvedValue({})
  open('/businesses/5')
  await userEvent.click(await screen.findByRole('button', { name: 'Suspend' }))
  const dialog = within(await screen.findByRole('dialog'))
  await userEvent.click(dialog.getByRole('button', { name: 'Suspend' }))
  expect(dialog.getByText(/Write a reason/)).toBeVisible()
  expect(post).not.toHaveBeenCalled()
  await userEvent.type(dialog.getByLabelText('Reason'), 'Unpaid dues')
  await userEvent.click(dialog.getByRole('button', { name: 'Suspend' }))
  await waitFor(() => expect(post).toHaveBeenCalledWith('/businesses/5/suspend', { reason: 'Unpaid dues' }))
})

it('previews the product form and bill as modules are switched on, with what they need', async () => {
  open('/industries')
  await userEvent.click(await screen.findByRole('button', { name: 'Edit Corner shop' }))
  const form = within(screen.getByRole('region', { name: 'Product form preview' }))
  expect(form.queryByLabelText(/Batch number/)).toBeNull()
  expect(screen.queryByRole('columnheader', { name: 'batch' })).toBeNull()
  await userEvent.selectOptions(screen.getByRole('combobox', { name: 'medicine' }), 'on')
  expect(form.getByLabelText(/Composition/)).toBeInTheDocument()
  expect(form.getByLabelText(/Batch number/)).toBeInTheDocument()
  expect(screen.getByRole('columnheader', { name: 'batch' })).toBeInTheDocument()
  expect(screen.getByRole('combobox', { name: 'batches' })).toBeDisabled()
})

const draft = { ...business, status: 'draft', state: 'draft', activated_at: null, subscription: null, owner: null, checklist: { industry: null, modules: null, owner: 'Add the owner.', subscription: 'Choose a plan.' } }

it('switches on what a module needs, and says why one cannot be switched off', async () => {
  const put = vi.spyOn(api, 'put').mockResolvedValue({})
  open('/businesses/5?tab=modules')
  await userEvent.click(await screen.findByRole('switch', { name: 'medicine' }))
  expect(screen.getByRole('switch', { name: 'batches' })).toBeChecked()
  expect(screen.getByText(/medicine needs batches, so it was switched on too/)).toBeInTheDocument()
  await userEvent.click(screen.getByRole('switch', { name: 'batches' }))
  expect(screen.getByRole('switch', { name: 'batches' })).toBeChecked()
  expect(screen.getByText(/batches is needed by medicine/)).toBeInTheDocument()
  expect(put).not.toHaveBeenCalled()
  await userEvent.click(screen.getByRole('button', { name: 'Save modules' }))
  await waitFor(() => expect(put).toHaveBeenCalledWith('/businesses/5/modules', { modules: ['medicine', 'batches'] }))
})

it('picks a draft up at its first unfinished step, and will not activate it before it is complete', async () => {
  answers['/businesses/5'] = draft
  open('/businesses/5/setup')
  expect(await screen.findByRole('link', { name: /Owner/, current: 'step' })).toBeInTheDocument()
  expect(screen.getByLabelText(/^Email/)).toHaveValue('o@x.test')
  await userEvent.click(screen.getByRole('link', { name: /Review/ }))
  expect(await screen.findByRole('link', { name: 'Choose a plan.' })).toHaveAttribute('href', '/businesses/5/setup/subscription')
  expect(screen.getByRole('button', { name: 'Activate and invite the owner' })).toBeDisabled()
})

it('says so when the business is open but the invitation did not go out', async () => {
  answers['/businesses/5'] = { ...draft, status: 'pending', state: 'pending', checklist: { industry: null, modules: null, owner: null, subscription: null } }
  const post = vi.spyOn(api, 'post').mockImplementation(async () => { answers['/businesses/5'] = business; return { data: { data: { email_sent: false } } } })
  open('/businesses/5/setup/review')
  await userEvent.click(await screen.findByRole('button', { name: 'Activate and invite the owner' }))
  await waitFor(() => expect(useToast.getState().message).toMatch(/invitation could not be emailed/))
  expect(post.mock.calls.map(([path]) => path)).toEqual(['/businesses/5/activate'])
  expect(await screen.findByRole('tab', { name: 'Users' })).toBeInTheDocument()
})

it('makes a draft from the first step, and puts complaints beside their boxes', async () => {
  const post = vi.spyOn(api, 'post').mockRejectedValueOnce(new ApiError('Check', 422, 'invalid', { mobile: ['Enter a 10-digit Indian mobile number.'] })).mockResolvedValue({ data: { data: { id: 5 } } })
  answers['/businesses/5'] = { ...draft, industry: null }
  open('/businesses/new')
  await userEvent.type(await screen.findByLabelText('Business name'), 'Shop')
  await userEvent.click(screen.getByRole('button', { name: 'Save and continue' }))
  expect(await screen.findByLabelText('Mobile')).toHaveAccessibleDescription(/10-digit/)
  await userEvent.click(screen.getByRole('button', { name: 'Save and continue' }))
  expect(await screen.findByRole('link', { name: /Industry/, current: 'step' })).toBeInTheDocument()
  expect(post).toHaveBeenLastCalledWith('/businesses', expect.objectContaining({ business_name: 'Shop', business_code: null, currency: 'INR' }))
})

it('takes the limits of the plan chosen, and sends an empty one as no limit', async () => {
  answers['/businesses/5'] = draft
  const put = vi.spyOn(api, 'put').mockResolvedValue({})
  open('/businesses/5/setup/subscription')
  expect(await screen.findByLabelText('Users')).toHaveValue('5')
  await userEvent.clear(screen.getByLabelText('Products'))
  await userEvent.click(screen.getByRole('button', { name: 'Save and continue' }))
  await waitFor(() => expect(put).toHaveBeenCalledWith('/businesses/5/subscription', { plan_id: 1, starts_on: null, ends_on: null, trial_days: '14', limits: { users: '5', products: null, customers: null, storage_mb: null } }))
})

it('saves a new password from the settings page and clears the form', async () => {
  answers['/settings'] = { sign_up_open: true, invitation_hours: 72, expiry_warning_days: 7, support_email: null, support_phone: null }
  answers['/auth/sessions'] = []
  const post = vi.spyOn(api, 'post').mockResolvedValue({ data: { data: me } })
  open('/settings')
  const user = userEvent.setup()
  await user.type(await screen.findByLabelText('Current password'), 'OldPassword123')
  await user.type(screen.getByLabelText('New password'), 'NewPassword12345')
  await user.type(screen.getByLabelText('Repeat the new password'), 'NewPassword12345')
  await user.click(screen.getByRole('button', { name: 'Save password' }))
  await waitFor(() => expect(post).toHaveBeenCalledWith('/auth/password', { current_password: 'OldPassword123', password: 'NewPassword12345', password_confirmation: 'NewPassword12345' }))
  await waitFor(() => expect(screen.getByLabelText('Current password')).toHaveValue(''))
})
