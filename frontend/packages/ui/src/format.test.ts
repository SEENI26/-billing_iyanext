import { expect, it } from 'vitest'
import { formatDate, moneySign, setRegion, difference, money, negated, quantity } from './index'

it('writes money the Indian way, without rounding it', () => {
  expect(money('125000.5', 'en')).toBe('₹1,25,000.50')
  expect(money('0.1', 'en')).toBe('₹0.10')
  expect(money('0.1250', 'ta')).toBe('₹0.125')
  expect(money('9007199254740993.01', 'en')).toBe('₹9,00,71,99,25,47,40,993.01')
  expect(money(null, 'en')).toBe('')
})

it('writes a quantity without empty decimals', () => {
  expect(quantity('12.500', 'Kg')).toBe('12.5 Kg')
  expect(quantity('-1250.000')).toBe('-1,250')
  expect(quantity('0.000', 'Nos')).toBe('0 Nos')
  expect(quantity(null)).toBe('')
})

it('subtracts quantities exactly', () => {
  expect(difference('7', '10.000')).toBe('-3')
  expect(difference('0.3', '0.1')).toBe('0.2')
  expect(difference('1.005', '-2.5')).toBe('3.505')
  expect(difference('10', '10.000')).toBe('0')
  expect(difference('abc', '1')).toBeNull()
  expect(negated('2.5')).toBe('-2.5')
})

it('counts in the money and by the clock of the business', () => {
  setRegion({ currency: 'USD', timezone: 'America/New_York' })
  expect(money('1250', 'en')).toBe('$1,250.00')
  expect(moneySign('en')).toBe('$')
  expect(formatDate('2026-12-25', 'en')).toBe('25 Dec 2026')
  expect(formatDate('2026-12-25T03:00:00Z', 'en')).toBe('24 Dec 2026')
  setRegion({ currency: 'INR', timezone: 'Asia/Kolkata' })
  expect(formatDate('2026-12-25T20:00:00Z', 'en')).toBe('26 Dec 2026')
})
