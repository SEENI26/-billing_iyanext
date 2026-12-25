import { expect, test } from '@playwright/test'
import { invitationFor, openConsole, PASSWORD, register, send, signIn } from './helpers'

const shot = process.env.SHOTS
test.setTimeout(90_000)

test('from the console to the counter: set up, invite, work, take a module away, suspend', async ({ page, browser }) => {
  // One person, already the owner of one business, is given a second.
  const { email, name } = await register(page, { industry: 'Warehouse', name: `First ${Date.now()}` })
  const see = async (what: string) => { if (shot) await page.screenshot({ path: `${shot}/app-${what}.png` }) }
  const second = `Second ${Date.now()}`
  const admin = await openConsole(browser)
  await admin.getByRole('link', { name: 'Businesses', exact: true }).first().click()
  await admin.getByRole('link', { name: 'New business' }).click()
  await admin.getByLabel('Business name').fill(second)
  await admin.getByLabel('Owner name').fill('Test Owner')
  await admin.getByLabel('Mobile').fill('9876501234')
  await admin.getByLabel('Email').fill(email)
  await admin.getByLabel('Address').fill('4 Lake Road')
  await admin.getByLabel('District').fill('Salem')
  await admin.getByLabel('State', { exact: true }).selectOption({ label: 'Tamil Nadu' })
  await admin.getByLabel('PIN code').fill('636001')
  await admin.getByLabel('GST status').selectOption('unregistered')
  const next = () => admin.getByRole('button', { name: 'Save and continue' }).click()
  await next()
  await admin.getByRole('radio', { name: 'Grocery Shop' }).check()
  await next()
  await expect(admin.getByText('Always on:')).toBeVisible()
  await next()
  await expect(admin.getByLabel('Email')).toHaveValue(email)
  await next()
  await admin.getByLabel('Users').fill('2')
  await next()
  await admin.getByRole('button', { name: 'Activate and invite the owner' }).click()
  await expect(admin.getByRole('tab', { name: 'Users' })).toBeVisible()

  // They keep the password they have.
  const link = `/invitation#${await invitationFor(email)}`
  const visitor = await (await browser.newContext()).newPage()
  await visitor.goto(link)
  await expect(visitor.getByRole('heading', { name: `Join ${second}` })).toBeVisible()
  if (shot) await visitor.screenshot({ path: `${shot}/app-invitation.png` })
  await visitor.getByLabel('Password', { exact: true }).fill('not-theirs-1')
  await visitor.getByRole('button', { name: 'Join and sign in' }).click()
  await expect(visitor.getByText('This is not the password of your account.')).toBeVisible()
  await visitor.getByLabel('Password', { exact: true }).fill(PASSWORD)
  await visitor.getByRole('button', { name: 'Join and sign in' }).click()
  await expect(visitor.getByRole('heading', { name: 'Your setup' })).toBeVisible()
  await expect(visitor.getByText(second).filter({ visible: true }).first()).toBeVisible()
  await visitor.goto('/login')
  await visitor.goto(link)
  await expect(visitor.getByRole('alert')).toContainText('already been used')

  // Signing in now asks which business.
  await page.context().clearCookies()
  await signIn(page, email)
  await expect(page.getByRole('heading', { name: 'Choose a business' })).toBeVisible()
  await see('choose')
  await page.getByRole('button', { name: second }).click()
  await expect(page.getByRole('link', { name: 'Products' })).toBeVisible()
  await send(page, 'POST', '/products', { name: 'Sugar', unit: 'Kg', selling_price: '45' })
  await page.goto('/products')
  await expect(page.getByText('Sugar')).toBeVisible()

  // Another tab changes the business. This page notices at its next step, instead of mixing the two.
  const tab = await page.context().newPage()
  await tab.goto('/')
  await tab.waitForLoadState('networkidle')
  const mine = await tab.evaluate(async () => (await (await fetch('/api/v1/auth/businesses')).json()).data as { code: string; name: string }[])
  const change = (to: string) => send(tab, 'POST', '/auth/businesses/select', { code: mine.find((b) => b.name === to)!.code })
  await change(name)
  await page.getByRole('link', { name: 'Stock', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Your setup' })).toBeVisible()
  await expect(page.getByText(name).filter({ visible: true }).first()).toBeVisible()
  // Back again, this time from the menu.
  await page.getByRole('button', { name: 'Change business' }).click()
  await see('switch')
  await page.getByRole('dialog').getByRole('button', { name: second }).click()
  await expect(page.getByRole('link', { name: 'Products' })).toBeVisible()
  await expect(page.getByText(second).filter({ visible: true }).first()).toBeVisible()

  // Taken away: out of the menu, refused by the server, but kept.
  await admin.getByRole('tab', { name: 'Modules' }).click()
  // What needs it is named, and has to go first.
  const takeAway = async (module: string): Promise<void> => {
    const toggle = admin.getByRole('switch', { name: module, exact: true })
    if (!(await toggle.isChecked())) return
    await toggle.click()
    if (!(await toggle.isChecked())) return
    const needed = /is needed by (.+)\. Switch/.exec(await admin.getByText(`${module} is needed by`).innerText())![1]!
    for (const other of needed.split(/, and | and |, /)) await takeAway(other)
    await toggle.click()
  }
  await takeAway('Suppliers')
  await admin.getByRole('button', { name: /^Save/ }).click()
  await expect(admin.getByText('Modules changed')).toBeVisible()
  await page.goto('/')
  await expect(page.getByRole('link', { name: 'Products' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Suppliers' })).toHaveCount(0)
  await expect(send(page, 'POST', '/suppliers', { name: 'Anbu' })).rejects.toThrow('403')

  // Suspended: this business shuts, the other stays open.
  await admin.getByRole('button', { name: 'Suspend' }).click()
  await admin.getByLabel('Reason').fill('Not paid')
  // The reason typed in the dialog is on the page before the suspension is, so wait for the server's own answer.
  const suspended = admin.waitForResponse((r) => r.url().endsWith('/suspend'))
  await admin.getByRole('dialog').getByRole('button', { name: 'Suspend' }).click()
  expect((await suspended).ok()).toBe(true)
  await expect(admin.getByText('Not paid')).toBeVisible()
  await expect(send(page, 'POST', '/products', { name: 'Salt', unit: 'Kg', selling_price: '20' })).rejects.toThrow('403')
  await page.reload()
  await expect(page.getByRole('alert')).toContainText('This business account is not active')
  await see('blocked')
  await page.getByRole('button', { name: 'Change business' }).click()
  await page.getByRole('button', { name }).click()
  await expect(page.getByRole('heading', { name: 'Your setup' })).toBeVisible()
})
