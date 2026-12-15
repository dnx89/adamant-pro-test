import type { EstimateLine } from '../types'
import { ADDITIONAL, type WorkSubject } from '../workSubject'
import { Field } from './Field'
import { LineSelect } from './LineSelect'

interface Props {
  lines: EstimateLine[]
  value: WorkSubject
  onChange: (value: WorkSubject) => void
  errors: Record<string, string>
  /** Only the name, unit and price: the work is additional and stays so. */
  additionalOnly?: boolean
}

/** The choice of an estimate line, or the name, unit and price of an additional work. */
export function WorkSubjectFields({ lines, value, onChange, errors, additionalOnly = false }: Props) {
  const set = (changes: Partial<WorkSubject>) => onChange({ ...value, ...changes })

  return (
    <>
      {!additionalOnly && (
        <><Field error={errors.estimateLineId}><LineSelect lines={lines} value={value.lineId} onChange={(lineId) => set({ lineId })} allowAdditional /></Field>{' '}</>
      )}
      {(additionalOnly || value.lineId === ADDITIONAL) && (
        <>
          <Field error={errors.name}><input placeholder="назва роботи" value={value.name} onChange={(event) => set({ name: event.target.value })} size={30} /></Field>{' '}
          <Field error={errors.unit}>
            <select value={value.unit} onChange={(event) => set({ unit: event.target.value })}>
              <option value="м">м</option>
              <option value="шт">шт</option>
              <option value="лінія">лінія</option>
            </select>
          </Field>{' '}
          <Field error={errors.price}><input placeholder="ціна без ПДВ" value={value.price} onChange={(event) => set({ price: event.target.value })} size={10} /></Field>{' '}
        </>
      )}
    </>
  )
}
