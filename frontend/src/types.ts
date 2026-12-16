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
  /** The id in the chat file of the message the work came from; null for a work added without one. */
  sourceMessageExternalId: string | null
  rejected: boolean
}

/** A work that can still be added to an act, with the price it would enter the act at. */
export interface SelectableWork {
  id: number
  estimateLineId: number | null
  estimateLineNumber: number | null
  name: string
  unit: string
  price: string
  free: string
  comment: string | null
  performedAt: string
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
  maxQuantity: string
  comment: string | null
  performedAt: string
  workRejected: boolean
}

/** A work the engineer added from a message by hand. */
export interface MessageWork {
  workId: number
  estimateLineNumber: number | null
  name: string
  unit: string
  quantity: string
  rejected: boolean
}

/** An act line: the act's works on one estimate line at one price, or one additional work. */
export interface ActLine {
  estimateLineId: number | null
  estimateLineNumber: number | null
  name: string
  unit: string
  quantity: string
  price: string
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
}

export interface Upload {
  id: number
  uploadedAt: string
  fileName: string
  newCount: number
  duplicateCount: number
  conflictCount: number
  conflictIds: string[]
  rejectionReason: string | null
  toParse: number
}

export type MessageStatus = 'new' | 'duplicate' | 'duplicate_differs'

export interface Message {
  id: number
  chat: string
  externalId: string
  sentAt: string
  author: string
  authorName: string | null
  authorRole: string | null
  text: string
  forwardedFromAuthor: string | null
  forwardedFromSentAt: string | null
  forwardOfExternalId: string | null
  attachments: string[]
  parsingState: ParsingState | null
  failureReason: string | null
  noWork: boolean
  uploadId: number
  uploadedAt: string
  uploadFileName: string
  status: MessageStatus
  proposals: Proposal[]
  /** The works the engineer added from the message by hand, in the order added. */
  works: MessageWork[]
}

export interface Status {
  parsingAvailable: boolean
  parsingUnavailableReason: string | null
}

export interface CandidateLine {
  id: number
  number: number
  name: string
  unit: string
}

export type ProposalKind = 'work' | 'question' | 'additional_work' | 'correction' | 'repeat'
export type ProposalState = 'waiting' | 'confirmed' | 'rejected' | 'information'

export interface Proposal {
  id: number
  kind: ProposalKind
  state: ProposalState
  estimateLineId: number | null
  estimateLineNumber: number | null
  estimateLineName: string | null
  unit: string | null
  quantity: string | null
  approximate: boolean
  description: string | null
  candidateLines: CandidateLine[]
  unconfirmedNote: string | null
  askingMessageExternalId: string | null
  linkedMessageExternalId: string | null
  correctedQuantity: string | null
  correctingMessageExternalId: string | null
  unusualQuantity: boolean
  /** The work confirmed from the proposal. */
  workId: number | null
  /** For a correction, the work confirmed from the proposal it corrects. */
  linkedMessageWorkId: number | null
}

export type ParsingState = 'not_parsed' | 'parsed' | 'failed'
