/**
 * A message for the next page (a form saves, then opens the document: "Posted", or "Saved as a draft: …"). Kept for
 * this tab only and read once; without storage it is simply not shown.
 */
export type Flash = { intent: 'success' | 'warning' | 'error'; text: string }

const KEY = 'zx-flash'

export function setFlash(f: Flash): void {
  try { sessionStorage.setItem(KEY, JSON.stringify(f)) } catch { /* private mode: no message */ }
}

export function takeFlash(): Flash | null {
  try {
    const v = sessionStorage.getItem(KEY)
    sessionStorage.removeItem(KEY)
    return v ? (JSON.parse(v) as Flash) : null
  } catch {
    return null
  }
}
