import { test } from '@playwright/test'
import { CONSOLE, PASSWORD, register, send } from './helpers'

const shots = process.env.SHOTS
test.skip(!shots, 'set SHOTS=<folder> to take screenshots')
test.setTimeout(60_000)

for (const [size, width, height] of [['phone', 390, 844], ['tablet', 820, 1180], ['laptop', 1366, 768]] as const) {
  test(`business app at ${size}`, async ({ page }) => {
    await page.setViewportSize({ width, height })
    const shot = async (name: string) => {
      await page.waitForLoadState('networkidle')
      const wide = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)
      if (wide > 0) console.log(`${size} ${name}: page is ${wide}px too wide`)
      await page.screenshot({ path: `${shots}/${size}-${name}.png`, fullPage: true })
    }
    await page.goto('/login'); await shot('login')
    await page.goto('/register'); await shot('register-1')
    page.on('console', (m) => { if (m.type() === 'error' && !m.text().includes('401')) console.log(size, m.text().slice(0, 300)) })
    await register(page, { industry: 'Medical Shop', name: 'Sri Meenakshi Medicals', gst: 'Registered for GST' })
    for (const language of ['English', 'தமிழ்']) {
      const tag = language === 'English' ? 'en' : 'ta'
      await page.goto('/')

      if (width < 1024) await page.locator('button[aria-controls=menu]').click()
      await page.getByRole('button', { name: language }).click()
      await page.locator(`html[lang=${tag}]`).waitFor()
      for (const path of ['', 'settings/business', 'settings/modules', 'settings/fields', 'settings/invoice', 'settings/users', 'settings/activity', 'account']) {
        await page.goto(`/${path}`); await shot(`${tag}-${path.replace('/', '-') || 'home'}`)
      }
    }
  })

  test(`products and stock at ${size}`, async ({ page }) => {
    await page.setViewportSize({ width, height })
    const shot = async (name: string) => {
      await page.waitForLoadState('networkidle')
      const wide = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)
      if (wide > 0) console.log(`${size} ${name}: page is ${wide}px too wide`)
      await page.screenshot({ path: `${shots}/${size}-${name}.png`, fullPage: true })
    }
    page.on('console', (m) => { if (m.type() === 'error' && !m.text().includes('401')) console.log(size, m.text().slice(0, 300)) })
    await register(page, { industry: 'Bike Spare Parts', name: 'Sri Murugan Auto Spares', gst: 'Registered for GST' })
    await page.goto('/products'); await shot('en-products-empty')
    const supplier = await send(page, 'POST', '/suppliers', { name: 'Kovai Agencies', mobile: '9840011111' })
    const ids: number[] = []
    for (const [name, brand, stock, min, price] of [['Brake shoe front', 'TVS', '40', '10', '180'], ['Clutch plate set with springs and steel plates for 100cc', 'Rolon', '3', '5', '1250.50'], ['Engine oil 20W40', 'Castrol', '0', '6', '410'], ['சங்கிலி உறை', 'Rolon', '12.5', '2', '95']])
      ids.push((await send(page, 'POST', '/products', { name, brand, category: 'Engine', unit: 'Nos', code: `P${price}`, selling_price: price, purchase_price: '80', opening_stock: stock, min_stock: min, hsn_code: '8714', gst_rate: '18', vehicle_model: 'Splendor Plus' })).id)
    await send(page, 'PUT', `/products/${ids[1]}/suppliers`, { suppliers: [{ supplier_id: supplier.id, supplier_code: 'KA-77' }] })
    const customer = await send(page, 'POST', '/customers', { name: 'Anbu Traders', mobile: '9840012345', gstin: '33AAAAA0000A1Z9', state_code: '33', city: 'Madurai' })
    await send(page, 'POST', '/stock/adjustments', { client_key: crypto.randomUUID(), reason: 'count', lines: [{ product_id: ids[0], counted: '38' }, { product_id: ids[1], counted: '4' }] })
    for (const tag of ['en', 'ta']) {
      await page.goto('/')
      if (width < 1024) await page.locator('button[aria-controls=menu]').click()
      await page.getByRole('button', { name: tag === 'en' ? 'English' : 'தமிழ்' }).click()
      await page.locator(`html[lang=${tag}]`).waitFor()
      for (const path of ['', 'products', 'products/new', `products/${ids[1]}`, 'products/import', 'customers', `customers/${customer.id}`, 'stock', 'stock/adjustments']) { await page.goto(`/${path}`); await shot(`${tag}-${path.replace(/\/\d+/, '-one').replace('/', '-') || 'home-stocked'}`) }
      if (width < 1024) { await page.goto('/products'); await page.locator('button[aria-controls=menu]').click(); await page.screenshot({ path: `${shots}/${size}-${tag}-menu.png` }) }
      await page.goto('/stock/new')
      await page.locator('select').first().selectOption('count')
      const find = page.getByRole('combobox').last()
      await find.fill('brake'); await page.locator('[role=option]').first().click()
      await page.keyboard.type('35')
      await find.fill('engine'); await page.locator('[role=option]').first().waitFor(); await shot(`${tag}-stock-new`)
    }
    await page.goto('/products/import')
    await page.locator('input[type=file]').setInputFiles({ name: 'my parts.csv', mimeType: 'text/csv', buffer: Buffer.from('Product name,Unit,Selling price,Colour\nMirror,Nos,220,Red\nHorn,Nos,abc,\nBrake shoe front,Nos,180,\n') })
    await page.getByRole('table').waitFor(); await shot('ta-import-checked')
  })

  test(`platform console at ${size}`, async ({ page }) => {
    await page.setViewportSize({ width, height })
    const shot = async (name: string) => {
      await page.waitForLoadState('networkidle')
      const wide = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)
      if (wide > 0) console.log(`${size} console ${name}: page is ${wide}px too wide`)
      await page.screenshot({ path: `${shots}/${size}-console-${name}.png`, fullPage: true })
    }
    await register(page, { industry: 'Medical Shop', name: `Console look ${size}` })
    const at = CONSOLE
    await page.goto(at); await shot('sign-in')
    await page.getByLabel('Email').fill('admin@example.test')
    await page.getByLabel('Password').fill(PASSWORD)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await page.getByRole('heading', { name: 'Overview' }).waitFor()
    page.on('console', (m) => { if (m.type() === 'error') console.log(size, m.text().slice(0, 300)) })
    for (const path of ['', 'businesses', 'businesses/new', 'industries', 'plans', 'modules', 'audit', 'support', 'settings']) { await page.goto(`${at}/${path}`); await shot(path.replace('/', '-') || 'overview') }
    if (width < 1024) { await page.locator('button[aria-controls=menu]').click(); await page.screenshot({ path: `${shots}/${size}-console-menu.png` }) }
    await page.goto(`${at}/businesses`)
    await page.getByRole('link', { name: `Console look ${size}` }).first().click(); await shot('business')
    await page.goto(`${at}/industries`)
    await page.getByRole('button', { name: 'Add industry' }).click(); await shot('industry-edit')
  })
}
