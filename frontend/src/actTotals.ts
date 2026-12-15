/**
 * The sums of an act computed in the browser the way the server computes them: each line's
 * quantity × price rounded half up to the kopiyka, their total without VAT, VAT computed once on
 * that total and rounded the same way, and the total with VAT. Quantities and sums are whole numbers
 * of hundredths and prices whole numbers of ten-thousandths, held as BigInt, so no product or sum
 * passes through a float.
 */

/** "35.5" or "35,50" → 3550n; null when the text is not a number with at most two decimals. */
export function toHundredths(value: string): bigint | null {
  const match = /^(\d+)(?:[.,](\d{1,2}))?$/.exec(value.trim().replace(/\s/g, ''))
  if (!match) {
    return null
  }
  return BigInt(match[1]) * 100n + BigInt((match[2] ?? '').padEnd(2, '0'))
}

/** A price as the server sends it, "14.3375" or "14.33" → 143375n or 143300n; 0n when unreadable. */
function toTenThousandths(value: string): bigint {
  const match = /^(\d+)(?:\.(\d{1,4}))?$/.exec(value)
  return match ? BigInt(match[1]) * 10000n + BigInt((match[2] ?? '').padEnd(4, '0')) : 0n
}

/** 123456n → "1234.56". */
export function fromHundredths(value: bigint): string {
  const digits = value.toString().padStart(3, '0')
  return `${digits.slice(0, -2)}.${digits.slice(-2)}`
}

/** value / divisor rounded half up, for values that are not negative. */
function divideHalfUp(value: bigint, divisor: bigint): bigint {
  return (value * 2n + divisor) / (divisor * 2n)
}

/**
 * The VAT rate the server sends ("0.20") as whole percent (20). The rate has two decimals, so the
 * percentage is always whole; rounding removes the float error of the multiplication.
 */
export function vatPercent(rate: string): number {
  return Math.round(Number(rate) * 100)
}

export interface TotalsLine {
  price: string
  quantity: bigint
}

export interface ActSums {
  lineSums: bigint[]
  sumWithoutVat: bigint
  vat: bigint
  total: bigint
}

export function actSums(lines: TotalsLine[], vatRate: string): ActSums {
  // quantity in hundredths × price in ten-thousandths gives millionths
  const lineSums = lines.map((line) => divideHalfUp(line.quantity * toTenThousandths(line.price), 10000n))
  const sumWithoutVat = lineSums.reduce((sum, lineSum) => sum + lineSum, 0n)
  const vat = divideHalfUp(sumWithoutVat * BigInt(vatPercent(vatRate)), 100n)
  return { lineSums, sumWithoutVat, vat, total: sumWithoutVat + vat }
}
