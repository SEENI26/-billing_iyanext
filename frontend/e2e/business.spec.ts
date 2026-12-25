import { expect, test } from '@playwright/test'
import { invitationFor, openConsole, openSettings, PASSWORD, register, send, signIn, words } from './helpers'

// Each kind of business: its bill, column by column, a field and a module of its own, and a field of another trade.
const TRADES = [
  { industry: 'Solar Retail', columns: ['Product', 'Model', 'Capacity', 'Serial Number', 'Quantity', 'Rate', 'GST', 'Amount'], field: 'Wattage', module: 'Project Quotations', not: 'Flavour' },
  { industry: 'Grocery Shop', columns: ['Product', 'Barcode', 'Quantity', 'MRP', 'Discount', 'GST', 'Amount'], field: 'Sold by weight', module: 'Sale by Weight', not: 'Wattage' },
  { industry: 'Stationery Shop', columns: ['Product', 'Brand', 'Pack', 'Quantity', 'Rate', 'Discount', 'GST', 'Amount'], field: 'Pieces per pack', module: 'Wholesale & Retail Pricing', not: 'Wattage' },
  { industry: 'Medical Shop', columns: ['Product', 'Batch', 'Expiry', 'Quantity', 'MRP', 'Discount', 'GST', 'Amount'], field: 'Composition', module: 'Medicine Details', not: 'Flavour' },
  { industry: 'Mobile & Electronics', columns: ['Product', 'Model', 'Serial Number', 'Quantity', 'Rate', 'Discount', 'GST', 'Amount'], field: 'Warranty', module: 'Serial Numbers', not: 'Composition' },
  { industry: 'Clothing & Textile', columns: ['Product', 'Size', 'Colour', 'Quantity', 'MRP', 'Discount', 'GST', 'Amount'], field: 'Colour', module: 'Variants', not: 'Composition' },
  { industry: 'Bike Spare Parts', columns: ['Part Number', 'Brand', 'Compatible Vehicle', 'Quantity', 'Rate', 'GST', 'Amount'], field: 'Part number', module: 'Vehicle Compatibility', not: 'Composition' },
  { industry: 'Ice Cream Shop', columns: ['Product', 'Flavour', 'Size', 'Add-ons', 'Quantity', 'Rate', 'GST', 'Amount'], field: 'Flavour', module: 'Toppings & Add-ons', not: 'Composition' },
]
for (const { industry, columns, field, module, not } of TRADES) {
  test(`${industry} gets its own bill, product form and modules`, async ({ page }) => {
    await register(page, { industry, gst: 'Registered for GST' })
    const form = page.getByRole('region', { name: 'Your product form' })
    await expect(page.getByRole('columnheader')).toHaveText(columns)
    await expect(form.getByText(new RegExp(field)).first()).toBeVisible()
    await expect(form.getByText(new RegExp(not))).toHaveCount(0)
    await openSettings(page, 'Modules')
    await expect(page.getByRole('listitem').filter({ has: page.getByText(module, { exact: true }) })).toBeVisible()
    await expect(page.getByRole('main').getByRole('switch')).toHaveCount(0)
  })
}

test('a module switched off in the console leaves the product form, and comes back when switched on', async ({ page, browser }) => {
  const { name } = await register(page, { industry: 'Grocery Shop', name: `Grocer ${Date.now()}` })
  const form = page.getByRole('region', { name: 'Your product form' })
  await expect(form.getByText('Track batches and expiry')).toBeVisible()
  const admin = await openConsole(browser)
  await admin.getByRole('link', { name: 'Businesses', exact: true }).first().click()
  await admin.getByLabel('Search').fill(name)
  await admin.getByRole('link', { name }).click()
  await admin.getByRole('tab', { name: 'Modules' }).click()
  for (const [times, shown] of [[0, false], [1, true]] as const) {
    await admin.getByRole('switch', { name: 'Batch & Expiry' }).click()
    await admin.getByRole('button', { name: 'Save modules' }).click()
    await expect(admin.getByRole('button', { name: 'Save modules' })).toHaveCount(0)
    await page.goto('/')
    await expect(form.getByText('Product name', { exact: true })).toBeVisible()
    await expect(form.getByText('Track batches and expiry')).toHaveCount(times)
    await openSettings(page, 'Modules')
    await expect(page.getByRole('main').getByText('Batch & Expiry', { exact: true })).toBeVisible({ visible: shown })
  }
})

