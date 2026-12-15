import { formatQuantity } from '../format'
import type { Action } from './hooks'

interface Props {
  action: Action
  unit?: string | null
  /** Paths of the request whose refusal the form writes under its own field. */
  shown?: string[]
}

/**
 * The server's refusal next to the action: its general message, the texts for values the form has
 * no field for, or the second confirmation of going over the estimate.
 */
export function ActionFeedback({ action, unit, shown = [] }: Props) {
  const elsewhere = Object.entries(action.fields).filter(([path]) => !shown.includes(path))

  return (
    <>
      {action.error && <div className="error">{action.error}</div>}
      {elsewhere.map(([path, text]) => <div key={path} className="error">{text}</div>)}
      {action.pending && (
        <div className="confirm">
          Понад кошторис на {formatQuantity(action.pending.excess, unit)} — підтвердити?{' '}
          <button type="button" onClick={() => void action.confirm()}>Так</button>{' '}
          <button type="button" onClick={action.cancel}>Ні</button>
        </div>
      )}
    </>
  )
}
