import { useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { Field } from '../components/Field'
import { ParseButton } from '../components/ParseButton'
import { useAction, useLoad } from '../components/hooks'
import { formatDateTime } from '../format'
import type { Status, Upload } from '../types'

const loadUploads = () => api.get<Upload[]>('/api/uploads')
const loadStatus = () => api.get<Status>('/api/status')

interface UploadResult {
  newCount: number
  duplicateCount: number
  conflictCount: number
}

export function UploadsPage() {
  const uploads = useLoad(loadUploads)
  const status = useLoad(loadStatus)
  const available = status.data?.parsingAvailable ?? false
  const [file, setFile] = useState<File | null>(null)
  const [done, setDone] = useState<string | null>(null)
  const action = useAction(() => undefined)

  const upload = async () => {
    setDone(null)
    await action.run(async () => {
      const form = new FormData()
      if (file) {
        form.append('file', file)
      }
      const result = await api.post<UploadResult>('/api/uploads', form)
      setDone(`Нових: ${result.newCount}, дублікатів: ${result.duplicateCount}, помилок: ${result.conflictCount}.`)
    })
    await uploads.reload()
  }

  return (
    <>
      <h1>Завантаження</h1>
      <div className="form">
        <Field error={action.fields.file}><input type="file" accept=".json,application/json" onChange={(event) => setFile(event.target.files?.[0] ?? null)} /></Field>{' '}
        <button type="button" disabled={!file || action.busy} onClick={() => void upload()}>Завантажити файл</button>
      </div>
      {done && <p className="note">{done}</p>}
      <ActionFeedback action={action} shown={['file']} />
      {status.data && !available && <p className="note">Розбір недоступний: {status.data.parsingUnavailableReason}</p>}
      {uploads.error && <div className="error">{uploads.error}</div>}
      <table>
        <thead>
          <tr><th>Дата і час</th><th>Файл</th><th className="num">Нових</th><th className="num">Дублікатів</th><th className="num">Помилок</th><th>Причина відхилення</th><th>Розбір</th></tr>
        </thead>
        <tbody>
          {uploads.data?.map((row) => (
            <tr key={row.id}>
              <td>{formatDateTime(row.uploadedAt)}</td>
              <td>{row.fileName}</td>
              <td className="num">{row.rejectionReason ? '—' : row.newCount}</td>
              <td className="num">{row.rejectionReason ? '—' : row.duplicateCount}</td>
              <td className="num">{row.rejectionReason ? '—' : row.conflictCount}{row.conflictIds.length > 0 && <span className="note"> ({row.conflictIds.join(', ')})</span>}</td>
              <td>{row.rejectionReason ?? ''}</td>
              <td>
                {!row.rejectionReason && (
                  <>
                    <ParseButton uploadId={row.id} toParse={row.toParse} available={available} onDone={uploads.reload} />{' '}
                    <Link to={`/messages?upload=${row.id}`}>Повідомлення</Link>
                  </>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      {uploads.data?.length === 0 && <p className="muted">Файлів ще не завантажували.</p>}
    </>
  )
}