test('a field can be made required, renamed and added', async ({ page }) => {
  await register(page, { industry: 'Stationery Shop' })
  await openSettings(page, 'Fields')
  await page.getByRole('button', { name: 'Rename Brand' }).click()
  await page.getByRole('dialog').getByLabel('Name', { exact: true }).fill('Company')
  await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const brand = page.getByRole('listitem').filter({ has: page.getByRole('button', { name: 'Rename Company' }) })
  await brand.getByRole('switch', { name: 'Must fill' }).click()
  await expect(brand.getByRole('switch', { name: 'Must fill' })).toBeChecked()
  await page.getByRole('button', { name: 'Add field' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Name', { exact: true }).fill('Rack number')
  await dialog.getByRole('button', { name: 'Add field' }).click()
  await expect(dialog).toHaveCount(0)
  await page.getByRole('link', { name: 'Home' }).click()
  const form = page.getByRole('region', { name: 'Your product form' })
  await expect(form.getByText('Company', { exact: true })).toBeVisible()
  await expect(form.getByText('Rack number', { exact: true })).toBeVisible()
  await page.goto('/products/new')
  await expect(page.getByLabel('Company', { exact: true })).toBeVisible()
  await expect(page.getByLabel('Rack number (optional)')).toBeVisible()
})

test('a cashier chooses a password, sees no settings, and is out once deactivated', async ({ page, browser }) => {
  await register(page, { industry: 'Grocery Shop' })
  await openSettings(page, 'Users & roles')
  await page.getByRole('button', { name: 'Add person' }).click()
  const mobile = `8${Date.now().toString().slice(-9)}`
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Name', { exact: true }).fill('Ravi')
  await dialog.getByLabel('Mobile number').fill(mobile)
  await dialog.getByLabel('Role').selectOption({ label: 'Cashier' })
  await dialog.getByLabel('Temporary password').fill(PASSWORD)
  await dialog.getByRole('button', { name: 'Add person' }).click()
  await expect(dialog).toHaveCount(0)

  const counter = await (await browser.newContext()).newPage()
  await signIn(counter, mobile)
  await counter.getByLabel('Temporary password').fill(PASSWORD)
  await counter.getByLabel('New password', { exact: true }).fill('my-own-pass-2')
  await counter.getByLabel('Repeat the password').fill('my-own-pass-2')
  await counter.getByRole('button', { name: 'Save password' }).click()
  await expect(counter.getByRole('heading', { name: 'Your setup' })).toBeVisible()
  await expect(counter.getByRole('link', { name: 'Settings', exact: true })).toHaveCount(0)
  await counter.goto('/settings/modules')
  await expect(counter.getByRole('heading', { name: 'Your setup' })).toBeVisible()

  await page.getByRole('button', { name: 'Edit Ravi' }).click()
  await dialog.getByRole('button', { name: 'Deactivate' }).click()
  await expect(page.getByText('Deactivated', { exact: true })).toBeVisible()
  await counter.reload()
  await expect(counter.getByRole('heading', { name: 'Sign in' })).toBeVisible()
})

test('a logo and invoice settings are kept', async ({ page }) => {
  await register(page, { industry: 'Furniture Shop', gst: 'Registered for GST' })
  await openSettings(page, 'Business')
  const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64')
  await page.getByLabel('Logo', { exact: true }).setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: pixel })
  await expect(page.getByRole('img', { name: 'Logo' })).toBeVisible()
  await page.getByRole('link', { name: 'Invoice', exact: true }).click()
  await page.getByLabel('Number prefix').fill('FS-')
  await page.getByLabel('Next number').fill('501')
  await page.getByLabel(/Terms and conditions/).fill('Goods once sold are exchanged within 7 days.')
  // Uploading the logo said "Saved" too, so wait for this save itself.
  const saved = page.waitForResponse((r) => r.url().endsWith('/settings/invoice') && r.request().method() === 'PUT')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  expect((await saved).status()).toBe(200)
  await page.reload()
  await expect(page.getByText('The next one will be FS-0501')).toBeVisible()
  await expect(page.getByLabel(/Terms and conditions/)).toHaveValue('Goods once sold are exchanged within 7 days.')
})

