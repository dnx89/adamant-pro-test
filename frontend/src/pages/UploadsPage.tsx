import { useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { Field } from '../components/Field'
import { useAction, useLoad } from '../components/hooks'
import { formatDateTime } from '../format'
import type { Upload } from '../types'

const loadUploads = () => api.get<Upload[]>('/api/uploads')

interface UploadResult {
  newCount: number
  knownCount: number
  conflictCount: number
}

export function UploadsPage() {
  const uploads = useLoad(loadUploads)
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
      setDone(`Нових: ${result.newCount}, уже збережених: ${result.knownCount}, у конфлікті: ${result.conflictCount}.`)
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
      {uploads.error && <div className="error">{uploads.error}</div>}
      <table>
        <thead>
          <tr><th>Дата і час</th><th>Файл</th><th className="num">Нових</th><th className="num">Уже збережених</th><th className="num">У конфлікті</th><th>Причина відхилення</th><th></th></tr>
        </thead>
        <tbody>
          {uploads.data?.map((row) => (
            <tr key={row.id}>
              <td>{formatDateTime(row.uploadedAt)}</td>
              <td>{row.fileName}</td>
              <td className="num">{row.rejectionReason ? '—' : row.newCount}</td>
              <td className="num">{row.rejectionReason ? '—' : row.knownCount}</td>
              <td className="num">{row.rejectionReason ? '—' : row.conflictCount}{row.conflictIds.length > 0 && <span className="note"> ({row.conflictIds.join(', ')})</span>}</td>
              <td>{row.rejectionReason ?? ''}</td>
              <td>{!row.rejectionReason && <Link to={`/messages?upload=${row.id}`}>Повідомлення</Link>}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {uploads.data?.length === 0 && <p className="muted">Файлів ще не завантажували.</p>}
    </>
  )
}
