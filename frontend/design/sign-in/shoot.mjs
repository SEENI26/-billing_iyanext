// Photographs the laptop's screen and the receipt for scene.py. Run from frontend/: node design/sign-in/shoot.mjs <folder>
import { chromium } from '@playwright/test'
const out = process.argv[2]
const browser = await chromium.launch()
for (const [name, width, height] of [['screen', 1600, 1000], ['receipt', 640, 1000]]) {
  const page = await browser.newPage({ viewport: { width, height } })
  await page.goto(new URL(`${name}.html`, import.meta.url).href)
  await page.evaluate(() => document.fonts.ready)
  await page.screenshot({ path: `${out}/${name}.png` })
}
await browser.close()
