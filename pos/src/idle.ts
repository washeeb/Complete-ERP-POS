/**
 * What the till remembers about its idle lock, on the device and not only in the open page: reloading the page, or closing
 * the till and opening it again, must not be a way round the PIN (found 2026-12-25). Kept in localStorage because it is
 * read before the first screen is drawn, so a locked till never shows the sale for a moment.
 */
export type Idle = { user: string; at: number; locked: boolean; tries: number }

const KEY = 'till.idle'

export function readIdle(userId: string): Idle | null {
  try {
    const x = JSON.parse(localStorage.getItem(KEY) ?? 'null') as Idle | null
    return x && x.user === userId && typeof x.at === 'number' ? x : null
  } catch {
    return null
  }
}

export function saveIdle(x: Idle) {
  try { localStorage.setItem(KEY, JSON.stringify(x)) } catch { /* no storage: the lock then lasts as long as the page */ }
}

/** On signing in: a fresh start, whoever it is. */
export function clearIdle() {
  try { localStorage.removeItem(KEY) } catch { /* nothing kept */ }
}

/** Is the till locked when it opens? It was locked, or nobody touched it for the idle time (or its clock was set back). Pure. */
export function lockedOnOpen(x: Idle | null, minutes: number, now: number): boolean {
  if (!minutes || !x) return false
  return x.locked || now - x.at >= minutes * 60_000 || x.at - now > 60_000
}
