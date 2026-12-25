import { expect, it } from 'vitest'
import { billFigures, type BillFigures, type BillInput } from './index'
import file from '../../../../shared/bill-cases.json'

const cases = file.cases as { name: string; bill: BillInput; figures: BillFigures }[]
const refused = file.refused as { name: string; bill: BillInput }[]

it.each(cases)('gives the agreed figures: $name', ({ bill, figures }) => {
  expect(billFigures(bill)).toEqual(figures)
})

it.each(refused)('gives no figures: $name', ({ bill }) => {
  expect(billFigures(bill)).toBeNull()
})

/** Bills nobody chose, the same ones at every run. */
function* randomBills(count: number): Generator<BillInput> {
  let seed = 2627
  const upTo = (max: number) => { seed = (Math.imul(seed, 1103515245) + 12345) >>> 0; return (seed >>> 8) % (max + 1) }
  const number = (whole: number, places: number) => `${upTo(whole)}.${String(upTo(10 ** places - 1)).padStart(places, '0')}`
  const percent = (): BillInput['discount'] => (upTo(2) ? null : { type: 'percent', value: number(99, 2) })
  for (let i = 0; i < count; i++) {
    const lines = Array.from({ length: upTo(11) + 1 }, () => ({ quantity: number(50, 3), rate: number(5000, 4), discount: percent(), gst_rate: ['0', '0.25', '3', '5', '12', '18', '28', '40'][upTo(7)]! }))
    yield { tax: upTo(1) ? 'same_state' : 'other_state', inclusive: !upTo(1), round: !upTo(1), discount: percent(), lines }
  }
}

it('always adds up', () => {
  const paise = (text: string) => BigInt(text.replace('.', ''))
  for (const bill of randomBills(500)) {
    const f = billFigures(bill)!
    const sum = (key: 'gross' | 'discount' | 'bill_discount' | 'total' | 'taxable') => f.lines.reduce((total, line) => total + paise(line[key]), 0n)
    const values = sum('gross') - sum('discount') - sum('bill_discount')
    expect(f.cgst).toBe(f.sgst)
    expect(sum('discount') + sum('bill_discount')).toBe(paise(f.discount))
    expect(sum('total')).toBe(paise(f.total) - paise(f.round_off))
    expect(bill.inclusive ? sum('total') : sum('taxable')).toBe(values)
    if (bill.round) expect(f.total).toMatch(/\.00$/)
  }
})
