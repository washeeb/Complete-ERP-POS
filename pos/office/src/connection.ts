/**
 * What the person is told when the server cannot be reached, as the classic back office did (layout.connection-notices;
 * classic removal part 4). Pages refresh parts of themselves in the background (the bell, the to-do count); on a shaky
 * line one of those missing once is a blip nobody needs to hear about, so a background refresh says something only when
 * it keeps failing, and once — then "Connected again" when it is back. Something the person just clicked that did not
 * reach the server is always said (the page shows it). A request that never gets an answer (the line stalled without
 * breaking) is stopped after a minute, unless the server reports the work is still going (imports, bulk changes), so
 * the page is never stuck waiting. Requests cut off because the page is being left are not failures.
 */
export const CONNECTION = 'zx-connection'
export type ConnectionNotice = 'background' | 'back' | 'stalled'

const LIMIT = 60000

export const UNREACHABLE = 'Could not reach the server: the internet or network connection dropped. Check the connection and try again.'
export const UNREACHABLE_CLICKED = 'What you just did may not have gone through: the internet or network connection dropped. Check the connection and try again.'
export const STALLED = 'No answer from the server: the connection stalled, so the page stopped waiting. What you typed is still here: try again. If you were saving, check whether it was saved before saving again.'

/** A request that did not reach the server, or got no answer: its message says so in plain words. */
export class ConnectionError extends Error {
  code: 'unreachable' | 'no_answer'
  constructor(message: string, code: 'unreachable' | 'no_answer') {
    super(message)
    this.code = code
  }
}

let lastInput = 0
let misses = 0
let told = false
let leaving = false
if (typeof window !== 'undefined') {
  for (const e of ['pointerdown', 'keydown']) window.addEventListener(e, () => { lastInput = Date.now() }, true)
  // Leaving the page cuts off its requests; a download also starts this way but the page stays, so it ends after a moment.
  window.addEventListener('beforeunload', () => { leaving = true; setTimeout(() => { leaving = false }, 3000) })
}

/** How many requests are on their way: the progress card asks how far long work has got while one is (ProgressCard). */
export const BUSY = 'zx-busy'
let inflight = 0
const busy = (by: number) => { inflight = Math.max(0, inflight + by); window.dispatchEvent(new CustomEvent<number>(BUSY, { detail: inflight })) }

const say = (n: ConnectionNotice) => window.dispatchEvent(new CustomEvent<ConnectionNotice>(CONNECTION, { detail: n }))

/** Long work of this person still going (an import reporting its progress): then a slow answer is not a stalled line. */
export type Progress = { label: string; done: number; total: number; left: string | null; background: boolean; counted?: boolean }
export async function progress(): Promise<Progress | null> {
  const r = await fetch('/progress-status', { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(5000) })
  return await r.json() as Progress | null
}
async function working(): Promise<boolean> {
  try {
    const p = await progress()
    return !!(p && p.total && !p.background)
  } catch { return false }
}

/** Send a request through `run` (given the signal to stop it), saying what went wrong with the connection, if anything. */
export async function reach(run: (signal: AbortSignal) => Promise<Response>, own?: AbortSignal | null): Promise<Response> {
  const clicked = Date.now() - lastInput < 3000
  const stop = new AbortController()
  let stalled = false
  let done = false
  let timer: ReturnType<typeof setTimeout> | undefined
  const limit = (window as { zxRequestLimit?: number }).zxRequestLimit ?? LIMIT // zxRequestLimit: tests only
  const arm = () => {
    timer = setTimeout(() => {
      void working().then((busy) => {
        if (done) return
        if (busy) return arm()
        stalled = true
        stop.abort()
      })
    }, limit)
  }
  arm()
  busy(1)
  try {
    const res = await run(own ? AbortSignal.any([own, stop.signal]) : stop.signal)
    if (told) say('back')
    misses = 0
    told = false
    return res
  } catch (e) {
    if (own?.aborted) throw e // the page itself stopped waiting (the person typed on)
    if (stalled) {
      told = true
      say('stalled')
      throw new ConnectionError(STALLED, 'no_answer')
    }
    if (leaving) throw e
    misses++
    if (clicked) {
      told = true
      throw new ConnectionError(UNREACHABLE_CLICKED, 'unreachable')
    }
    if (!told && misses >= 2) {
      told = true
      say('background')
    }
    throw new ConnectionError(UNREACHABLE, 'unreachable')
  } finally {
    busy(-1)
    done = true
    clearTimeout(timer)
  }
}

/** A server answer that is an error, in plain words when the server gave none of its own (as the classic back office). */
export function failureText(status: number, body: { detail?: string; message?: string; problem?: string; reference?: string | null }): string {
  if (body.problem) return body.problem + (body.reference ? ` Tell SyncLytics support this reference: ${body.reference}` : '')
  if (body.detail) return body.detail
  if (status === 503) return 'The server is being updated. Try again in a minute.'
  if (status >= 500) return 'Something went wrong on the server. It has been noted in the server log. Try again; if it happens again, tell SyncLytics support what you were doing.'
  return body.message ?? 'Something went wrong. Try again.'
}
