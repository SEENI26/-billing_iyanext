import { ApiError, type EffectiveConfig } from '@iyanext/ui'
import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { beforeEach, expect, it, vi } from 'vitest'
import { api } from './api'
import { App } from './App'
import { type Me, queryClient } from './session'

const me: Me = { id: 1, name: 'Meena', email: 'meena@example.test', mobile: null, language: 'en', must_change_password: false, email_verified: true }
const column = { key: 'product', label: 'Product', label_ta: 'பொருள்', is_numeric: false }
const config: EffectiveConfig = {
  version: '1.1', modules: [], capabilities: [], widgets: [], permissions: ['settings.view', 'settings.edit'],
  menu: [
    { screen: 'settings.fields', label: 'Fields', label_ta: 'புலங்கள்', group: 'settings', icon: 'list' },
    { screen: 'not_built_yet', label: 'Not built yet', label_ta: '-', group: 'sell', icon: 'cart' },
  ],
  fields: { product: [], customer: [], supplier: [], document: [], document_line: [] },
  document_columns: { invoice: [column] }, document_types: [{ key: 'invoice', label: 'Invoice', label_ta: 'பில்' }],
  business: { name: 'Meena Stores', status: 'active', trial_ends_at: null, has_logo: false },
}
const signedOut = new ApiError('Sign in first', 401, 'unauthenticated', {})

type Answer = unknown | (() => unknown)
let answers: Record<string, Answer>
beforeEach(() => {
  queryClient.clear()
  window.scrollTo = vi.fn() as never
  answers = { '/auth/me': me, '/tenant/config': config, '/settings/modules': [], '/settings/fields': [] }
  vi.spyOn(api, 'get').mockImplementation(async (path: string) => {
    const answer = typeof answers[path] === 'function' ? (answers[path] as () => unknown)() : answers[path]
    if (answer instanceof ApiError) throw answer
    return { data: { data: answer } }
  })
})
const open = (path = '/') => render(<QueryClientProvider client={queryClient}><MemoryRouter initialEntries={[path]}><App /></MemoryRouter></QueryClientProvider>)

it('leaves out of the menu what has no screen yet', async () => {
  open()
  const menu = (await screen.findAllByRole('navigation'))[0]!
  expect(within(menu).queryByRole('link', { name: 'Fields' })).toBeNull()
  await userEvent.click(within(menu).getByRole('link', { name: 'Settings' }))
  expect(await screen.findByRole('heading', { level: 1, name: 'Fields' })).toBeVisible()
  expect(within(menu).getByRole('link', { name: 'Fields' })).toHaveAttribute('aria-current', 'page')
  expect(screen.queryByText('Not built yet')).toBeNull()
})

it('will not open a screen the server did not offer', async () => {
  open('/settings/users')
  expect(await screen.findByRole('heading', { name: 'Your setup' })).toBeVisible()
})

it('explains a suspended business', async () => {
  answers['/auth/me'] = new ApiError('This business is suspended.', 403, 'tenant_suspended', {})
  open()
  expect(await screen.findByRole('alert')).toHaveTextContent('This business is suspended.')
  expect(screen.getByRole('button', { name: 'Sign out' })).toBeEnabled()
})

it('shows the notice when a business is suspended while in use', async () => {
  open()
  await screen.findByRole('heading', { name: 'Your setup' })
  const suspended = new ApiError('This business is suspended.', 403, 'tenant_suspended', {})
  answers['/auth/me'] = answers['/settings/fields'] = suspended
  await userEvent.click(screen.getByRole('link', { name: 'Settings' }))
  expect(await screen.findByText('This account cannot be opened now')).toBeVisible()
})

it('sends a signed-out visitor to sign in, and a new member of staff to choose a password', async () => {
  answers['/auth/me'] = signedOut
  const view = open('/settings/fields')
  expect(await screen.findByRole('heading', { name: 'Sign in to Your Business' })).toBeVisible()
  view.unmount()

  queryClient.clear()
  answers['/auth/me'] = { ...me, must_change_password: true }
  open()
  expect(await screen.findByRole('heading', { name: 'Choose a new password' })).toBeVisible()
})

it('tells someone who is shut out why, and lets them try again or sign out', async () => {
  answers['/auth/me'] = new ApiError('This business account is not active.', 403, 'tenant_inactive', {})
  open()
  expect(await screen.findByRole('alert')).toHaveTextContent('This business account is not active.')
  expect(screen.getByRole('button', { name: 'Sign out' })).toBeVisible()
  answers['/auth/me'] = me
  await userEvent.click(screen.getByRole('button', { name: 'Try again' }))
  expect(await screen.findByRole('navigation', { name: 'Menu' })).toBeInTheDocument()
})

