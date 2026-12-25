import { defineConfig } from '@playwright/test'

const api = 'http://127.0.0.1:8100'
// The business app's port; the console takes the next one. Set E2E_PORT when another program uses them.
const first = Number(process.env.E2E_PORT ??= '5183')
const app = (name: string, port: number) => ({ command: `npx vite apps/${name} --port ${port}`, url: `http://localhost:${port}`, env: { API_TARGET: api }, reuseExistingServer: false })

export default defineConfig({
  testDir: 'e2e',
  outputDir: 'e2e/.results',
  workers: 3,
  fullyParallel: true,
  timeout: 45_000,
  reporter: 'list',
  use: { contextOptions: { reducedMotion: 'reduce' }, baseURL: `http://localhost:${first}`, locale: 'en-IN', screenshot: 'only-on-failure', trace: 'retain-on-failure' },
  webServer: [{ command: '../scripts/e2e-api.sh', url: `${api}/up`, timeout: 60_000, reuseExistingServer: false }, app('tenant', first), app('platform', first + 1)],
})
