import { ApiError, type EffectiveConfig, useToast } from '@iyanext/ui'
import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { beforeEach, expect, it, vi } from 'vitest'
import { api } from './api'
import { App } from './App'
import { type Me, queryClient } from './session'

const me: Me = { id: 1, name: 'Meena', email: 'meena@example.test', mobile: null, login_id: null, language: 'en', must_change_password: false, email_verified: true, business: { public_code: 'AAA', business_name: 'Meena Stores' }, must_choose_business: false, can_switch_business: false }
const column = { key: 'product', label: 'Product', label_ta: 'பொருள்', is_numeric: false }
const config: EffectiveConfig = {
  version: '1.1', modules: [], capabilities: [], widgets: [], permissions: ['settings.view', 'settings.edit'],
  menu: [
    { screen: 'settings.fields', label: 'Fields', label_ta: 'புலங்கள்', group: 'settings', icon: 'list' },
    { screen: 'not_built_yet', label: 'Not built yet', label_ta: '-', group: 'sell', icon: 'cart' },
  ],
  fields: { product: [], customer: [], supplier: [], document: [], document_line: [] },
  document_columns: { invoice: [column] }, document_types: [{ key: 'invoice', label: 'Invoice', label_ta: 'பில்' }],
  business: { name: 'Meena Stores', code: 'AAA', status: 'active', currency: 'INR', timezone: 'Asia/Kolkata', today: '2026-12-25', ends_on: null, ends_soon: false, has_logo: false },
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

it('asks someone with several businesses which one, and names why one is shut', async () => {
  answers['/auth/me'] = new ApiError('Choose the business you want to work in.', 409, 'choose_business', {})
  answers['/auth/businesses'] = [{ code: 'AAA', name: 'Meena Stores', problem: null }, { code: 'BBB', name: 'Meena Solar', problem: { code: 'subscription_expired', message: 'Your subscription has ended.' } }]
  const post = vi.spyOn(api, 'post').mockRejectedValue(new ApiError('Not now', 403, 'tenant_suspended', {}))
  open()
  expect(await screen.findByRole('heading', { name: 'Choose a business' })).toBeVisible()
  expect(await screen.findByRole('button', { name: /Meena Solar.*Your subscription has ended/ })).toBeDisabled()
  await userEvent.click(screen.getByRole('button', { name: 'Meena Stores' }))
  expect(post).toHaveBeenCalledWith('/auth/businesses/select', { code: 'AAA' })
  expect(await screen.findByRole('alert')).toHaveTextContent('Not now')
})

it('offers another business when the one in use is shut', async () => {
  answers['/auth/me'] = new ApiError('Your subscription has ended.', 403, 'subscription_expired', {})
  answers['/auth/businesses'] = [{ code: 'BBB', name: 'Meena Solar', problem: null }]
  open()
  await userEvent.click(await screen.findByRole('button', { name: 'Change business' }))
  expect(await screen.findByRole('button', { name: 'Meena Solar' })).toBeEnabled()
})

it('opens an invitation: a new person chooses a password, someone with an account gives theirs', async () => {
  answers['/auth/me'] = signedOut
  const preview = { business: 'Suriya Solar', name: 'Ravi', email: 'ravi@example.test', role: { name: 'Cashier', name_ta: 'காசாளர்' }, language: 'en', has_account: false }
  const post = vi.spyOn(api, 'post').mockImplementation(async (path) => ({ data: path.endsWith('check') ? { data: preview } : { data: null, signed_in: false } }))
  const view = open('/invitation#secret')
  expect(await screen.findByRole('heading', { name: 'Join Suriya Solar' })).toBeVisible()
  expect(screen.getByText('You are joining as Cashier.')).toBeVisible()
  expect(post).toHaveBeenCalledWith('/auth/invitations/check', { token: 'secret' })
  await userEvent.type(screen.getByLabelText('Password'), 'secret123')
  await userEvent.click(screen.getByRole('button', { name: 'Join and sign in' }))
  expect(await screen.findByText('The two passwords are different')).toBeVisible()
  await userEvent.type(screen.getByLabelText('Repeat the password'), 'secret123')
  await userEvent.click(screen.getByRole('button', { name: 'Join and sign in' }))
  expect(await screen.findByText(/You can sign in from the day/)).toBeVisible()
  view.unmount()

  queryClient.clear()
  preview.has_account = true
  open('/invitation#second')
  expect(await screen.findByText(/You already have an account/)).toBeVisible()
  expect(screen.queryByLabelText('Repeat the password')).toBeNull()
})

it('says when an invitation no longer works', async () => {
  answers['/auth/me'] = signedOut
  vi.spyOn(api, 'post').mockRejectedValue(new ApiError('This invitation has run out. Ask for a new one.', 422, 'invitation_expired', {}))
  open('/invitation#old')
  expect(await screen.findByRole('alert')).toHaveTextContent('This invitation has run out.')
})

it('warns before the subscription ends', async () => {
  answers['/tenant/config'] = { ...config, business: { ...config.business, ends_on: '2026-12-31', ends_soon: true } }
  open()
  expect(await screen.findByText('Your subscription ends on 31 Dec 2026. Please contact us to renew it.')).toBeVisible()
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

  for (const [label, value] of [['Business name', 'Meena Stores'], ["Owner's name", 'Meena'], ['Mobile number', '98765 43210'], ['Email', 'm@example.test']] as const) {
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
  await userEvent.click(await screen.findByRole('button', { name: 'Send my request' }))

  // The server's complaint is about step 1, so that is where the person lands.
  expect(await screen.findByText('Already registered')).toBeVisible()
  expect(post).toHaveBeenCalledWith('/register', expect.objectContaining({ industry: 'any', state_id: 7, gst_status: 'unregistered', invoice_start: 1, prices_include_tax: false }))
  expect(post.mock.calls[0]![1]).not.toHaveProperty('password')

  post.mockResolvedValue({ data: { message: 'We have your request.' } })
  for (let i = 0; i < 2; i++) await userEvent.click(screen.getByRole('button', { name: 'Continue' }))
  await userEvent.click(await screen.findByRole('button', { name: 'Send my request' }))
  expect(await screen.findByText('We have your request.')).toBeVisible()
  expect(screen.getByText(/m@example.test/)).toBeVisible()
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

it('lets someone with several businesses change from the menu, and keeps the page when they stay', async () => {
  answers['/auth/me'] = { ...me, can_switch_business: true }
  answers['/auth/businesses'] = [{ code: 'AAA', name: 'Meena Stores', problem: null }, { code: 'BBB', name: 'Meena Solar', problem: null }]
  const post = vi.spyOn(api, 'post').mockRejectedValue(new ApiError('Not now', 403, 'forbidden', {}))
  open()
  const page = await screen.findByRole('heading', { name: 'Your setup' })
  await userEvent.click(screen.getByRole('button', { name: 'Change business' }))
  const box = await screen.findByRole('dialog', { name: 'Choose a business' })
  await userEvent.click(await within(box).findByRole('button', { name: /Meena Stores/ }))
  await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  expect(post).not.toHaveBeenCalled()
  expect(page).toBeInTheDocument()

  await userEvent.click(screen.getByRole('button', { name: 'Change business' }))
  await userEvent.click(await screen.findByRole('button', { name: 'Meena Solar' }))
  expect(post).toHaveBeenCalledWith('/auth/businesses/select', { code: 'BBB' })
})

it('does not offer to change business to someone who has one', async () => {
  open()
  await screen.findByRole('heading', { name: 'Your setup' })
  expect(screen.queryByRole('button', { name: 'Change business' })).toBeNull()
})

const cashier = { id: 5, name: 'Cashier', name_ta: 'காசாளர்', is_owner: false }
const people = (access: 'all' | 'own' = 'all') => {
  answers['/tenant/config'] = { ...config, permissions: ['users.view', 'users.create', 'users.edit'], menu: [{ screen: 'settings.users', label: 'Users & roles', label_ta: '-', group: 'settings', icon: 'users' }] }
  answers['/roles'] = [{ ...cashier, data_access: access, permissions: [] }]
  answers['/staff'] = [{ id: 1, name: 'Meena', email: 'meena@example.test', mobile: null, login_id: null, language: 'en', is_active: true, last_login_at: null, role: cashier }]
  answers['/invitations'] = []
  answers['/permissions'] = []
}

it('invites someone with an email, and gives a password only to someone without', async () => {
  people()
  const post = vi.spyOn(api, 'post').mockResolvedValue({ data: { data: {}, email_sent: false } })
  open('/settings/users')
  await userEvent.click(await screen.findByRole('button', { name: 'Add person' }))
  const box = within(await screen.findByRole('dialog'))
  await userEvent.type(await box.findByLabelText('Name'), 'Ravi')
  await userEvent.selectOptions(box.getByLabelText('Role'), 'Cashier')
  expect(box.getByLabelText('Temporary password')).toBeVisible()
  await userEvent.type(box.getByLabelText('Email'), 'ravi@example.test')
  expect(box.queryByLabelText('Temporary password')).toBeNull()
  await userEvent.click(box.getByRole('button', { name: 'Send invitation' }))
  expect(post).toHaveBeenCalledWith('/invitations', { name: 'Ravi', email: 'ravi@example.test', mobile: null, login_id: null, language: 'en', role_id: 5 })
  await waitFor(() => expect(useToast.getState()).toMatchObject({ message: expect.stringContaining('could not be emailed'), tone: 'bad' }))

  await userEvent.click(screen.getByRole('button', { name: 'Add person' }))
  const next = within(await screen.findByRole('dialog'))
  await userEvent.type(await next.findByLabelText('Name'), 'Babu')
  await userEvent.type(next.getByLabelText('Mobile number'), '9876500000')
  await userEvent.selectOptions(next.getByLabelText('Role'), 'Cashier')
  await userEvent.type(next.getByLabelText('Temporary password'), 'Secret123')
  await userEvent.click(next.getByRole('button', { name: 'Add person' }))
  expect(post).toHaveBeenLastCalledWith('/staff', { name: 'Babu', email: null, mobile: '9876500000', login_id: null, language: 'en', role_id: 5, password: 'Secret123' })
})

it('shows who has not joined yet, sends their link again or cancels it', async () => {
  people()
  answers['/invitations'] = [{ id: 9, name: 'Ravi', email: 'ravi@example.test', state: 'expired', expires_at: '2026-12-20T10:00:00Z', role: cashier }]
  const post = vi.spyOn(api, 'post').mockResolvedValue({ data: { data: {}, email_sent: true } })
  const remove = vi.spyOn(api, 'delete').mockResolvedValue({ data: null })
  open('/settings/users')
  const list = await screen.findByRole('region', { name: 'Invited, not joined yet' })
  expect(list).toHaveTextContent('Link has run out')
  await userEvent.click(within(list).getByRole('button', { name: 'Send again to Ravi' }))
  expect(post).toHaveBeenCalledWith('/invitations/9/resend')
  await waitFor(() => expect(useToast.getState()).toMatchObject({ message: 'Invitation emailed', tone: 'good' }))
  await userEvent.click(within(list).getByRole('button', { name: 'Cancel the invitation to Ravi' }))
  expect(remove).toHaveBeenCalledWith('/invitations/9')
})

it('saves which records a role may see, and offers no more than the person has', async () => {
  people('own')
  const post = vi.spyOn(api, 'post').mockResolvedValue({ data: { data: {} } })
  open('/settings/users')
  await userEvent.click(await screen.findByRole('tab', { name: 'Roles' }))
  expect(await screen.findByText(/sees only the customers and suppliers they added/)).toBeVisible()
  await userEvent.click(screen.getByRole('button', { name: 'Add role' }))
  const box = within(await screen.findByRole('dialog'))
  await userEvent.type(await box.findByLabelText('Name'), 'Seller')
  expect(box.getByLabelText('Customers and suppliers they can see')).toHaveValue('own')
  expect(box.getByRole('option', { name: 'All of them' })).toBeDisabled()
  await userEvent.click(box.getByRole('button', { name: 'Add role' }))
  expect(post).toHaveBeenCalledWith('/roles', { name: 'Seller', name_ta: null, permissions: [], data_access: 'own' })
})
