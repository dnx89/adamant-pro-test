import { Fragment, useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { actSums, fromHundredths, toHundredths, vatPercent } from '../actTotals'
import { api, decimalInput } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { Field } from '../components/Field'
import { useAction, useLoad } from '../components/hooks'
import { actStatusLabel, formatDate, formatDateTime, formatMoney, formatPrice, formatQuantity, workTitle } from '../format'
import type { Act, ActWork, SelectableWork } from '../types'

const loadSelectable = () => api.get<SelectableWork[]>('/api/works/selectable')

const UNREADABLE_QUANTITY = 'Кількість має бути числом, не більше двох знаків після коми.'
const TOTAL_PATHS = ['totals.sumWithoutVat', 'totals.vat', 'totals.total']

/** The draft form: the period and what the act takes from each work, as the engineer typed it. */
interface DraftForm {
  periodFrom: string
  periodTo: string
  quantities: Record<number, string>
  added: SelectableWork[]
}

function draftOf(act: Act): DraftForm {
  const quantities: Record<number, string> = {}
  for (const line of act.lines) {
    for (const work of line.works) {
      quantities[work.workId] = work.quantity
    }
  }
  return { periodFrom: act.periodFrom, periodTo: act.periodTo, quantities, added: [] }
}

/**
 * A line of the draft as the form stands: the act's own lines keep their price, and an added work
 * joins the line of its estimate line at the line's current price or opens a new one at that price.
 * An additional work is a line of its own at its own price.
 */
interface DraftLine {
  key: string
  estimateLineId: number | null
  additionalWorkId: number | null
  number: number | null
  name: string
  unit: string
  price: string
  works: ({ added: false; work: ActWork } | { added: true; work: SelectableWork })[]
}

function draftLines(act: Act, added: SelectableWork[]): DraftLine[] {
  const lines: DraftLine[] = act.lines.map((line) => {
    const additionalWorkId = line.estimateLineId === null ? line.works[0].workId : null
    return {
      key: additionalWorkId !== null ? `work ${additionalWorkId}` : `${line.estimateLineId}@${line.price}`,
      estimateLineId: line.estimateLineId,
      additionalWorkId,
      number: line.estimateLineNumber,
      name: line.name,
      unit: line.unit,
      price: line.price,
      works: line.works.map((work) => ({ added: false as const, work })),
    }
  })
  for (const work of added) {
    const additional = work.estimateLineId === null
    const key = additional ? `work ${work.id}` : `${work.estimateLineId}@${work.price}`
    let line = lines.find((candidate) => candidate.key === key)
    if (!line) {
      line = { key, estimateLineId: work.estimateLineId, additionalWorkId: additional ? work.id : null, number: work.estimateLineNumber, name: work.name, unit: work.unit, price: work.price, works: [] }
      lines.push(line)
    }
    line.works.push({ added: true, work })
  }
  // estimate lines by number, then additional works by name; the order the server lists them in
  return lines.sort((a, b) => (a.number ?? Infinity) - (b.number ?? Infinity)
    || a.name.localeCompare(b.name)
    || a.price.localeCompare(b.price, undefined, { numeric: true })
    || (a.additionalWorkId ?? 0) - (b.additionalWorkId ?? 0))
}

function workId(entry: DraftLine['works'][number]): number {
  return entry.added ? entry.work.id : entry.work.workId
}

export function ActPage() {
  const { id } = useParams()
  const loadAct = useCallback(() => api.get<Act>(`/api/acts/${id}`), [id])
  const act = useLoad(loadAct)
  const selectable = useLoad(loadSelectable)
  const [form, setForm] = useState<DraftForm | null>(null)
  const [toAdd, setToAdd] = useState('')

  useEffect(() => {
    if (act.data) {
      setForm(draftOf(act.data))
    }
  }, [act.data])

  const reloadAll = useCallback(async () => {
    await Promise.all([act.reload(), selectable.reload()])
  }, [act, selectable])
  const action = useAction(reloadAll)

  if (act.error) {
    return <div className="error">{act.error}</div>
  }
  if (!act.data || !form) {
    return <p className="muted">Завантаження…</p>
  }
  const data = act.data
  const editable = data.status === 'draft'

  const lines = draftLines(data, form.added)
  const lineQuantities = lines.map((line) => line.works.reduce<bigint | null>((sum, entry) => {
    const quantity = toHundredths(form.quantities[workId(entry)] || '0')
    return sum === null || quantity === null ? null : sum + quantity
  }, 0n))
  const readable = lineQuantities.every((quantity) => quantity !== null)
  const counted = lines.map((line, index) => ({ line, quantity: lineQuantities[index] ?? 0n })).filter(({ quantity }) => quantity > 0n)
  const sums = actSums(counted.map(({ line, quantity }) => ({ price: line.price, quantity })), data.vatRate)
  const lineSum = (line: DraftLine) => {
    const index = counted.findIndex((entry) => entry.line.key === line.key)
    return index === -1 ? 0n : sums.lineSums[index]
  }
  const shown = { sumWithoutVat: fromHundredths(sums.sumWithoutVat), vat: fromHundredths(sums.vat), total: fromHundredths(sums.total) }

  const items = Object.entries(form.quantities).map(([workId, quantity]) => ({ workId: Number(workId), quantity: decimalInput(quantity) || '0' }))
  const itemPath = (id: number) => `items[${items.findIndex((item) => item.workId === id)}].quantity`
  const linePath = (line: DraftLine) => `totals.lines[${counted.findIndex((entry) => entry.line.key === line.key)}].sum`
  const quantityError = (id: number) => toHundredths(form.quantities[id] || '0') === null ? UNREADABLE_QUANTITY : action.fields[itemPath(id)]
  const shownPaths = ['periodFrom', 'periodTo', ...items.map((item) => itemPath(item.workId)), ...lines.map(linePath), ...TOTAL_PATHS]

  const save = () => action.run(() => api.put(`/api/acts/${data.id}`, {
    periodFrom: form.periodFrom,
    periodTo: form.periodTo,
    items,
    totals: {
      lines: counted.map(({ line }, index) => ({
        ...(line.additionalWorkId !== null ? { additionalWorkId: line.additionalWorkId } : { estimateLineId: line.estimateLineId }),
        price: line.price,
        sum: fromHundredths(sums.lineSums[index]),
      })),
      ...shown,
    },
  }))
  const setQuantity = (workId: number, quantity: string) => setForm({ ...form, quantities: { ...form.quantities, [workId]: quantity } })
  const dirty = JSON.stringify(form) !== JSON.stringify(draftOf(data))
  const changeStatus = (step: 'send' | 'approve' | 'cancel') => action.run(() => api.post(`/api/acts/${data.id}/${step}`))
  const cancel = () => {
    if (window.confirm(`Скасувати акт № ${data.number}? Скасований акт не відновлюється.`)) {
      void changeStatus('cancel')
    }
  }

  const inAct = new Set(Object.keys(form.quantities).map(Number))
  const addable = (selectable.data ?? []).filter((work) => !inAct.has(work.id))
  const addWork = () => {
    const work = addable.find((candidate) => String(candidate.id) === toAdd)
    if (work) {
      setForm({ ...form, quantities: { ...form.quantities, [work.id]: work.free }, added: [...form.added, work] })
      setToAdd('')
    }
  }

  return (
    <>
      <p><Link to="/acts">← Акти</Link></p>
      <h1>Акт виконаних робіт № {data.number}</h1>
      <p>
        Період: {editable ? (
          <>
            <Field error={action.fields.periodFrom}><input type="date" value={form.periodFrom} onChange={(event) => setForm({ ...form, periodFrom: event.target.value })} /></Field> –{' '}
            <Field error={action.fields.periodTo}><input type="date" value={form.periodTo} onChange={(event) => setForm({ ...form, periodTo: event.target.value })} /></Field>
          </>
        ) : <>{formatDate(data.periodFrom)} – {formatDate(data.periodTo)}</>}<br />
        Статус: <strong>{actStatusLabel[data.status]}</strong>
      </p>
      <table>
        <thead>
          <tr><th className="num">№</th><th>Робота</th><th>Од.</th><th className="num">Кількість</th><th className="num">Ціна без ПДВ</th><th className="num">Сума без ПДВ</th></tr>
        </thead>
        <tbody>
          {lines.map((line, index) => (
            <Fragment key={line.key}>
              <tr>
                <td className="num">{line.number ?? '—'}</td>
                <td>{line.name}{line.additionalWorkId !== null && <span className="note"> (додаткова робота)</span>}</td>
                <td>{line.unit}</td>
                <td className="num">{lineQuantities[index] === null ? '—' : formatQuantity(fromHundredths(lineQuantities[index]))}</td>
                <td className="num">{formatPrice(line.price)}</td>
                <td className="num"><Field error={action.fields[linePath(line)]}>{lineQuantities[index] === null ? '—' : formatMoney(fromHundredths(lineSum(line)))}</Field></td>
              </tr>
              {line.works.map((entry) => (
                <tr key={`${line.key}-${workId(entry)}`} className="note">
                  <td></td>
                  <td colSpan={2}>{entry.added && 'Нова: '}робота #{workId(entry)}, {formatDateTime(entry.work.performedAt)}{entry.work.comment && ` — ${entry.work.comment}`}{!entry.added && entry.work.workRejected && ' (відхилена)'}</td>
                  <td className="num">
                    {editable ? (
                      <>
                        <Field error={quantityError(workId(entry))}><input value={form.quantities[workId(entry)] ?? ''} onChange={(event) => setQuantity(workId(entry), event.target.value)} size={8} /></Field>{' '}
                        <span>з {formatQuantity(entry.added ? entry.work.free : entry.work.maxQuantity)}</span>
                      </>
                    ) : formatQuantity(form.quantities[workId(entry)] ?? '0')}
                  </td>
                  <td colSpan={2}></td>
                </tr>
              ))}
            </Fragment>
          ))}
        </tbody>
        <tfoot>
          <tr><td colSpan={5}>Разом без ПДВ</td><td className="num"><Field error={action.fields['totals.sumWithoutVat']}>{readable ? formatMoney(shown.sumWithoutVat) : '—'}</Field></td></tr>
          <tr><td colSpan={5}>ПДВ {vatPercent(data.vatRate)} %</td><td className="num"><Field error={action.fields['totals.vat']}>{readable ? formatMoney(shown.vat) : '—'}</Field></td></tr>
          <tr><td colSpan={5}><strong>Разом з ПДВ</strong></td><td className="num"><Field error={action.fields['totals.total']}><strong>{readable ? formatMoney(shown.total) : '—'}</strong></Field></td></tr>
        </tfoot>
      </table>
      {editable && (
        <div className="form">
          <select value={toAdd} onChange={(event) => setToAdd(event.target.value)}>
            <option value="">— робота з вільним обсягом —</option>
            {addable.map((work) => (
              <option key={work.id} value={work.id}>{workTitle(work)} — вільно {formatQuantity(work.free, work.unit)}</option>
            ))}
          </select>{' '}
          <button type="button" disabled={toAdd === ''} onClick={addWork}>Додати роботу</button>{' '}
          <button type="button" disabled={action.busy || !readable} onClick={() => void save()}>Зберегти</button>
        </div>
      )}
      {(data.status === 'draft' || data.status === 'sent') && (
        <div className="form">
          {data.status === 'draft' && (
            <button type="button" disabled={action.busy || dirty} onClick={() => void changeStatus('send')}>Відправити замовнику</button>
          )}
          {data.status === 'sent' && (
            <button type="button" disabled={action.busy} onClick={() => void changeStatus('approve')}>Узгодити із замовником</button>
          )}{' '}
          <button type="button" disabled={action.busy} onClick={cancel}>Скасувати акт</button>
          {data.status === 'draft' && dirty && <span className="note"> Збережіть зміни, щоб відправити акт.</span>}
        </div>
      )}
      <ActionFeedback action={action} shown={shownPaths} />
    </>
  )
}
