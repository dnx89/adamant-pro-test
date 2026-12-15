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
  inActs: string
  free: string
  comment: string | null
  /** When the work was done, ISO 8601 with an offset. */
  performedAt: string
  rejected: boolean
}

export type ActStatus = 'draft' | 'sent' | 'approved' | 'cancelled'

export interface ActSummary {
  id: number
  number: number
  periodFrom: string
  periodTo: string
  status: ActStatus
  sumWithoutVat: string
  vat: string
  total: string
}

export interface ActWork {
  workId: number
  quantity: string
  comment: string | null
  performedAt: string
  workRejected: boolean
}

/** An act line: the act's works on one estimate line at one price, or one additional work. */
export interface ActLine {
  estimateLineId: number | null
  estimateLineNumber: number | null
  name: string
  unit: string
  quantity: string
  price: string
  sum: string
  works: ActWork[]
}

export interface Act {
  id: number
  number: number
  periodFrom: string
  periodTo: string
  status: ActStatus
  vatRate: string
  lines: ActLine[]
  sumWithoutVat: string
  vat: string
  total: string
}
