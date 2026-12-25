import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import type { UserConfig } from 'vite'

/** The browser only ever talks to the app's own address; the API sits behind it, as in production. */
export function appConfig(root: string, port: number): UserConfig {
  const api = { target: process.env.API_TARGET ?? 'http://127.0.0.1:8000' }
  return {
    root,
    plugins: [react(), tailwindcss()],
    server: { port, strictPort: true, proxy: { '/api': api, '/sanctum': api } },
    build: { outDir: 'dist', emptyOutDir: true },
  }
}
