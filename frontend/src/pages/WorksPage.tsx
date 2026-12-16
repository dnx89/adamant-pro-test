import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { api, dateTimeInput, decimalInput, localDateTimeInput } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { Field } from '../components/Field'
import { AddWorkForm } from '../components/AddWorkForm'
import { useAction, useLoad } from '../components/hooks'
import { LineSelect } from '../components/LineSelect'
import { WorkSubjectFields } from '../components/WorkSubjectFields'
import { formatDateTime, formatPrice, formatQuantity, messageLink, workTitle } from '../format'
import type { EstimateLine, Work } from '../types'
import { ADDITIONAL, SUBJECT_FIELDS, emptySubject, subjectBody } from '../workSubject'

const loadLines = () => api.get<EstimateLine[]>('/api/estimate')
const loadWorks = () => api.get<Work[]>('/api/works')

interface RowProps {
  work: Work
  lines: EstimateLine[]
  onDone: () => unknown
  /** Whether the work is chosen for a new act; null when it has nothing free to give one. */
  chosen: boolean | null
  onChoose: (on: boolean) => void
}

function WorkRow({ work, lines, onDone, chosen, onChoose }: RowProps) {
  const [editing, setEditing] = useState(false)
  const additional = work.estimateLineId === null
  const [lineId, setLineId] = useState(String(work.estimateLineId))
  const [details, setDetails] = useState({ ...emptySubject, name: work.name, unit: work.unit, price: work.price ?? '' })
  const [quantity, setQuantity] = useState(work.quantity)
  const [performedAt, setPerformedAt] = useState(() => localDateTimeInput(new Date(work.performedAt)))
  const action = useAction(() => { setEditing(false); return onDone() })
  const unit = additional ? details.unit : lines.find((line) => String(line.id) === lineId)?.unit ?? work.unit

  const save = () => action.run((excess) => api.patch(`/api/works/${work.id}`, {
    ...(additional ? subjectBody({ ...details, lineId: ADDITIONAL }) : { estimateLineId: Number(lineId) }),
    quantity: decimalInput(quantity),
    performedAt: dateTimeInput(performedAt),
    ...(excess !== undefined ? { overEstimateConfirmed: excess } : {}),
  }))
  // the fields are filled from the row on every opening, so what was typed before a cancel is gone
  const startEditing = () => {
    setLineId(String(work.estimateLineId))
    setDetails({ ...emptySubject, name: work.name, unit: work.unit, price: work.price ?? '' })
    setQuantity(work.quantity)
    setPerformedAt(localDateTimeInput(new Date(work.performedAt)))
    setEditing(true)
  }
  const reject = () => action.run(() => api.post(`/api/works/${work.id}/reject`))
  const restore = () => action.run((excess) => api.post(`/api/works/${work.id}/restore`, { overEstimateConfirmed: excess ?? null }))

  return (
    <tr>
      <td>{chosen !== null && <input type="checkbox" checked={chosen} onChange={(event) => onChoose(event.target.checked)} />}</td>
      <td>{work.id}</td>
      <td>
        {workTitle(work)}
        {additional && <div className="note">додаткова робота, {formatPrice(work.price ?? '0')} за {work.unit}</div>}
      </td>
      <td>{work.sourceMessageExternalId !== null ? <Link to={messageLink(work.sourceMessageExternalId)}>{work.sourceMessageExternalId}</Link> : 'вручну'}</td>
      <td>{formatDateTime(work.performedAt)}</td>
      <td className="num">{formatQuantity(work.quantity, work.unit)}</td>
      <td className="num">{formatQuantity(work.inActs, work.unit)}</td>
      <td className="num">{formatQuantity(work.free, work.unit)}</td>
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
            <Field error={action.fields.performedAt}><input type="datetime-local" value={performedAt} onChange={(event) => setPerformedAt(event.target.value)} /></Field>{' '}
            <button type="button" disabled={action.busy} onClick={() => void save()}>Зберегти</button>
            <button type="button" onClick={() => { setEditing(false); action.cancel() }}>Скасувати</button>
          </>
        ) : (
          <>
            <button type="button" onClick={startEditing}>Виправити</button>
            <button type="button" disabled={action.busy} onClick={() => void reject()}>Відхилити</button>
          </>
        )}
        <ActionFeedback action={action} unit={unit} shown={editing ? [...SUBJECT_FIELDS, 'quantity', 'performedAt'] : []} />
      </td>
    </tr>
  )
}

export function WorksPage() {
  const works = useLoad(loadWorks)
  const lines = useLoad(loadLines)
  const [adding, setAdding] = useState(false)
  const [chosen, setChosen] = useState<Set<number>>(new Set())
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const onlyWork = params.get('work')
  const [workInput, setWorkInput] = useState(onlyWork ?? '')
  // the table is filtered once typing stops, not on every digit
  useEffect(() => {
    if (workInput === (onlyWork ?? '')) {
      return
    }
    const timer = setTimeout(() => setParams(workInput === '' ? {} : { work: workInput }, { replace: true }), 600)
    return () => clearTimeout(timer)
  }, [workInput, onlyWork, setParams])
  const showAll = () => {
    setWorkInput('')
    setParams({})
  }
  const shown = works.data?.filter((work) => onlyWork === null || String(work.id) === onlyWork)

  const choose = (id: number, on: boolean) => setChosen((current) => {
    const next = new Set(current)
    if (on) { next.add(id) } else { next.delete(id) }
    return next
  })

  const reloadAll = useCallback(async () => {
    await Promise.all([works.reload(), lines.reload()])
  }, [works, lines])

  return (
    <>
      <h1>Роботи</h1>
      <div className="form">
        <button type="button" onClick={() => setAdding(!adding)}>Внести роботу</button>{' '}
        <button type="button" disabled={chosen.size === 0} onClick={() => navigate(`/acts/new?works=${[...chosen].join(',')}`)}>
          Створити акт з обраних{chosen.size > 0 && ` (${chosen.size})`}
        </button>
      </div>
      {adding && <AddWorkForm lines={lines.data ?? []} onDone={() => { setAdding(false); return reloadAll() }} />}
      <div className="filters">
        <input type="number" min="1" placeholder="№ роботи" value={workInput} onChange={(event) => setWorkInput(event.target.value)} />
        {onlyWork && <button type="button" onClick={showAll}>Показати всі</button>}
      </div>
      {onlyWork && shown?.length === 0 && <p className="muted">Роботи № {onlyWork} немає.</p>}
      {works.error && <div className="error">{works.error}</div>}
      <table>
        <thead>
          <tr><th></th><th>№</th><th>Робота</th><th>Джерело</th><th>Дата</th><th className="num">Кількість</th><th className="num">В актах</th><th className="num">Вільно</th><th>Коментар</th><th></th></tr>
        </thead>
        <tbody>
          {shown?.map((work) => (
            <WorkRow
              key={`${work.id}-${work.quantity}-${work.performedAt}-${work.estimateLineId}-${work.name}-${work.unit}-${work.price}-${work.rejected}`}
              work={work}
              lines={lines.data ?? []}
              onDone={reloadAll}
              chosen={!work.rejected && work.free !== '0.00' ? chosen.has(work.id) : null}
              onChoose={(on) => choose(work.id, on)}
            />
          ))}
        </tbody>
      </table>
      {works.data?.length === 0 && <p className="muted">Робіт немає.</p>}
    </>
  )
}
