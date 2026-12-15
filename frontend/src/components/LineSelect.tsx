import type { EstimateLine } from '../types'
import { ADDITIONAL } from '../workSubject'

interface Props {
  lines: EstimateLine[]
  value: string
  onChange: (value: string) => void
  allowAdditional?: boolean
}

/** A select of estimate lines, with an additional work last when allowed. */
export function LineSelect({ lines, value, onChange, allowAdditional = false }: Props) {
  return (
    <select value={value} onChange={(event) => onChange(event.target.value)}>
      <option value="">— рядок кошторису —</option>
      {lines.map((line) => <option key={line.id} value={line.id}>{`${line.number}. ${line.name} (${line.unit})`}</option>)}
      {allowAdditional && <option value={ADDITIONAL}>— додаткова робота (немає в кошторисі) —</option>}
    </select>
  )
}
