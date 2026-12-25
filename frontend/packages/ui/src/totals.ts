import { divided, parts, written } from './decimal'

/*
 * Works out a bill while someone types. The server's Documents/BillCalculator.php does the same and its figures are the
 * ones saved; both must give the figures in shared/bill-cases.json. Change one, change both.
 */

export type TaxMode = 'none' | 'same_state' | 'other_state'
export interface Discount { type: 'percent' | 'amount'; value: string }
export interface BillInputLine { quantity: string; rate: string; discount: Discount | null; gst_rate: string | null }
export interface BillInput { tax: TaxMode; inclusive: boolean; round: boolean; discount: Discount | null; lines: BillInputLine[] }

interface Taxed { taxable: string; cgst: string; sgst: string; igst: string }
export interface LineFigures extends Taxed { gross: string; discount: string; bill_discount: string; total: string }
export interface BillFigures extends Taxed {
  lines: LineFigures[]
  discount: string
  round_off: string
  total: string
  by_rate: (Taxed & { gst_rate: string | null })[]
}

const sum = (values: bigint[]) => values.reduce((total, value) => total + value, 0n)
const money = (paise: bigint) => written(paise, 2)

/** Thrown inside this file only: something typed is not a number that can be used yet. */
class Unfinished extends Error {}

function read(text: string, places: number, max?: bigint): bigint {
  const value = parts(text, places)
  if (value === null || value < 0n || (max !== undefined && value > max)) throw new Unfinished()
  return value
}

const discountOn = (discount: Discount | null, of: bigint) =>
  !discount ? 0n : discount.type === 'percent' ? divided(of * read(discount.value, 4, 1_000_000n), 1_000_000n) : read(discount.value, 2, of)

/** Whole paise first, then one more each to the lines that lost most by it, earlier lines first. */
function shared(discount: bigint, nets: bigint[]): bigint[] {
  const all = sum(nets)
  if (all === 0n) return nets.map(() => 0n)
  const shares = nets.map((net) => (discount * net) / all)
  const lost = nets.map((net) => (discount * net) % all)
  const order = nets.map((_, i) => i).sort((a, b) => (lost[a] === lost[b] ? a - b : lost[a]! > lost[b]! ? -1 : 1))
  for (const i of order.slice(0, Number(discount - sum(shares)))) shares[i]! += 1n
  return shares
}

function work(bill: BillInput): BillFigures {
  const typed = bill.lines.map((line) => {
    const gross = divided(read(line.quantity, 3) * read(line.rate, 4), 100_000n)
    const discount = discountOn(line.discount, gross)
    return { gross, discount, net: gross - discount, rate: line.gst_rate === null ? null : read(line.gst_rate, 2, 10_000n) }
  })
  const nets = typed.map((line) => line.net)
  const shares = shared(discountOn(bill.discount, sum(nets)), nets)

  const lines = typed.map(({ gross, discount, net, rate }, i) => {
    const value = net - shares[i]!
    const part = (of: bigint) => divided(value * (rate ?? 0n), of * (10_000n + (bill.inclusive ? (rate ?? 0n) : 0n)))
    const half = bill.tax === 'same_state' ? part(2n) : 0n
    const igst = bill.tax === 'other_state' ? part(1n) : 0n
    const taxes = half * 2n + igst
    const taxable = bill.inclusive ? value - taxes : value
    return { rate, gross, discount, bill_discount: shares[i]!, taxable, cgst: half, sgst: half, igst, total: taxable + taxes }
  })

  const added = (of: typeof lines): Taxed => ({
    taxable: money(sum(of.map((l) => l.taxable))), cgst: money(sum(of.map((l) => l.cgst))), sgst: money(sum(of.map((l) => l.sgst))), igst: money(sum(of.map((l) => l.igst))),
  })
  const exact = sum(lines.map((l) => l.total))
  const total = bill.round ? divided(exact, 100n) * 100n : exact
  // A rate nobody has set yet comes first.
  const rates = [...new Set(lines.map((l) => l.rate))].sort((a, b) => Number((a ?? -1n) - (b ?? -1n)))

  return {
    lines: lines.map(({ rate: _, ...figures }) => Object.fromEntries(Object.entries(figures).map(([key, value]) => [key, money(value)])) as unknown as LineFigures),
    discount: money(sum(lines.map((l) => l.discount + l.bill_discount))),
    ...added(lines),
    round_off: money(total - exact),
    total: money(total),
    by_rate: bill.tax === 'none' ? [] : rates.map((rate) => ({ gst_rate: rate === null ? null : written(rate, 2), ...added(lines.filter((l) => l.rate === rate)) })),
  }
}

/** Null while something on the bill is not a usable number. */
export function billFigures(bill: BillInput): BillFigures | null {
  try {
    return work(bill)
  } catch (error) {
    if (error instanceof Unfinished) return null
    throw error
  }
}
