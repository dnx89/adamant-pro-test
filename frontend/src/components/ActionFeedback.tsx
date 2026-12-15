import type { Action } from './hooks'

interface Props {
  action: Action
  /** Paths of the request whose refusal the form writes under its own field. */
  shown?: string[]
}

/** The server's refusal next to the action: its general message and the texts for values the form has no field for. */
export function ActionFeedback({ action, shown = [] }: Props) {
  const elsewhere = Object.entries(action.fields).filter(([path]) => !shown.includes(path))

  return (
    <>
      {action.error && <div className="error">{action.error}</div>}
      {elsewhere.map(([path, text]) => <div key={path} className="error">{text}</div>)}
    </>
  )
}
