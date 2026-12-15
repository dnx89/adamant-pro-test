/**
 * A refusal or a failure of the server, carrying its Ukrainian message, its code and the values
 * behind it. A refusal about values of the request carries, in `fields`, the text for each value by
 * its path in the request body (`quantity`, `items[2].quantity`); the answer gives each such value
 * its text with the code and parameters of its refusal, and only the text is kept here.
 */
export class ApiError extends Error {
  readonly code: string
  readonly details: Record<string, unknown>
  readonly status: number
  readonly fields: Record<string, string>

  constructor(status: number, code: string, message: string, details: Record<string, unknown>) {
    super(message)
    this.status = status
    this.code = code
    this.details = details
    const fields = details.fields
    this.fields = fields !== null && typeof fields === 'object' && !Array.isArray(fields)
      ? Object.fromEntries(Object.entries(fields as Record<string, { message: string }>).map(([path, error]) => [path, error.message]))
      : {}
  }

  /** The excess a refusal for going over the estimate names, or null for any other refusal. */
  get excess(): string | null {
    return this.code === 'over_estimate_confirmation_required' ? String(this.details.excess) : null
  }
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const init: RequestInit = { method, headers: { Accept: 'application/json' } }
  if (body instanceof FormData) {
    init.body = body
  } else if (body !== undefined) {
    init.body = JSON.stringify(body)
    init.headers = { ...init.headers, 'Content-Type': 'application/json' }
  }

  let response: Response
  try {
    response = await fetch(path, init)
  } catch {
    throw new ApiError(0, 'http_error', 'Сервер недоступний. Оновіть сторінку.', {})
  }
  const text = await response.text()
  let data: unknown = null
  try {
    data = text === '' ? null : JSON.parse(text)
  } catch {
    // a proxy answers with its own HTML page when the application is stopped, restarting or too slow
    throw new ApiError(response.status, 'http_error', `Сервер не відповів (HTTP ${response.status}). Оновіть сторінку.`, {})
  }
  if (!response.ok) {
    const error = (data as { error?: { code: string; message: string; details: Record<string, unknown> } } | null)?.error
    if (error) {
      throw new ApiError(response.status, error.code, error.message, error.details ?? {})
    }
    throw new ApiError(response.status, 'http_error', `Сервер відповів з помилкою ${response.status}.`, {})
  }

  return data as T
}

export const api = {
  get: <T>(path: string) => request<T>('GET', path),
  post: <T>(path: string, body?: unknown) => request<T>('POST', path, body),
  put: <T>(path: string, body: unknown) => request<T>('PUT', path, body),
  patch: <T>(path: string, body: unknown) => request<T>('PATCH', path, body),
  delete: <T>(path: string) => request<T>('DELETE', path),
}

/** Turns what the engineer typed into the decimal string the server expects. */
export function decimalInput(value: string): string {
  return value.trim().replace(/\s/g, '').replace(',', '.')
}

const pad = (value: number) => String(value).padStart(2, '0')

/** A moment as a `datetime-local` field holds it, in the browser's time zone: "2026-12-15T14:30". */
export function localDateTimeInput(date: Date): string {
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

/** A `datetime-local` value with the browser's offset on that date, as the server expects: "2026-12-15T14:30" → "2026-12-15T14:30:00+02:00". */
export function dateTimeInput(value: string): string {
  if (value === '') {
    return ''
  }
  const offset = -new Date(value).getTimezoneOffset()
  const sign = offset < 0 ? '-' : '+'
  return `${value}:00${sign}${pad(Math.floor(Math.abs(offset) / 60))}:${pad(Math.abs(offset) % 60)}`
}
