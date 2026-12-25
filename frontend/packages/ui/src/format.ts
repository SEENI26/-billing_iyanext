import { parts, written } from './decimal'
import type { Language } from './types'

type Exact = Intl.StringNumericLiteral
const locale = (language: Language) => (language === 'ta' ? 'ta-IN' : 'en-IN')

/** Money as it is written in India. The text goes in as it came, so nothing is rounded by the browser. */
export const money = (value: string | null | undefined, language: Language): string =>
  value == null || value === '' ? '' : new Intl.NumberFormat(locale(language), { style: 'currency', currency: 'INR', minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(value as Exact)

export const quantity = (value: string | null | undefined, unit?: string | null): string =>
  value == null || value === '' ? '' : `${new Intl.NumberFormat('en-IN', { maximumFractionDigits: 4 }).format(value as Exact)}${unit ? ` ${unit}` : ''}`

/** a − b for quantities, exactly; null if either is not a quantity yet. */
export function difference(a: string, b: string): string | null {
  const [x, y] = [parts(a, 3), parts(b, 3)]
  return x === null || y === null ? null : written(x - y, 3).replace(/\.?0+$/, '')
}

export const negated = (value: string): string => difference('0', value) ?? value
