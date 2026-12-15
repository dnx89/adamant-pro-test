import { useState } from 'react'
import { api, decimalInput } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { Field } from '../components/Field'
import { useAction, useLoad } from '../components/hooks'
import { formatPrice, formatPriceNumber, formatQuantity } from '../format'
import type { EstimateLine } from '../types'

const loadLines = () => api.get<EstimateLine[]>('/api/estimate')

function PriceCell({ line, onDone }: { line: EstimateLine; onDone: () => unknown }) {
  const [editing, setEditing] = useState(false)
  const [price, setPrice] = useState(formatPriceNumber(line.price))
  const action = useAction(() => { setEditing(false); return onDone() })
  const save = () => action.run(() => api.patch(`/api/estimate-lines/${line.id}`, { price: decimalInput(price) }))

  return (
    <td className="num">
      {editing ? (
        <>
          <Field error={action.fields.price}><input value={price} onChange={(event) => setPrice(event.target.value)} size={8} /></Field>{' '}
          <button type="button" disabled={action.busy} onClick={() => void save()}>Зберегти</button>
          <button type="button" onClick={() => { setEditing(false); action.cancel() }}>×</button>
        </>
      ) : (
        <>{formatPrice(line.price)} <button type="button" onClick={() => { setPrice(formatPriceNumber(line.price)); setEditing(true) }}>Змінити</button></>
      )}
      <ActionFeedback action={action} shown={editing ? ['price'] : []} />
    </td>
  )
}

function NameCell({ line, onDone }: { line: EstimateLine; onDone: () => unknown }) {
  const [editing, setEditing] = useState(false)
  const [name, setName] = useState(line.name)
  const action = useAction(() => { setEditing(false); return onDone() })
  const save = () => action.run(() => api.patch(`/api/estimate-lines/${line.id}/name`, { name }))

  return (
    <td>
      {editing ? (
        <>
          <Field error={action.fields.name}><input value={name} onChange={(event) => setName(event.target.value)} size={40} /></Field>{' '}
          <button type="button" disabled={action.busy} onClick={() => void save()}>Зберегти</button>
          <button type="button" onClick={() => { setEditing(false); action.cancel() }}>×</button>
        </>
      ) : (
        <>{line.name} <button type="button" onClick={() => { setName(line.name); setEditing(true) }}>Змінити</button></>
      )}
      <ActionFeedback action={action} shown={editing ? ['name'] : []} />
    </td>
  )
}

function DeleteCell({ line, onDone }: { line: EstimateLine; onDone: () => unknown }) {
  const action = useAction(onDone)
  const remove = () => {
    if (window.confirm(`Видалити рядок ${line.number} «${line.name}»?`)) {
      void action.run(() => api.delete(`/api/estimate-lines/${line.id}`))
    }
  }

  return (
    <td>
      <button type="button" disabled={action.busy} onClick={remove}>Видалити</button>
      <ActionFeedback action={action} />
    </td>
  )
}

function AddLineForm({ onDone, onCancel }: { onDone: () => unknown; onCancel: () => void }) {
  const [name, setName] = useState('')
  const [unit, setUnit] = useState('шт')
  const [quantity, setQuantity] = useState('')
  const [price, setPrice] = useState('')
  const action = useAction(() => { setName(''); setQuantity(''); setPrice(''); return onDone() })
  const add = () => action.run(() => api.post('/api/estimate-lines', {
    name,
    unit,
    estimateQuantity: decimalInput(quantity),
    price: decimalInput(price),
  }))

  return (
    <div className="form">
      <Field error={action.fields.name}><input placeholder="назва роботи" value={name} onChange={(event) => setName(event.target.value)} size={40} /></Field>{' '}
      <Field error={action.fields.unit}>
        <select value={unit} onChange={(event) => setUnit(event.target.value)}>
          <option value="м">м</option>
          <option value="шт">шт</option>
          <option value="лінія">лінія</option>
        </select>
      </Field>{' '}
      <Field error={action.fields.estimateQuantity}><input placeholder="кількість" value={quantity} onChange={(event) => setQuantity(event.target.value)} size={8} /></Field>{' '}
      <Field error={action.fields.price}><input placeholder="ціна без ПДВ" value={price} onChange={(event) => setPrice(event.target.value)} size={10} /></Field>{' '}
      <button type="button" disabled={action.busy} onClick={() => void add()}>Додати рядок</button>{' '}
      <button type="button" onClick={onCancel}>Скасувати</button>
      <ActionFeedback action={action} shown={['name', 'unit', 'estimateQuantity', 'price']} />
    </div>
  )
}

export function EstimatePage() {
  const lines = useLoad(loadLines)
  const [adding, setAdding] = useState(false)

  return (
    <>
      <h1>Кошторис</h1>
      {lines.error && <div className="error">{lines.error}</div>}
      {adding
        ? <AddLineForm onDone={() => { setAdding(false); return lines.reload() }} onCancel={() => setAdding(false)} />
        : <div className="form"><button type="button" onClick={() => setAdding(true)}>Додати рядок</button></div>}
      <table>
        <thead>
          <tr>
            <th className="num">№</th><th>Робота</th><th>Од.</th>
            <th className="num">За кошторисом</th><th className="num">Підтверджено</th><th className="num">В актах</th><th className="num">Доступно</th>
            <th className="num">Ціна без ПДВ</th><th></th><th></th>
          </tr>
        </thead>
        <tbody>
          {lines.data?.map((line) => (
            <tr key={line.id}>
              <td className="num">{line.number}</td>
              <NameCell key={`name:${line.name}`} line={line} onDone={lines.reload} />
              <td>{line.unit}</td>
              <td className="num">{formatQuantity(line.estimateQuantity)}</td>
              <td className="num">{formatQuantity(line.confirmed)}</td>
              <td className="num">{formatQuantity(line.inActs)}</td>
              <td className="num">{formatQuantity(line.available)}</td>
              <PriceCell key={line.price} line={line} onDone={lines.reload} />
              <td className={line.overEstimate ? 'over' : ''}>{line.overEstimate && `понад кошторис на ${formatQuantity(line.overEstimate, line.unit)}`}</td>
              <DeleteCell line={line} onDone={lines.reload} />
            </tr>
          ))}
        </tbody>
      </table>
    </>
  )
}
