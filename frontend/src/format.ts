import { localDateTimeInput } from './api'
import type { ActStatus, MessageStatus, ParsingState, Work } from './types'

const groups = new Intl.NumberFormat('uk-UA', { useGrouping: true, maximumFractionDigits: 0 })

/** A decimal string in Ukrainian format, without turning it into a float: "1687.5" → "1 687,50". */
export function formatDecimal(value: string, fractionDigits = 2): string {
  const negative = value.startsWith('-')
  const [integer, fraction = ''] = (negative ? value.slice(1) : value).split('.')
  const grouped = groups.format(BigInt(integer === '' ? '0' : integer))
  const digits = fraction.padEnd(fractionDigits, '0').slice(0, Math.max(fractionDigits, 0))
  return (negative ? '−' : '') + grouped + (digits === '' ? '' : ',' + digits)
}

/** A sum of money with two decimals followed by the hryvnia abbreviation: "2024.4" → "2 024,40". */
export function formatMoney(value: string): string {
  return formatDecimal(value) + ' грн'
}

/** A price as a number, with two decimals or more when the third or fourth is not zero: "16.8700" → "16,87". */
export function formatPriceNumber(value: string): string {
  const [, fraction = ''] = value.split('.')
  return formatDecimal(value, Math.max(2, fraction.replace(/0+$/, '').length))
}

/** A price followed by the hryvnia abbreviation. */
export function formatPrice(value: string): string {
  return formatPriceNumber(value) + ' грн'
}

/** A quantity with its unit; whole quantities lose their ",00". */
export function formatQuantity(value: string | null, unit?: string | null): string {
  if (value === null) {
    return '—'
  }
  const [, fraction = ''] = value.split('.')
  const text = /^0*$/.test(fraction) ? formatDecimal(value, 0) : formatDecimal(value.replace(/0+$/, ''), fraction.replace(/0+$/, '').length)
  return unit ? `${text} ${unit}` : text
}

/** A work as a list names it: "3. Name" for a work on an estimate line, the bare name for an additional work. */
export function workTitle(work: Pick<Work, 'estimateLineNumber' | 'name'>): string {
  return work.estimateLineNumber === null ? work.name : `${work.estimateLineNumber}. ${work.name}`
}

/** "2026-12-05" → "05.12.2026". */
export function formatDate(value: string): string {
  const [year, month, day] = value.slice(0, 10).split('-')
  return `${day}.${month}.${year}`
}

/** "2026-11-03T14:30:00+00:00" → "03.11.2026 16:30" in the browser's time zone. */
export function formatDateTime(value: string): string {
  const local = localDateTimeInput(new Date(value))
  return `${formatDate(local)} ${local.slice(11)}`
}

export const actStatusLabel: Record<ActStatus, string> = {
  draft: 'Чернетка',
  sent: 'Відправлено замовнику',
  approved: 'Узгоджено із замовником',
  cancelled: 'Скасовано',
}

export const messageStatusLabel: Record<MessageStatus, string> = {
  new: 'нове',
  duplicate: 'дублікат',
  duplicate_differs: 'дублікат, інший текст',
}

export const parsingStateLabel: Record<ParsingState, string> = {
  not_parsed: 'не розібрано',
  parsed: 'розібрано',
  failed: 'не вдалося розібрати',
}

/** The address of the works page showing only this work. */
export function workLink(workId: number): string {
  return `/works?work=${workId}`
}

/** The address of one message on the messages page, scrolled to it. */
export function messageLink(externalId: string): string {
  return `/messages?message=${encodeURIComponent(externalId)}#${encodeURIComponent(externalId)}`
}
