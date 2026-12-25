import { readdirSync, readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { expect, it } from 'vitest'
import en from './i18n/en.json'
import ta from './i18n/ta.json'

const root = resolve(import.meta.dirname, '../../..')
const files = ['packages/ui/src', 'apps/tenant/src', 'apps/platform/src'].flatMap((dir) => {
  try { return readdirSync(join(root, dir), { recursive: true, encoding: 'utf8' }).filter((f) => /\.tsx?$/.test(f) && !f.includes('.test.')).map((f) => join(root, dir, f)) } catch { return [] }
}).map((path) => ({ path: path.slice(root.length + 1), text: readFileSync(path, 'utf8') }))

const texts: Record<string, string> = en
const placeholders = (text: string) => [...text.matchAll(/\{\{(\w+)\}\}/g)].map((m) => m[1]).sort()

it('has the same texts, with the same blanks, in both languages', () => {
  expect(Object.keys(ta).sort()).toEqual(Object.keys(en).sort())
  const tamil: Record<string, string> = ta
  for (const [key, text] of Object.entries(texts)) {
    expect(tamil[key], key).toBeTruthy()
    expect(placeholders(tamil[key]!), key).toEqual(placeholders(text))
  }
})

it('has a text for every key the screens use', () => {
  const missing: string[] = []
  for (const { path, text } of files) {
    for (const call of text.matchAll(/\bt\(((?:[^()]|\([^()]*\))*)\)/g)) {
      const key = call[1]!.split(/,\s*\{/)[0]!
      // `cond ? 'a' : 'b'` : the parts after ? and : are keys, those before are not.
      const names = key.includes('?') ? [...key.matchAll(/[?:]\s*'([\w.-]+)'/g)] : [...key.matchAll(/^'([\w.-]+)'/g)]
      for (const [, name] of names) if (!(name! in texts)) missing.push(`${path}: ${name}`)
      const prefix = key.match(/`(\w+_)\$\{/)?.[1]
      if (prefix && !Object.keys(texts).some((k) => k.startsWith(prefix))) missing.push(`${path}: ${prefix}*`)
    }
  }
  expect(missing).toEqual([])
})

it('names no industry: what a business sees comes only from the server', () => {
  const catalogue = readFileSync(join(root, '../backend/database/catalogue/industries.php'), 'utf8')
  const INDUSTRIES = [...catalogue.matchAll(/^ {8}'(\w+)' => \['name'/gm)].map((m) => m[1]!)
  expect(INDUSTRIES.length).toBeGreaterThan(10)
  const found = files.flatMap(({ path, text }) => INDUSTRIES.filter((key) => new RegExp(`['"\`]${key}['"\`]`).test(text)).map((key) => `${path}: ${key}`))
  expect(found).toEqual([])
})

it('has words for everything the activity log records', () => {
  const app = join(root, '../backend/app/Modules')
  const code = readdirSync(app, { recursive: true, encoding: 'utf8' }).filter((f) => f.endsWith('.php') && !f.startsWith('Platform')).map((f) => readFileSync(join(app, f), 'utf8')).join('\n')
  const actions = [...code.matchAll(/->(?:record|changed)\((?:\$\w+ \? )?'([\w.]+)'/g)].map((m) => m[1]!)
  expect(actions.length).toBeGreaterThan(10)
  expect(actions.filter((a) => a.includes('.') && !a.endsWith('.') && !(`did_${a}` in texts))).toEqual([])
})
