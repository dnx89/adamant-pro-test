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
 * the texts to show under the fields it names.
 */
export function useAction(onDone: () => unknown) {
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  const run = useCallback(async (action: () => Promise<unknown>) => {
    setBusy(true)
    setError(null)
    setFields({})
    try {
      await action()
      await onDone()
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e))
      setFields(e instanceof ApiError ? e.fields : {})
    } finally {
      setBusy(false)
    }
  }, [onDone])

  return { error, fields, busy, run }
}

export type Action = ReturnType<typeof useAction>
