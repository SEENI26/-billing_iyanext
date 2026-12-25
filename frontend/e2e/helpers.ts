import english from '../packages/ui/src/i18n/en.json' with { type: 'json' }
import tamil from '../packages/ui/src/i18n/ta.json' with { type: 'json' }
import { type Browser, expect, type Page } from '@playwright/test'

export const PASSWORD = 'browser-tests-1'
let count = 0
const unique = () => `${Date.now()}${process.pid % 1000}${count++}`

export const words = { en: english, ta: tamil }
const GST = { 'Registered for GST': 'gst_registered', 'Composition scheme': 'gst_composition', 'Not registered': 'gst_unregistered' } as const
export interface Shop { industry: string; name?: string; gst?: keyof typeof GST; language?: 'en' | 'ta' }

/** Registers through the screens, as an owner would, and ends on the home screen. `industry` is its name in that language. */
export async function register(page: Page, { industry, name = `${industry} test`, gst = 'Not registered', language = 'en' }: Shop) {
  const id = unique()
  const email = `owner${id}@example.test`
  const t = words[language]
  const box = (key: keyof typeof english) => page.getByRole('textbox', { name: t[key], exact: true })
  const next = () => page.getByRole('button', { name: t.continue, exact: true }).click()
  await page.goto('/register')
  if (language === 'ta') await page.getByRole('button', { name: 'தமிழ்' }).click()
  await box('business_name').fill(name)
  await box('owner_name').fill('Test Owner')
  await box('mobile').fill(`9${id.slice(-9)}`)
  await box('email').fill(email)
  await box('password').fill(PASSWORD)
  await box('repeat_password').fill(PASSWORD)
  await next()
  await page.getByText(industry, { exact: true }).click()
  await box('address').fill('1 Main Road')
  await page.getByLabel(t.state, { exact: true }).selectOption({ label: language === 'ta' ? 'தமிழ்நாடு' : 'Tamil Nadu' })
  await box('district').fill('Madurai')
  await box('pin_code').fill('625001')
  await page.getByRole('radio', { name: t[GST[gst]] }).check()
  if (gst !== 'Not registered') await box('gstin').fill('33AAAAA0000A1Z9')
  await next()
  await page.getByRole('button', { name: t.create_business }).click()
  await expect(page.getByRole('heading', { name: t.your_setup })).toBeVisible()
  return { email, name }
}

export async function signIn(page: Page, login: string, password = PASSWORD) {
  await page.goto('/login')
  await page.getByLabel('Email or mobile number').fill(login)
  await page.getByLabel('Password', { exact: true }).fill(password)
  await page.getByRole('button', { name: 'Sign in' }).click()
}

/** Where the platform console runs. */
export const CONSOLE = `http://localhost:${Number(process.env.E2E_PORT) + 1}`

export async function openConsole(browser: Browser) {
  const page = await (await browser.newContext({ baseURL: CONSOLE })).newPage()
  await page.goto('/')
  await page.getByLabel('Email').fill('admin@example.test')
  await page.getByLabel('Password').fill(PASSWORD)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('heading', { name: 'Overview' })).toBeVisible()
  return page
}


/** Prepares records the way the screens would, for journeys that are about something else. */
export const send = <T = { id: number }>(page: Page, method: 'POST' | 'PUT', path: string, body: object) => page.evaluate(async ({ method, path, body }) => {
  const token = decodeURIComponent(/XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '')
  const reply = await fetch(`/api/v1${path}`, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify(body) })
  if (!reply.ok) throw new Error(`${path}: ${reply.status} ${await reply.text()}`)
  return (await reply.json()).data
}, { method, path, body }) as Promise<T>

/** Opens one of the settings pages from the side menu. */
export async function openSettings(page: Page, name: string) {
  const menu = page.getByRole('navigation', { name: 'Menu' })
  await menu.getByRole('link', { name: 'Settings', exact: true }).click()
  await menu.getByRole('link', { name, exact: true }).click()
}
