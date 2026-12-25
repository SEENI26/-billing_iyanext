import { type Browser, expect, test } from '@playwright/test'
import { CONSOLE, openSettings, PASSWORD, register } from './helpers'

async function openConsole(browser: Browser) {
  const page = await (await browser.newContext({ baseURL: CONSOLE })).newPage()
  await page.goto('/')
  await page.getByLabel('Email').fill('admin@example.test')
  await page.getByLabel('Password').fill(PASSWORD)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('heading', { name: 'Overview' })).toBeVisible()
  return page
}

test('suspending a business shuts it out while in use, and activating lets it back', async ({ page, browser }) => {
  const { name } = await register(page, { industry: 'Warehouse', name: `Depot ${Date.now()}` })
  const admin = await openConsole(browser)
  await admin.getByRole('link', { name: 'Businesses', exact: true }).first().click()
  await admin.getByLabel('Search').fill(name)
  await admin.getByRole('link', { name }).click()
  await admin.getByRole('button', { name: 'Suspend' }).click()
  await admin.getByLabel('Reason').fill('Test of suspension')
  await admin.getByRole('dialog').getByRole('button', { name: 'Suspend' }).click()
  await expect(admin.getByText('Test of suspension')).toBeVisible()

  await page.getByRole('link', { name: 'Settings', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'This account cannot be opened now' })).toBeVisible()
  await admin.getByRole('button', { name: 'Activate' }).click()
  await expect(admin.getByText('Active', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Try again' }).click()
  await expect(page.getByRole('navigation', { name: 'Menu' })).toBeVisible()
})

test('a new industry and a new field made in the console reach a new business, with no code change', async ({ page, browser }) => {
  const industry = `Pet shop ${Date.now()}`
  const field = `Animal ${Date.now()}`
  const admin = await openConsole(browser)
  await admin.getByRole('link', { name: 'Modules and fields' }).click()
  await admin.getByText('Batch & Expiry', { exact: true }).click()
  await admin.getByRole('button', { name: 'Add field' }).click()
  await admin.getByRole('dialog').getByLabel('Name', { exact: true }).fill(field)
  await admin.getByRole('dialog').getByLabel('Name in Tamil').fill('விலங்கு')
  await admin.getByRole('dialog').getByRole('button', { name: 'Add field' }).click()
  await expect(admin.getByRole('dialog')).toHaveCount(0)
  await admin.getByRole('link', { name: 'Industries' }).click()
  await admin.getByRole('button', { name: 'Add industry' }).click()
  await admin.getByLabel('Name', { exact: true }).fill(industry)
  await admin.getByLabel('Name in Tamil').fill('செல்லப்பிராணி கடை')
  await admin.getByRole('combobox', { name: 'Batch & Expiry' }).selectOption('on')
  await admin.getByRole('checkbox', { name: 'Expiry' }).check()
  await expect(admin.getByRole('columnheader', { name: 'Expiry' })).toBeVisible()
  await admin.getByRole('button', { name: 'Add industry' }).click()
  await expect(admin.getByText(industry)).toBeVisible()

  await register(page, { industry })
  await expect(page.getByRole('columnheader', { name: 'Expiry' })).toBeVisible()
  await expect(page.getByRole('region', { name: 'Your product form' }).getByText('Track batches and expiry')).toBeVisible()
  await expect(page.getByRole('region', { name: 'Your product form' }).getByText(field)).toBeVisible()
})

test('support looks inside only with the owner’s permission, and the owner sees it', async ({ page, browser }) => {
  const { name } = await register(page, { industry: 'Warehouse', name: `Store ${Date.now()}` })
  const admin = await openConsole(browser)
  await admin.getByRole('link', { name: 'Businesses', exact: true }).first().click()
  await admin.getByLabel('Search').fill(name)
  await admin.getByRole('link', { name }).click()
  await expect(admin.getByRole('button', { name: 'Open for support' })).toBeDisabled()

  await openSettings(page, 'Business')
  await page.getByRole('switch', { name: 'Let support look at my settings' }).click()
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(page.getByText('Saved')).toBeVisible()
  await admin.reload()
  await admin.getByRole('button', { name: 'Open for support' }).click()
  await admin.getByLabel('Reason').fill('Owner asked about the bill columns')
  await admin.getByRole('dialog').getByRole('button', { name: 'Open for support' }).click()
  await expect(admin.getByText('You cannot change anything')).toBeVisible()
  await admin.getByRole('tab', { name: 'Modules' }).click()
  await expect(admin.getByText('Locations & Stock Transfer').first()).toBeVisible()

  await page.getByRole('link', { name: 'Activity' }).click()
  await expect(page.getByText('started looking at this business for support')).toBeVisible()
})
