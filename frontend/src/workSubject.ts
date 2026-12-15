import { decimalInput } from './api'
import type { EstimateLine } from './types'

/** The value of the line choice for an additional work, which has no estimate line. */
export const ADDITIONAL = 'additional'

/** What a work is, as the form holds it: an estimate line id, or ADDITIONAL with the work's own name, unit and price. */
export interface WorkSubject {
  lineId: string
  name: string
  unit: string
  price: string
}

export const emptySubject: WorkSubject = { lineId: '', name: '', unit: 'шт', price: '' }

/** The fields of a request that name the subject; none when nothing is chosen. */
export function subjectBody(subject: WorkSubject): Record<string, string | number> {
  if (subject.lineId === ADDITIONAL) {
    return { name: subject.name, unit: subject.unit, price: decimalInput(subject.price) }
  }
  return subject.lineId === '' ? {} : { estimateLineId: Number(subject.lineId) }
}

/** The unit the quantity is counted in for this subject, if one is chosen. */
export function subjectUnit(subject: WorkSubject, lines: EstimateLine[]): string | undefined {
  return subject.lineId === ADDITIONAL ? subject.unit : lines.find((line) => String(line.id) === subject.lineId)?.unit
}

export const SUBJECT_FIELDS = ['estimateLineId', 'name', 'unit', 'price']
