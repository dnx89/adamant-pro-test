import { useCallback, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, decimalInput } from '../api'
import { ActionFeedback } from '../components/ActionFeedback'
import { AddWorkForm } from '../components/AddWorkForm'
import { Field } from '../components/Field'
import { ParseButton } from '../components/ParseButton'
import { useAction, useLoad } from '../components/hooks'
import { WorkSubjectFields } from '../components/WorkSubjectFields'
import { formatDateTime, formatQuantity, messageLink, messageStatusLabel, parsingStateLabel, workLink } from '../format'
import type { EstimateLine, Message, Proposal, Status, Upload } from '../types'
import { ADDITIONAL, SUBJECT_FIELDS, emptySubject, subjectBody, subjectUnit } from '../workSubject'

const loadUploads = () => api.get<Upload[]>('/api/uploads')
const loadLines = () => api.get<EstimateLine[]>('/api/estimate')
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

/** The engineer's decision on a waiting proposal: confirm it as it is, change it and confirm, or reject it. */
function ProposalActions({ proposal, lines, onDone }: { proposal: Proposal; lines: EstimateLine[]; onDone: () => unknown }) {
  const [editing, setEditing] = useState(false)
  const [subject, setSubject] = useState(() => proposal.kind === 'additional_work'
    ? { ...emptySubject, lineId: ADDITIONAL, name: proposal.description ?? '' }
    : { ...emptySubject, lineId: proposal.estimateLineId === null ? '' : String(proposal.estimateLineId) })
  const [quantity, setQuantity] = useState(proposal.correctedQuantity ?? proposal.quantity ?? '')
  const action = useAction(onDone)

  const confirm = (body: Record<string, string | number>) => action.run((excess) => api.post(`/api/proposals/${proposal.id}/confirm`, {
    ...body,
    ...(excess !== undefined ? { overEstimateConfirmed: excess } : {}),
  }))
  const reject = () => action.run(() => api.post(`/api/proposals/${proposal.id}/reject`, {}))

  return (
    <div className="form">
      {editing ? (
        <>
          <WorkSubjectFields lines={lines} value={subject} onChange={setSubject} errors={action.fields} />
          <Field error={action.fields.quantity}><input placeholder="кількість" value={quantity} onChange={(event) => setQuantity(event.target.value)} size={8} /></Field>{' '}
          <button type="button" disabled={action.busy} onClick={() => void confirm({ ...subjectBody(subject), ...(quantity.trim() !== '' ? { quantity: decimalInput(quantity) } : {}) })}>Підтвердити</button>{' '}
          <button type="button" onClick={() => { setEditing(false); action.cancel() }}>Скасувати</button>
        </>
      ) : (
        <>
          <button type="button" disabled={action.busy} onClick={() => void confirm({})}>Підтвердити</button>{' '}
          <button type="button" onClick={() => { setEditing(true); action.cancel() }}>Виправити</button>{' '}
          <button type="button" disabled={action.busy} onClick={() => void reject()}>Відхилити</button>
        </>
      )}
      <ActionFeedback action={action} unit={editing ? subjectUnit(subject, lines) : proposal.unit} shown={editing ? [...SUBJECT_FIELDS, 'quantity'] : []} />
    </div>
  )
}

/** What parsing proposed from a message, as the engineer reads it. */
function ProposalView({ proposal, message, lines, onDone }: { proposal: Proposal; message: Message; lines: EstimateLine[]; onDone: () => unknown }) {
  return (
    <div className="proposal">
      <span className={`state state-${proposal.state}`}>{stateLabel[proposal.state]}</span>{' '}
      {proposal.workId !== null && <><Link to={workLink(proposal.workId)}>робота</Link>{' '}</>}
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
      {proposal.kind === 'correction' && proposal.linkedMessageExternalId && <> — до повідомлення <MessageLink id={proposal.linkedMessageExternalId} />{proposal.linkedMessageWorkId !== null && <>, <Link to={workLink(proposal.linkedMessageWorkId)}>робота № {proposal.linkedMessageWorkId}</Link></>}</>}
      {proposal.candidateLines.length > 0 && <span className="note"> (можливі рядки: {proposal.candidateLines.map((line) => line.number).join(', ')})</span>}
      {proposal.unconfirmedNote && <div className="note">Не підтверджено в чаті: {proposal.unconfirmedNote}{proposal.askingMessageExternalId && <> (питання в <MessageLink id={proposal.askingMessageExternalId} />)</>}</div>}
      {proposal.state === 'waiting' && <ProposalActions proposal={proposal} lines={lines} onDone={onDone} />}
    </div>
  )
}

/** Adds a work by hand from a message. */
function AddFromMessage({ message, lines, onDone }: { message: Message; lines: EstimateLine[]; onDone: () => unknown }) {
  const [adding, setAdding] = useState(false)

  if (!adding) {
    return <div className="form"><button type="button" onClick={() => setAdding(true)}>Внести роботу</button></div>
  }
  return (
    <>
      <AddWorkForm lines={lines} source={{ id: message.id, sentAt: message.sentAt }} onDone={() => { setAdding(false); return onDone() }} />
      <button type="button" onClick={() => setAdding(false)}>Скасувати</button>
    </>
  )
}

export function MessagesPage() {
  const [params, setParams] = useSearchParams()
  const query = params.toString()
  const loadMessages = useCallback(() => api.get<Message[]>(`/api/messages?${query}`), [query])
  const messages = useLoad(loadMessages)
  const uploads = useLoad(loadUploads)
  const parsingStatus = useLoad(loadStatus)
  const lines = useLoad(loadLines)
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
              <td>
                {message.proposals.map((proposal) => <ProposalView key={proposal.id} proposal={proposal} message={message} lines={lines.data ?? []} onDone={messages.reload} />)}
                {message.works.map((work) => (
                  <div key={work.workId} className="proposal">
                    <Link to={workLink(work.workId)}><strong>Внесено вручну</strong></Link> — {work.estimateLineNumber !== null ? `рядок ${work.estimateLineNumber} «${work.name}»` : `додаткова робота «${work.name}»`}, {formatQuantity(work.quantity, work.unit)}
                    {work.rejected && <strong> (відхилена)</strong>}
                  </div>
                ))}
                {message.parsingState !== null && <AddFromMessage message={message} lines={lines.data ?? []} onDone={messages.reload} />}
              </td>
              <td>{formatDateTime(message.uploadedAt)}<div className="note">{message.uploadFileName}</div></td>
            </tr>
          ))}
        </tbody>
      </table>
    </>
  )
}
