import { expect, test } from '@playwright/test'
import { PASSWORD, register, signIn, words } from './helpers'

test('an owner is refused with a wrong password, then signs in', async ({ page, browser }) => {
  const { email } = await register(page, { industry: 'Grocery Shop' })
  const visitor = await (await browser.newContext()).newPage()
  await signIn(visitor, email, 'not-the-password-1')
  await expect(visitor.getByRole('alert')).toHaveText('The sign-in details are not correct.')
  await expect(visitor.getByLabel('Password', { exact: true })).toBeFocused()

  await visitor.getByLabel('Password', { exact: true }).fill(PASSWORD)
  await visitor.getByRole('button', { name: 'Show password' }).click()
  await expect(visitor.getByLabel('Password', { exact: true })).toHaveValue(PASSWORD)
  await expect(visitor.getByLabel('Password', { exact: true })).toHaveAttribute('type', 'text')
  await visitor.getByLabel('Password', { exact: true }).press('Enter')
  await expect(visitor.getByRole('heading', { name: 'Your setup' })).toBeVisible()
  await visitor.reload()
  await expect(visitor.getByRole('heading', { name: 'Your setup' })).toBeVisible()
})

test('Tamil is kept, without a reload, and the server answers in it', async ({ page }) => {
  await page.goto('/login')
  await page.getByLabel('Email or mobile number').fill('nobody@example.test')
  await page.getByRole('button', { name: 'தமிழ்' }).click()
  await expect(page.getByRole('heading', { name: words.ta.sign_in_heading })).toBeVisible()
  await expect(page.getByLabel(words.ta.email_or_mobile)).toHaveValue('nobody@example.test')
  await page.getByLabel(words.ta.password, { exact: true }).fill('something-1')
  await page.getByRole('button', { name: words.ta.sign_in_button }).click()
  await expect(page.getByRole('alert')).toHaveText('உள்நுழைவு விவரங்கள் சரியில்லை.')
  await page.reload()
  await expect(page.getByRole('heading', { name: words.ta.sign_in_heading })).toBeVisible()
})

test('a forgotten password can be asked for from the sign-in page', async ({ page }) => {
  await page.goto('/login')
  await page.getByRole('link', { name: 'Forgot your password?' }).click()
  await page.getByLabel('Email', { exact: true }).fill('nobody@example.test')
  await page.getByRole('button', { name: 'Send the link' }).click()
  await expect(page.getByRole('status')).toHaveText('If that email is registered, a reset link is on its way.')
  await page.getByRole('link', { name: 'Back to sign in' }).click()
  await expect(page.getByRole('heading', { name: 'Sign in to Your Business' })).toBeVisible()
})

for (const [size, width, height] of [['phone', 360, 740], ['tablet', 820, 1180], ['laptop', 1366, 680]] as const) {
  test(`the sign-in form fits a ${size}`, async ({ page }) => {
    await page.setViewportSize({ width, height })
    for (const language of ['English', 'தமிழ்']) {
      await page.goto('/login')
      await page.getByRole('button', { name: language }).click()
      expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBe(0)
      await expect(page.locator('form button[type=submit]')).toBeInViewport({ ratio: 1 })
      await expect(page.locator('picture img')).toBeVisible({ visible: size !== 'phone' })
    }
  })
}

for (const [size, width, height] of [['phone', 360, 740], ['laptop', 1366, 680]] as const) {
  test(`registering fits a ${size}, and says what is missing`, async ({ page }) => {
    await page.setViewportSize({ width, height })
    for (const [language, name] of [['en', 'English'], ['ta', 'தமிழ்']] as const) {
      const t = words[language]
      await page.goto('/register')
      await page.getByRole('button', { name }).click()
      await expect(page.getByRole('heading', { name: t.step_business })).toBeVisible()
      await page.getByRole('button', { name: t.continue, exact: true }).click()
      await expect(page.getByText(t.fill_this)).toHaveCount(5)
      await expect(page.getByRole('textbox', { name: t.business_name, exact: true })).toBeFocused()
      expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBe(0)
    }
    await page.getByRole('link', { name: words.ta.sign_in, exact: true }).click()
    await expect(page.getByRole('heading', { name: words.ta.sign_in_heading })).toBeVisible()
  })
}
