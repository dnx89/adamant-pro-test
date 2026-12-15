import { api } from '../api'
import type { ActStatus } from '../types'
import type { Action } from './hooks'

interface Props {
  act: { id: number; number: number; status: ActStatus }
  action: Action
  /** The draft has changes that are not saved: the server would send the saved act, so sending waits. */
  dirty?: boolean
}

/**
 * The buttons that move an act to its next status: a draft is sent or cancelled, a sent act is
 * approved or cancelled; an approved or cancelled act has none.
 */
export function ActStatusButtons({ act, action, dirty = false }: Props) {
  if (act.status !== 'draft' && act.status !== 'sent') {
    return null
  }
  const changeStatus = (step: 'send' | 'approve' | 'cancel') => action.run(() => api.post(`/api/acts/${act.id}/${step}`))
  const cancel = () => {
    if (window.confirm(`Скасувати акт № ${act.number}? Скасований акт не відновлюється.`)) {
      void changeStatus('cancel')
    }
  }

  return (
    <>
      {act.status === 'draft' && (
        <button type="button" disabled={action.busy || dirty} onClick={() => void changeStatus('send')}>Відправити замовнику</button>
      )}
      {act.status === 'sent' && (
        <button type="button" disabled={action.busy} onClick={() => void changeStatus('approve')}>Узгодити із замовником</button>
      )}{' '}
      <button type="button" disabled={action.busy} onClick={cancel}>Скасувати акт</button>
      {act.status === 'draft' && dirty && <span className="note"> Збережіть зміни, щоб відправити акт.</span>}
    </>
  )
}
