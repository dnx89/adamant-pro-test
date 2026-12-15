import { useCallback, useState } from 'react'
import { api, decimalInput } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { Field } from '../components/Field'
import { AddWorkForm } from '../components/AddWorkForm'
import { useAction, useLoad } from '../components/hooks'
import { LineSelect } from '../components/LineSelect'
import { WorkSubjectFields } from '../components/WorkSubjectFields'
import { formatPrice, formatQuantity, workTitle } from '../format'
import type { EstimateLine, Work } from '../types'
import { ADDITIONAL, SUBJECT_FIELDS, emptySubject, subjectBody } from '../workSubject'

const loadLines = () => api.get<EstimateLine[]>('/api/estimate')
const loadWorks = () => api.get<Work[]>('/api/works')

function WorkRow({ work, lines, onDone }: { work: Work; lines: EstimateLine[]; onDone: () => unknown }) {
  const [editing, setEditing] = useState(false)
  const additional = work.estimateLineId === null
  const [lineId, setLineId] = useState(String(work.estimateLineId))
  const [details, setDetails] = useState({ ...emptySubject, name: work.name, unit: work.unit, price: work.price ?? '' })
  const [quantity, setQuantity] = useState(work.quantity)
  const action = useAction(() => { setEditing(false); return onDone() })
  const unit = additional ? details.unit : lines.find((line) => String(line.id) === lineId)?.unit ?? work.unit

  const save = () => action.run((excess) => api.patch(`/api/works/${work.id}`, {
    ...(additional ? subjectBody({ ...details, lineId: ADDITIONAL }) : { estimateLineId: Number(lineId) }),
    quantity: decimalInput(quantity),
    ...(excess !== undefined ? { overEstimateConfirmed: excess } : {}),
  }))
  const reject = () => action.run(() => api.post(`/api/works/${work.id}/reject`))
  const restore = () => action.run((excess) => api.post(`/api/works/${work.id}/restore`, { overEstimateConfirmed: excess ?? null }))

  return (
    <tr>
      <td>
        {workTitle(work)}
        {additional && <div className="note">додаткова робота, {formatPrice(work.price ?? '0')} за {work.unit}</div>}
      </td>
      <td className="num">{formatQuantity(work.quantity, work.unit)}</td>
      <td>{work.comment}</td>
      <td>
        {work.rejected ? (
          <>
            <strong>Відхилена</strong>{' '}
            <button type="button" disabled={action.busy} onClick={() => void restore()}>Повернути</button>
          </>
        ) : editing ? (
          <>
            {additional
              ? <WorkSubjectFields lines={lines} value={details} onChange={setDetails} errors={action.fields} additionalOnly />
              : <><Field error={action.fields.estimateLineId}><LineSelect lines={lines} value={lineId} onChange={setLineId} /></Field>{' '}</>}
            <Field error={action.fields.quantity}><input value={quantity} onChange={(event) => setQuantity(event.target.value)} size={8} /></Field>{' '}
            <button type="button" disabled={action.busy} onClick={() => void save()}>Зберегти</button>
            <button type="button" onClick={() => setEditing(false)}>Скасувати</button>
          </>
        ) : (
          <>
            <button type="button" onClick={() => setEditing(true)}>Виправити</button>
            <button type="button" disabled={action.busy} onClick={() => void reject()}>Відхилити</button>
          </>
        )}
        <ActionFeedback action={action} unit={unit} shown={editing ? [...SUBJECT_FIELDS, 'quantity'] : []} />
      </td>
    </tr>
  )
}

export function WorksPage() {
  const works = useLoad(loadWorks)
  const lines = useLoad(loadLines)
  const [adding, setAdding] = useState(false)

  const reloadAll = useCallback(async () => {
    await Promise.all([works.reload(), lines.reload()])
  }, [works, lines])

  return (
    <>
      <h1>Роботи</h1>
      <div className="form">
        <button type="button" onClick={() => setAdding(!adding)}>Внести роботу</button>
      </div>
      {adding && <AddWorkForm lines={lines.data ?? []} onDone={() => { setAdding(false); return reloadAll() }} />}
      {works.error && <div className="error">{works.error}</div>}
      <table>
        <thead>
          <tr><th>Робота</th><th className="num">Кількість</th><th>Коментар</th><th></th></tr>
        </thead>
        <tbody>
          {works.data?.map((work) => (
            <WorkRow
              key={`${work.id}-${work.quantity}-${work.estimateLineId}-${work.name}-${work.unit}-${work.price}-${work.rejected}`}
              work={work}
              lines={lines.data ?? []}
              onDone={reloadAll}
            />
          ))}
        </tbody>
      </table>
      {works.data?.length === 0 && <p className="muted">Робіт немає.</p>}
    </>
  )
}
