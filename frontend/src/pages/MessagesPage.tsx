import { useCallback } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api } from '../api'
import { useLoad } from '../components/hooks'
import { formatDateTime, messageLink, messageStatusLabel } from '../format'
import type { Message, Upload } from '../types'

const loadUploads = () => api.get<Upload[]>('/api/uploads')

export function MessagesPage() {
  const [params, setParams] = useSearchParams()
  const query = params.toString()
  const loadMessages = useCallback(() => api.get<Message[]>(`/api/messages?${query}`), [query])
  const messages = useLoad(loadMessages)
  const uploads = useLoad(loadUploads)

  const setFilter = (name: string, value: string) => {
    const next = new URLSearchParams(params)
    if (value === '') {
      next.delete(name)
    } else {
      next.set(name, value)
    }
    setParams(next)
  }

  return (
    <>
      <h1>Повідомлення</h1>
      <div className="form">
        <select value={params.get('upload') ?? ''} onChange={(event) => setFilter('upload', event.target.value)}>
          <option value="">— усі завантаження —</option>
          {uploads.data?.filter((upload) => !upload.rejectionReason).map((upload) => (
            <option key={upload.id} value={upload.id}>{formatDateTime(upload.uploadedAt)} — {upload.fileName}</option>
          ))}
        </select>
        <select value={params.get('status') ?? ''} onChange={(event) => setFilter('status', event.target.value)}>
          <option value="">— усі статуси —</option>
          {Object.entries(messageStatusLabel).map(([status, label]) => (
            <option key={status} value={status}>{label}</option>
          ))}
        </select>
      </div>
      {params.get('message') && (
        <p className="note">Показано лише повідомлення {params.get('message')}. <button type="button" onClick={() => setFilter('message', '')}>Показати всі</button></p>
      )}
      {messages.error && <div className="error">{messages.error}</div>}
      {messages.data?.length === 0 && (
        query === ''
          ? <p className="muted">Повідомлень ще немає — завантажте файл на сторінці «Завантаження».</p>
          : <p className="muted">Немає повідомлень за цими умовами.</p>
      )}
      <table>
        <thead>
          <tr><th>№</th><th>Час</th><th>Автор</th><th>Текст</th><th>Статус</th><th>Завантаження</th></tr>
        </thead>
        <tbody>
          {messages.data?.map((message) => (
            <tr key={message.id} id={message.externalId}>
              <td>{message.externalId}</td>
              <td>{formatDateTime(message.sentAt)}</td>
              <td>{message.authorName ?? message.author}{message.authorRole && <div className="note">{message.authorRole}</div>}</td>
              <td>
                {message.forwardedFromAuthor && (
                  <div className="note">
                    Переслане від {message.forwardedFromAuthor}
                    {message.forwardOfExternalId && <> — копія повідомлення <Link to={messageLink(message.forwardOfExternalId)}>{message.forwardOfExternalId}</Link></>}
                  </div>
                )}
                <div>{message.text}</div>
                {message.attachments.length > 0 && <div className="note">Вкладення: {message.attachments.join(', ')}</div>}
              </td>
              <td>{messageStatusLabel[message.status]}</td>
              <td>{formatDateTime(message.uploadedAt)}<div className="note">{message.uploadFileName}</div></td>
            </tr>
          ))}
        </tbody>
      </table>
    </>
  )
}