it('says what is missing, then why the server refused, in the chosen language', async () => {
  answers['/auth/me'] = signedOut
  let refuse!: (reason: ApiError) => void
  const post = vi.spyOn(api, 'post').mockImplementation(() => new Promise((_, reject) => { refuse = reject }))
  open('/login')
  await userEvent.click(await screen.findByRole('button', { name: 'Sign In' }))
  expect(await screen.findByText('Enter your password to sign in')).toBeVisible()
  await userEvent.click(screen.getByRole('button', { name: 'தமிழ்' }))
  expect(await screen.findByText('உள்நுழைய கடவுச்சொல்லை உள்ளிடவும்')).toBeVisible()
  expect(post).not.toHaveBeenCalled()
  await userEvent.click(screen.getByRole('button', { name: 'English' }))

  await userEvent.type(screen.getByLabelText('Email or mobile number'), 'meena@example.test')
  await userEvent.type(screen.getByLabelText('Password'), 'wrong-one-1')
  await userEvent.click(screen.getByRole('button', { name: 'Sign In' }))
  expect(await screen.findByRole('button', { name: 'Signing in' })).toBeDisabled()
  expect(post).toHaveBeenCalledWith('/auth/login', { login: 'meena@example.test', password: 'wrong-one-1', remember: false })
  refuse(new ApiError('Check', 422, 'validation_failed', { login: ['The sign-in details are not correct.'] }))
  expect(await screen.findByRole('alert')).toHaveTextContent('The sign-in details are not correct.')
  expect(screen.getByLabelText('Password')).toHaveFocus()
  expect(screen.getByRole('button', { name: 'Sign In' })).toBeEnabled()
})

it('offers registration unless the platform has closed it', async () => {
  answers['/auth/me'] = signedOut
  answers['/about'] = new ApiError('Not found.', 404, 'not_found', {})
  const view = open('/login')
  expect(await screen.findByRole('link', { name: 'Register your business' })).toHaveAttribute('href', '/register')
  view.unmount()

  queryClient.clear()
  answers['/about'] = { sign_up_open: false, support_email: 'help@example.test', support_phone: null }
  open('/login')
  expect(await screen.findByText('Business access is provided by your IYANEXT administrator.')).toBeVisible()
  expect(screen.getByRole('link', { name: 'help@example.test' })).toBeVisible()
  expect(screen.queryByRole('link', { name: 'Register your business' })).toBeNull()
})

it('asks for a GSTIN only from a GST-registered business, and keeps the state in step with it', async () => {
  answers = {
    '/auth/me': signedOut, '/states': [{ id: 7, gst_code: '33', name: 'Tamil Nadu', name_ta: 'தமிழ்நாடு' }],
    '/industries': [{ key: 'any', name: 'Any shop', name_ta: '-', summary: 'Sells things', summary_ta: '-', icon: 'store', modules: [], columns: [column, { key: 'batch', label: 'Batch', label_ta: '-', is_numeric: false }] }],
  }
  const post = vi.spyOn(api, 'post').mockRejectedValue(new ApiError('Check', 422, 'validation_failed', { email: ['Already registered'] }))
  open('/register')
  await userEvent.click(await screen.findByRole('button', { name: 'Continue' }))
  expect(await screen.findAllByText('Fill this in')).not.toHaveLength(0)

  for (const [label, value] of [['Business name', 'Meena Stores'], ["Owner's name", 'Meena'], ['Mobile number', '98765 43210'], ['Email', 'm@example.test'], ['Password', 'secret123'], ['Repeat the password', 'secret123']] as const) {
    await userEvent.type(screen.getByLabelText(label), value)
  }
  await userEvent.click(screen.getByRole('button', { name: 'Continue' }))
  expect(await screen.findByText('What kind of business is it?')).toBeVisible()
  expect(screen.queryByRole('columnheader', { name: 'Batch' })).toBeNull()
  await userEvent.click(screen.getByRole('radio', { name: 'Any shop' }))
  expect(screen.getByRole('columnheader', { name: 'Batch' })).toBeVisible()

  await userEvent.type(screen.getByLabelText('Address'), '1 Main Road')
  await userEvent.type(screen.getByLabelText('District'), 'Madurai')
  await userEvent.type(screen.getByLabelText('PIN code'), '625001')
  await userEvent.click(screen.getByRole('button', { name: 'Continue' }))
  expect(await screen.findByText('Enter the 15 character GSTIN from your certificate')).toBeVisible()
  await userEvent.type(screen.getByLabelText('GSTIN'), '33')
  await waitFor(() => expect(screen.getByLabelText('State')).toHaveValue('7'))

  await userEvent.click(screen.getByRole('radio', { name: 'Not registered' }))
  expect(screen.queryByLabelText('GSTIN')).toBeNull()
  await userEvent.click(screen.getByRole('button', { name: 'Continue' }))
  await userEvent.click(await screen.findByRole('button', { name: 'Create my business' }))

  // The server's complaint is about step 1, so that is where the person lands.
  expect(await screen.findByText('Already registered')).toBeVisible()
  expect(post).toHaveBeenCalledWith('/register', expect.objectContaining({ industry: 'any', state_id: 7, gst_status: 'unregistered', invoice_start: 1, prices_include_tax: false }))
})

