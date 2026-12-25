import type { Language } from './types'

type Exact = Intl.StringNumericLiteral
const locale = (language: Language) => (language === 'ta' ? 'ta-IN' : 'en-IN')

/** Money as it is written in India. The text goes in as it came, so nothing is rounded by the browser. */
export const money = (value: string | null | undefined, language: Language): string =>
  value == null || value === '' ? '' : new Intl.NumberFormat(locale(language), { style: 'currency', currency: 'INR', minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(value as Exact)

export const quantity = (value: string | null | undefined, unit?: string | null): string =>
  value == null || value === '' ? '' : `${new Intl.NumberFormat('en-IN', { maximumFractionDigits: 4 }).format(value as Exact)}${unit ? ` ${unit}` : ''}`

const DIGITS = 3
const thousandths = (text: string): bigint | null => {
  const m = /^(-?)(\d+)(?:\.(\d{1,3}))?$/.exec(text.trim())
  return m ? BigInt(`${m[1]}${m[2]}${(m[3] ?? '').padEnd(DIGITS, '0')}`) : null
}

/** a − b for quantities, exactly; null if either is not a quantity yet. */
export function difference(a: string, b: string): string | null {
  const [x, y] = [thousandths(a), thousandths(b)]
  if (x === null || y === null) return null
  const result = x - y
  const digits = String(result < 0n ? -result : result).padStart(DIGITS + 1, '0')
  const rest = digits.slice(-DIGITS).replace(/0+$/, '')
  return `${result < 0n ? '-' : ''}${digits.slice(0, -DIGITS)}${rest && `.${rest}`}`
}

export const negated = (value: string): string => difference('0', value) ?? value
