import { Link, useNavigate } from 'react-router-dom'
import { api } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { ActStatusButtons } from '../components/ActStatusButtons'
import { useAction, useLoad } from '../components/hooks'
import { actStatusLabel, formatDate, formatMoney } from '../format'
import type { ActSummary } from '../types'

const loadActs = () => api.get<ActSummary[]>('/api/acts')

function ActRow({ act, onDone }: { act: ActSummary; onDone: () => unknown }) {
  const action = useAction(onDone)

  return (
    <tr>
      <td className="num"><Link to={`/acts/${act.id}`}>{act.number}</Link></td>
      <td>{formatDate(act.periodFrom)} – {formatDate(act.periodTo)}</td>
      <td>{actStatusLabel[act.status]}</td>
      <td className="num">{formatMoney(act.sumWithoutVat)}</td>
      <td className="num">{formatMoney(act.vat)}</td>
      <td className="num">{formatMoney(act.total)}</td>
      <td>
        <ActStatusButtons act={act} action={action} />
        <ActionFeedback action={action} />
      </td>
    </tr>
  )
}

export function ActsPage() {
  const acts = useLoad(loadActs)
  const navigate = useNavigate()

  return (
    <>
      <h1>Акти</h1>
      <div className="form">
        <button type="button" onClick={() => navigate('/acts/new')}>Створити акт</button>
      </div>
      {acts.error && <div className="error">{acts.error}</div>}
      <table>
        <thead>
          <tr><th className="num">№</th><th>Період</th><th>Статус</th><th className="num">Без ПДВ</th><th className="num">ПДВ</th><th className="num">З ПДВ</th><th></th></tr>
        </thead>
        <tbody>
          {acts.data?.map((act) => <ActRow key={act.id} act={act} onDone={acts.reload} />)}
        </tbody>
      </table>
      {acts.data?.length === 0 && <p className="muted">Актів ще немає — натисніть «Створити акт».</p>}
    </>
  )
}
