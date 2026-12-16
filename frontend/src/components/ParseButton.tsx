import { useState } from 'react'
import { api } from '../api'
import { ActionFeedback } from './ActionFeedback'
import { useAction } from './hooks'

interface ParseResult {
  batches: number
  parsed: number
  failed: number
  remaining: number
  run: string
}

/** Parses the messages still waiting for it, of one upload or of all, and says how it went. */
export function ParseButton({ uploadId, toParse, available, onDone }: { uploadId: number | null; toParse: number; available: boolean; onDone: () => Promise<void> }) {
  const [summary, setSummary] = useState<string | null>(null)
  const parse = useAction(onDone)

  // one batch per request, so no request runs into the proxy timeout; the run id keeps a message
  // that failed in this run from being sent again
  const run = () => parse.run(async () => {
    setSummary(null)
    let parsed = 0
    let failed = 0
    let runId: string | undefined
    for (;;) {
      const result: ParseResult = await api.post<ParseResult>('/api/parse', { ...(uploadId === null ? {} : { uploadId }), ...(runId === undefined ? {} : { run: runId }) })
      runId = result.run
      parsed += result.parsed
      failed += result.failed
      setSummary(`Розібрано: ${parsed}, не вдалося: ${failed}${result.remaining > 0 ? `, лишилося: ${result.remaining}…` : '.'}`)
      if (result.remaining === 0 || result.batches === 0) {
        return
      }
    }
  })

  return (
    <>
      {toParse > 0 && (
        <button type="button" disabled={!available || parse.busy} onClick={() => void run()}>
          {parse.busy ? <><span className="spinner" />Розбираю…</> : `Розібрати (${toParse})`}
        </button>
      )}
      {summary && <div className="note">{summary}</div>}
      <ActionFeedback action={parse} />
    </>
  )
}
