import { expect, test } from '@playwright/test'
import { openConsole } from './helpers'

const shot = process.env.SHOTS

test('a business is set up in the console, step by step', async ({ browser }) => {
  const admin = await openConsole(browser)
  const see = async (name: string) => { if (shot) await admin.screenshot({ path: `${shot}/${name}.png`, fullPage: true }) }
  const stamp = String(Date.now())
  await admin.getByRole('link', { name: 'Businesses', exact: true }).first().click()
  await admin.getByRole('link', { name: 'New business' }).click()
  await admin.getByLabel('Business name').fill(`Sun Power ${stamp}`)
  await admin.getByRole('button', { name: 'Save and continue' }).click()
  await expect(admin.getByText('Please fill this in.').first()).toBeVisible()
  await admin.getByLabel('Owner name').fill('Meena R')
  await admin.getByLabel('Mobile').fill(`9${stamp.slice(-9)}`)
  await admin.getByLabel('Email').fill(`meena${stamp}@example.test`)
  await admin.getByLabel('Address').fill('4 Lake Road')
  await admin.getByLabel('District').fill('Salem')
  await admin.getByLabel('State', { exact: true }).selectOption({ label: 'Tamil Nadu' })
  await admin.getByLabel('PIN code').fill('636001')
  await admin.getByLabel('GST status').selectOption('unregistered')
  await see('1-business')
  await admin.getByRole('button', { name: 'Save and continue' }).click()

  await admin.getByRole('radio', { name: 'Solar Retail' }).check()
  await see('2-industry')
  await admin.getByRole('button', { name: 'Save and continue' }).click()
  await expect(admin.getByText('Always on:')).toBeVisible()
  await see('3-modules')
  await admin.getByRole('button', { name: 'Save and continue' }).click()
  await expect(admin.getByLabel('Name', { exact: true })).toHaveValue('Meena R')
  await see('4-owner')
  await admin.getByRole('button', { name: 'Save and continue' }).click()
  await admin.getByLabel('Users').fill('3')
  await see('5-subscription')
  await admin.getByRole('button', { name: 'Save and continue' }).click()
  await expect(admin.getByRole('heading', { name: 'Subscription' })).toBeVisible()
  await see('6-review')
  await admin.getByRole('button', { name: 'Activate and invite the owner' }).click()
  await expect(admin.getByRole('tab', { name: 'Users' })).toBeVisible()
  await see('7-detail')
  for (const tab of ['Modules', 'Users', 'History']) { await admin.getByRole('tab', { name: tab }).click(); await expect(admin.getByRole('status').filter({ hasText: 'Loading' })).toHaveCount(0); await see(`8-${tab}`) }
  if (shot) {
    await admin.getByRole('link', { name: 'Settings' }).click(); await expect(admin.getByText('This one')).toBeVisible(); await see('9-settings')
    await admin.getByRole('link', { name: 'Plans' }).click(); await expect(admin.getByRole('table')).toBeVisible(); await see('9-plans')
    await admin.goBack(); await admin.goBack(); await admin.setViewportSize({ width: 390, height: 844 }); await admin.goto('/businesses/new'); await expect(admin.getByLabel('Business name')).toBeVisible(); await see('m-new')
    await admin.goto('/businesses'); await admin.getByRole('link', { name: `Sun Power ${stamp}` }).click(); await expect(admin.getByRole('tab', { name: 'Users' })).toBeVisible(); await see('m-detail')
    await admin.getByRole('button', { name: 'Edit subscription' }).click(); await see('m-edit')
  }
})