const stock = (rows: [string, string, 'low' | 'out'][], more: object = {}) => ({ data: rows.map(([name, quantity, status], id) => ({ id, name, code: null, unit: 'Kg', quantity, status, min_stock: '5' })), meta: { page: 1, pages: 1, total: rows.length, ...more } })
const shop = (permissions: string[]) => ({ ...config, permissions, menu: [...config.menu, { screen: 'stock', label: 'Stock', label_ta: 'இருப்பு', group: 'stock', icon: 'boxes' }] })

it('shows what is short on Home, each product once, with the figures the server gave', async () => {
  answers['/tenant/config'] = shop(['stock.view', 'stock.approve'])
  const get = vi.mocked(api.get)
  const usual = get.getMockImplementation()!
  get.mockImplementation(async (path: string, options?: { params?: unknown }) => {
    if (path === '/stock/adjustments') return { data: stock([], { total: 3 }) }
    if (path !== '/stock') return usual(path)
    // The server counts what is out as low too.
    const answer = { low: stock([['Dal', '2', 'low'], ['Sugar', '0', 'out']]), out: stock([['Sugar', '0', 'out']]) }[(options?.params as { status?: string }).status ?? '']
    return { data: answer ?? stock([], { total: 40, total_value: '1250.50' }) }
  })
  open()
  const figures = await screen.findByRole('region', { name: 'Stock' })
  expect(figures).toHaveTextContent('Stock value₹1,250.50')
  expect(figures).toHaveTextContent('Out of stock1')
  expect(figures).toHaveTextContent('Low or out of stock2')
  expect(figures).toHaveTextContent('To approve3')
  const names = screen.getAllByText(/^(Dal|Sugar)$/).map((n) => n.textContent)
  expect(names).toEqual(['Sugar', 'Dal'])
})

it('asks nothing about stock for someone who may not see it', async () => {
  answers['/tenant/config'] = shop([])
  open()
  expect(await screen.findByRole('heading', { name: 'Your setup' })).toBeVisible()
  expect(vi.mocked(api.get).mock.calls.map(([path]) => path).filter((path) => path.startsWith('/stock'))).toEqual([])
  expect(screen.queryByRole('region', { name: 'Quick actions' })).toBeNull()
})

it('lists what the business was given, and what waits or is still being built, with nothing to switch', async () => {
  const row = (name: string, more: object) => ({ key: name, name, name_ta: '-', description: `About ${name}`, description_ta: '-', group: 'stock', is_core: false, is_built: true, requires_gstin: false, enabled: true, needs: [], adds_fields: [], ...more })
  answers['/tenant/config'] = { ...config, menu: [{ screen: 'settings.modules', label: 'Modules', label_ta: '-', group: 'settings', icon: 'list' }] }
  answers['/settings/modules'] = [row('Dashboard', { is_core: true }), row('Batches', {}), row('Transfers', { is_built: false }), row('GST reports', { enabled: false, requires_gstin: true }), row('Serials', { enabled: false })]
  open('/settings/modules')
  const item = async (name: string) => (await screen.findByText(name)).closest('li')!
  expect(await item('Batches')).toHaveTextContent('On')
  expect(await item('Transfers')).toHaveTextContent('Not built yet')
  expect(await item('GST reports')).toHaveTextContent('Needs a GSTIN')
  expect(await item('Serials')).toHaveTextContent('Not working now')
  expect(screen.getByText(/Your IYANEXT administrator decides/)).toBeVisible()
  expect(screen.queryByRole('switch')).toBeNull()
})
