import { useCallback } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api } from '../api'
import { ParseButton } from '../components/ParseButton'
import { useLoad } from '../components/hooks'
import { formatDateTime, formatQuantity, messageLink, messageStatusLabel, parsingStateLabel } from '../format'
import type { Message, Proposal, Status, Upload } from '../types'

const loadUploads = () => api.get<Upload[]>('/api/uploads')
const loadStatus = () => api.get<Status>('/api/status')

const kindLabel: Record<Proposal['kind'], string> = {
  work: 'Робота',
  question: 'Питання до інженера',
  additional_work: 'Додаткова робота',
  correction: 'Виправлення',
  repeat: 'Ймовірний повтор',
}

const stateLabel: Record<Proposal['state'], string> = {
  waiting: 'чекає рішення',
  confirmed: 'підтверджено',
  rejected: 'відхилено',
  information: 'для відома',
}

function MessageLink({ id }: { id: string }) {
  return <Link to={messageLink(id)}>{id}</Link>
}

/** What parsing proposed from a message, as the engineer reads it. */
function ProposalView({ proposal, message }: { proposal: Proposal; message: Message }) {
  return (
    <div className="proposal">
      <span className={`state state-${proposal.state}`}>{stateLabel[proposal.state]}</span>{' '}
      <strong>{kindLabel[proposal.kind]}</strong>
      {proposal.kind === 'repeat' && proposal.linkedMessageExternalId && (
        proposal.linkedMessageExternalId === message.forwardOfExternalId
          ? <> — переслана копія повідомлення <MessageLink id={proposal.linkedMessageExternalId} />{message.forwardedFromSentAt && <> від {formatDateTime(message.forwardedFromSentAt)}</>}</>
          : <> — ймовірний повтор повідомлення <MessageLink id={proposal.linkedMessageExternalId} />{proposal.description && <>: {proposal.description}</>}</>
      )}
      {proposal.estimateLineNumber !== null && proposal.kind !== 'repeat' && <> — рядок {proposal.estimateLineNumber} «{proposal.estimateLineName}»</>}
      {proposal.quantity !== null && proposal.kind !== 'repeat' && (
        <>, {proposal.correctedQuantity !== null
          ? <><s>{formatQuantity(proposal.quantity, proposal.unit)}</s> {formatQuantity(proposal.correctedQuantity, proposal.unit)} (виправлено повідомленням <MessageLink id={proposal.correctingMessageExternalId ?? ''} />)</>
          : formatQuantity(proposal.quantity, proposal.unit)}
        {proposal.unusualQuantity && <strong className="warning"> незвично велика кількість — перевірте</strong>}</>
      )}
      {proposal.approximate && <span className="note"> (кількість приблизна)</span>}
      {proposal.kind !== 'repeat' && proposal.description && <> — {proposal.description}</>}
      {proposal.kind === 'correction' && proposal.linkedMessageExternalId && <> — до повідомлення <MessageLink id={proposal.linkedMessageExternalId} /></>}
      {proposal.candidateLines.length > 0 && <span className="note"> (можливі рядки: {proposal.candidateLines.map((line) => line.number).join(', ')})</span>}
      {proposal.unconfirmedNote && <div className="note">Не підтверджено в чаті: {proposal.unconfirmedNote}{proposal.askingMessageExternalId && <> (питання в <MessageLink id={proposal.askingMessageExternalId} />)</>}</div>}
    </div>
  )
}

export function MessagesPage() {
  const [params, setParams] = useSearchParams()
  const query = params.toString()
  const loadMessages = useCallback(() => api.get<Message[]>(`/api/messages?${query}`), [query])
  const messages = useLoad(loadMessages)
  const uploads = useLoad(loadUploads)
  const parsingStatus = useLoad(loadStatus)
  const available = parsingStatus.data?.parsingAvailable ?? false
  const uploadId = params.get('upload') === null ? null : Number(params.get('upload'))
  const toParse = (uploads.data ?? [])
    .filter((upload) => uploadId === null || upload.id === uploadId)
    .reduce((sum, upload) => sum + upload.toParse, 0)
  const afterParse = async () => {
    await messages.reload()
    await uploads.reload()
  }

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
      <div className="filters">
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
        <div><ParseButton uploadId={uploadId} toParse={toParse} available={available} onDone={afterParse} /></div>
      </div>
      {parsingStatus.data && !available && <p className="note">Розбір недоступний: {parsingStatus.data.parsingUnavailableReason}</p>}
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
          <tr><th>№</th><th>Час</th><th>Автор</th><th>Текст</th><th>Статус</th><th>Розбір</th><th>Пропозиції</th><th>Завантаження</th></tr>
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
              <td>
                {message.parsingState && parsingStateLabel[message.parsingState]}
                {message.failureReason && <div className="error">{message.failureReason}</div>}
                {message.noWork && <div className="note">немає роботи в повідомленні</div>}
              </td>
              <td>{message.proposals.map((proposal) => <ProposalView key={proposal.id} proposal={proposal} message={message} />)}</td>
              <td>{formatDateTime(message.uploadedAt)}<div className="note">{message.uploadFileName}</div></td>
            </tr>
          ))}
        </tbody>
      </table>
    </>
  )
}