test('registering and working in Tamil on a phone, with no English left over', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  const t = words.ta
  await register(page, { industry: 'மளிகைக் கடை', name: 'அன்னை ஸ்டோர்', language: 'ta' })
  for (const key of ['home', 'users_and_roles', 'activity', 'business', 'modules', 'fields', 'invoice'] as const) {
    if (key === 'home' || !page.url().includes('/settings/')) {
      await page.getByRole('button', { name: t.menu }).click()
      await page.getByRole('navigation', { name: t.menu }).getByRole('link', { name: key === 'home' ? t.home : t.group_settings, exact: true }).click()
    }
    // On a phone the settings pages stand in a strip above each other.
    if (key !== 'home') await page.getByRole('navigation', { name: t.group_settings }).getByRole('link', { name: t[key], exact: true }).click()
    await expect(page.getByRole('heading', key === 'home' ? { name: t.your_setup } : { level: 1, name: t[key] })).toBeVisible()
    await page.waitForLoadState('networkidle')
    // Words that are the same in Tamil use, and what the test itself typed.
    const english = await page.evaluate(() => (document.querySelector('main')!.innerText.match(/[A-Za-z]{2,}/g) ?? []))
    const known = /^(GST|GSTIN|HSN|SAC|MRP|PNG|JPG|WebP|MB|UPI|ID|INV|POS|PM|AM|PIN|IMEI|Test|Owner|owner\w*|example|test|QR|IYANEXT)$/
    expect([...new Set(english)].filter((w) => !known.test(w)), key).toEqual([])
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), key).toBeLessThanOrEqual(0)
  }
  await page.reload()
  await expect(page.getByRole('heading', { level: 1, name: t.invoice })).toBeVisible()
})

test('a person with an email is invited, joins, and sees only the customers they added', async ({ page, browser }) => {
  await register(page, { industry: 'Grocery Shop' })
  await send(page, 'POST', '/customers', { name: 'Of the owner' })
  await openSettings(page, 'Users & roles')
  await page.getByRole('tab', { name: 'Roles' }).click()
  await page.getByRole('button', { name: 'Add role' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Name', { exact: true }).fill('Field seller')
  await dialog.getByLabel('Customers and suppliers they can see').selectOption({ label: 'Only the ones they added' })
  await dialog.getByLabel('Customers: View').check()
  await dialog.getByLabel('Customers: Create').check()
  await dialog.getByRole('button', { name: 'Add role' }).click()
  await expect(dialog).toHaveCount(0)
  await page.getByRole('tab', { name: 'People' }).click()

  const email = `ravi${Date.now()}@example.test`
  await page.getByRole('button', { name: 'Add person' }).click()
  await dialog.getByLabel('Name', { exact: true }).fill('Ravi')
  await dialog.getByLabel('Email').fill(email)
  await dialog.getByLabel('Role').selectOption({ label: 'Field seller' })
  await expect(dialog.getByLabel('Temporary password')).toHaveCount(0)
  await dialog.getByRole('button', { name: 'Send invitation' }).click()
  const waiting = page.getByRole('region', { name: 'Invited, not joined yet' })
  await expect(waiting).toContainText(email)
  const first = await invitationFor(email)
  await waiting.getByRole('button', { name: 'Send again to Ravi' }).click()
  await expect.poll(() => invitationFor(email)).not.toBe(first)
  if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/app-users.png`, fullPage: true })

  const ravi = await (await browser.newContext()).newPage()
  await ravi.goto(`/invitation#${first}`)
  await expect(ravi.getByRole('alert')).toContainText('not valid any more')
  await ravi.goto('/login')
  await ravi.goto(`/invitation#${await invitationFor(email)}`)
  await ravi.getByLabel('Password', { exact: true }).fill(PASSWORD)
  await ravi.getByLabel('Repeat the password').fill(PASSWORD)
  await ravi.getByRole('button', { name: 'Join and sign in' }).click()
  await expect(ravi.getByRole('heading', { name: 'Your setup' })).toBeVisible()
  await send(ravi, 'POST', '/customers', { name: 'Of Ravi' })
  await ravi.goto('/customers')
  await expect(ravi.getByText('Of Ravi')).toBeVisible()
  await expect(ravi.getByText('Of the owner')).toHaveCount(0)

  await page.reload()
  await expect(page.getByRole('button', { name: 'Edit Ravi' })).toBeVisible()
  await expect(waiting).toHaveCount(0)
})
