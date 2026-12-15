import { useState } from 'react'
import { api, dateTimeInput, decimalInput, localDateTimeInput } from '../api'
import type { EstimateLine } from '../types'
import { ActionFeedback } from './ActionFeedback'
import { Field } from './Field'
import { useAction } from './hooks'
import { SUBJECT_FIELDS, emptySubject, subjectBody, subjectUnit } from '../workSubject'
import { WorkSubjectFields } from './WorkSubjectFields'

/** The form that adds a work. */
export function AddWorkForm({ lines, onDone }: { lines: EstimateLine[]; onDone: () => unknown }) {
  const [subject, setSubject] = useState(emptySubject)
  const [quantity, setQuantity] = useState('')
  const [performedAt, setPerformedAt] = useState(() => localDateTimeInput(new Date()))
  const [comment, setComment] = useState('')
  const action = useAction(onDone)

  const submit = () => action.run((excess) => api.post('/api/works', {
    ...subjectBody(subject),
    quantity: decimalInput(quantity),
    performedAt: dateTimeInput(performedAt),
    ...(comment.trim() !== '' ? { comment } : {}),
    ...(excess !== undefined ? { overEstimateConfirmed: excess } : {}),
  }))

  return (
    <div className="form">
      <WorkSubjectFields lines={lines} value={subject} onChange={setSubject} errors={action.fields} />
      <Field error={action.fields.quantity}><input placeholder="кількість" value={quantity} onChange={(event) => setQuantity(event.target.value)} size={8} /></Field>{' '}
      <Field error={action.fields.performedAt}><input type="datetime-local" value={performedAt} onChange={(event) => setPerformedAt(event.target.value)} /></Field>{' '}
      <Field error={action.fields.comment}><input placeholder="коментар (необов’язково)" value={comment} onChange={(event) => setComment(event.target.value)} /></Field>{' '}
      <button type="button" disabled={action.busy} onClick={() => void submit()}>Внести роботу</button>
      <ActionFeedback action={action} unit={subjectUnit(subject, lines)} shown={[...SUBJECT_FIELDS, 'quantity', 'performedAt', 'comment']} />
    </div>
  )
}
