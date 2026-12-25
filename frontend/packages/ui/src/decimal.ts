/** Exact arithmetic for money and quantities: whole numbers of the smallest part, never floats. */

/** "12.5" with 3 places is 12500n. Null if it is not a plain number, or has more decimals than are kept. */
export function parts(text: string, places: number): bigint | null {
  const m = /^(-?)(\d+)(?:\.(\d+))?$/.exec(text.trim())
  if (!m) return null
  const decimals = (m[3] ?? '').padEnd(places, '0')
  return /^0*$/.test(decimals.slice(places)) ? BigInt(`${m[1]}${m[2]}${decimals.slice(0, places)}`) : null
}

export function written(value: bigint, places: number): string {
  const digits = String(value < 0n ? -value : value).padStart(places + 1, '0')
  return `${value < 0n ? '-' : ''}${digits.slice(0, digits.length - places)}${places ? `.${digits.slice(-places)}` : ''}`
}

/** a ÷ b, rounded half away from zero, the way people round money. b is above zero. */
export function divided(a: bigint, b: bigint): bigint {
  const size = ((a < 0n ? -a : a) * 2n + b) / (b * 2n)
  return a < 0n ? -size : size
}
