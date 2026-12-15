import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { api, decimalInput } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { Field } from '../components/Field'
import { useAction, useLoad } from '../components/hooks'
import { formatDateTime, formatQuantity, workTitle } from '../format'
import type { Work } from '../types'

const loadWorks = () => api.get<Work[]>('/api/works')

/** Today and the first day of its month, as YYYY-MM-DD in the browser's time zone. */
function thisMonth(): { from: string; to: string } {
  const now = new Date()
  const pad = (value: number) => String(value).padStart(2, '0')
  const month = `${now.getFullYear()}-${pad(now.getMonth() + 1)}`
  return { from: `${month}-01`, to: `${month}-${pad(now.getDate())}` }
}

export function ActCreatePage() {
  const works = useLoad(loadWorks)
  const [periodFrom, setPeriodFrom] = useState(() => thisMonth().from)
  const [periodTo, setPeriodTo] = useState(() => thisMonth().to)
  const [searchParams] = useSearchParams()
  const [selected, setSelected] = useState<Set<number>>(() => new Set((searchParams.get('works') ?? '').split(',').filter((id) => id !== '').map(Number)))
  const [quantities, setQuantities] = useState<Record<number, string>>({})
  const navigate = useNavigate()
  const create = useAction(() => undefined)
  const free = works.data?.filter((work) => !work.rejected && work.free !== '0.00') ?? []
  const chosen = free.filter((work) => selected.has(work.id))
  const quantityOf = (work: Work) => quantities[work.id] ?? work.free

  const createAct = () => create.run(async () => {
    const items = chosen.map((work) => ({ workId: work.id, quantity: decimalInput(quantityOf(work)) }))
    const result = await api.post<{ actId: number }>('/api/acts', { periodFrom, periodTo, items })
    navigate(`/acts/${result.actId}`)
  })

  const toggle = (id: number, on: boolean) => setSelected((current) => {
    const next = new Set(current)
    if (on) { next.add(id) } else { next.delete(id) }
    return next
  })

  return (
    <>
      <h1>Новий акт</h1>
      <div className="form">
        Період: <Field error={create.fields.periodFrom}><input type="date" value={periodFrom} onChange={(event) => setPeriodFrom(event.target.value)} /></Field>
        {' – '}
        <Field error={create.fields.periodTo}><input type="date" value={periodTo} onChange={(event) => setPeriodTo(event.target.value)} /></Field>
      </div>
      <p className="muted">Скільки взяти з роботи — за замовчуванням увесь її вільний обсяг.</p>
      {works.error && <div className="error">{works.error}</div>}
      <table>
        <thead>
          <tr><th></th><th>Робота</th><th>Дата</th><th className="num">Вільно</th><th className="num">Взяти</th><th>Коментар</th></tr>
        </thead>
        <tbody>
          {free.map((work) => (
            <tr key={work.id}>
              <td><input type="checkbox" checked={selected.has(work.id)} onChange={(event) => toggle(work.id, event.target.checked)} /></td>
              <td>{workTitle(work)}</td>
              <td>{formatDateTime(work.performedAt)}</td>
              <td className="num">{formatQuantity(work.free, work.unit)}</td>
              <td className="num">
                <Field error={create.fields[`items[${chosen.indexOf(work)}].quantity`]}>
                  <input value={quantityOf(work)} disabled={!selected.has(work.id)} onChange={(event) => setQuantities({ ...quantities, [work.id]: event.target.value })} size={8} />
                </Field>
              </td>
              <td>{work.comment}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {works.data && free.length === 0 && <p className="muted">Робіт із вільним обсягом немає.</p>}
      <div className="form">
        <button type="button" disabled={chosen.length === 0 || create.busy} onClick={() => void createAct()}>Створити акт{chosen.length > 0 && ` (${chosen.length})`}</button>{' '}
        <Link to="/acts">Скасувати</Link>
      </div>
      <ActionFeedback action={create} shown={['periodFrom', 'periodTo', ...chosen.map((_, index) => `items[${index}].quantity`)]} />
    </>
  )
}
