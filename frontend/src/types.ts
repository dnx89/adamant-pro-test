export interface EstimateLine {
  id: number
  number: number
  name: string
  unit: string
  price: string
  estimateQuantity: string
  confirmed: string
  inActs: string
  available: string
  overEstimate: string | null
}

/** A work on an estimate line, or an additional work, which has no line and carries its own price. */
export interface Work {
  id: number
  estimateLineId: number | null
  estimateLineNumber: number | null
  name: string
  unit: string
  price: string | null
  quantity: string
  comment: string | null
  rejected: boolean
}
