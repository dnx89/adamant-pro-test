import { useCallback, useEffect, useState } from 'react'
import { ApiError } from '../api'

/** Loads data on mount and again on reload(); a failure is kept as the error to show. */
export function useLoad<T>(load: () => Promise<T>): { data: T | null; error: string | null; reload: () => Promise<void> } {
  const [data, setData] = useState<T | null>(null)
  const [error, setError] = useState<string | null>(null)

  const reload = useCallback(async () => {
    try {
      setData(await load())
      setError(null)
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e))
    }
  }, [load])

  useEffect(() => {
    void reload()
  }, [reload])

  return { data, error, reload }
}

/**
 * Runs an action of the engineer. A refusal is kept as the message to show next to the action and
 * the texts to show under the fields it names; a refusal for going over the estimate is kept as the
 * excess to confirm, and confirm() repeats the same action with that excess. cancel() forgets the
 * refusal, for a form that is closed or a confirmation that is declined.
 */
export function useAction(onDone: () => unknown) {
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [pending, setPending] = useState<{ excess: string; message: string; run: (excess?: string) => Promise<unknown> } | null>(null)

  const run = useCallback(async (action: (excess?: string) => Promise<unknown>, excess?: string) => {
    setBusy(true)
    setError(null)
    setFields({})
    try {
      await action(excess)
      setPending(null)
      await onDone()
    } catch (e) {
      if (e instanceof ApiError && e.excess !== null) {
        setPending({ excess: e.excess, message: e.message, run: action })
      } else {
        setPending(null)
        setError(e instanceof Error ? e.message : String(e))
        setFields(e instanceof ApiError ? e.fields : {})
      }
    } finally {
      setBusy(false)
    }
  }, [onDone])

  const confirm = useCallback(async () => {
    if (pending) {
      await run(pending.run, pending.excess)
    }
  }, [pending, run])

  const cancel = () => {
    setPending(null)
    setError(null)
    setFields({})
  }

  return { error, fields, busy, pending, run, confirm, cancel }
}

export type Action = ReturnType<typeof useAction>
