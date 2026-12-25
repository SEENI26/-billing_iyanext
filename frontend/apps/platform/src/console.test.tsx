import { ApiError } from '@iyanext/ui'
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
const business = { id: 5, public_code: 'X', business_name: 'Shop', owner_name: 'O', mobile: '9', email: 'o@x.test', address: 'A', district: 'D', pin_code: '1', state: 'TN', status: 'active', created_at: '2026-12-01T00:00:00Z', gst_status: 'unregistered', gstin: null, plan_id: 1, suspended_at: null, suspension_reason: null, support_access_enabled: false, industry: { id: 1, name: 'I' }, plan: { id: 1, name: 'P', user_limit: null }, users_count: 1, modules: [] }

let answers: Record<string, unknown>
beforeEach(() => {
  queryClient.clear()
  window.scrollTo = vi.fn() as never
  answers = {
    '/auth/me': me, '/businesses/5': business, '/industries': [{ id: 1, key: 'k', name: 'Corner shop', name_ta: '-', summary: '', summary_ta: '', icon: 'store', is_active: true, modules: [], document_columns: { default: ['item', 'batch'] }, widgets: [] }],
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
