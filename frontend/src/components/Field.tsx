import type { ReactNode } from 'react'

/** A control of a form with the refusal of its value written under it. */
export function Field({ error, children }: { error?: string | null; children: ReactNode }) {
  return (
    <span className={error ? 'field invalid' : 'field'}>
      {children}
      {error && <span className="field-error">{error}</span>}
    </span>
  )
}
