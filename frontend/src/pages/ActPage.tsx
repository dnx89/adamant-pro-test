import { Fragment, useCallback } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api } from '../api'
import { useLoad } from '../components/hooks'
import { actStatusLabel, formatDate, formatDateTime, formatMoney, formatPrice, formatQuantity } from '../format'
import type { Act } from '../types'

export function ActPage() {
  const { id } = useParams()
  const loadAct = useCallback(() => api.get<Act>(`/api/acts/${id}`), [id])
  const act = useLoad(loadAct)

  if (act.error) {
    return <div className="error">{act.error}</div>
  }
  if (!act.data) {
    return null
  }
  const data = act.data

  return (
    <>
      <p><Link to="/acts">← Акти</Link></p>
      <h1>Акт № {data.number}</h1>
      <p>Період: {formatDate(data.periodFrom)} – {formatDate(data.periodTo)} · {actStatusLabel[data.status]}</p>
      <table>
        <thead>
          <tr><th className="num">№</th><th>Робота</th><th>Од.</th><th className="num">Кількість</th><th className="num">Ціна без ПДВ</th><th className="num">Сума</th></tr>
        </thead>
        <tbody>
          {data.lines.map((line, index) => (
            <Fragment key={index}>
              <tr>
                <td className="num">{line.estimateLineNumber ?? '—'}</td>
                <td>{line.name}{line.estimateLineNumber === null && <span className="note"> (додаткова робота)</span>}</td>
                <td>{line.unit}</td>
                <td className="num">{formatQuantity(line.quantity)}</td>
                <td className="num">{formatPrice(line.price)}</td>
                <td className="num">{formatMoney(line.sum)}</td>
              </tr>
              {line.works.map((work) => (
                <tr key={work.workId} className="note">
                  <td></td>
                  <td colSpan={2}>робота #{work.workId}, {formatDateTime(work.performedAt)}{work.comment && ` — ${work.comment}`}{work.workRejected && ' (відхилена)'}</td>
                  <td className="num">{formatQuantity(work.quantity)}</td>
                  <td colSpan={2}></td>
                </tr>
              ))}
            </Fragment>
          ))}
        </tbody>
      </table>
      <table>
        <tbody>
          <tr><td>Сума без ПДВ</td><td className="num">{formatMoney(data.sumWithoutVat)}</td></tr>
          <tr><td>ПДВ {Math.round(Number(data.vatRate) * 100)} %</td><td className="num">{formatMoney(data.vat)}</td></tr>
          <tr><td><strong>Разом з ПДВ</strong></td><td className="num"><strong>{formatMoney(data.total)}</strong></td></tr>
        </tbody>
      </table>
    </>
  )
}
