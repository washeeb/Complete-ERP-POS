import { isDesktop, poleShow } from './hardware'
import { poleLines } from './pole'
import { tradeName } from './tradeName'
import type { Bootstrap, DisplayPictures } from './types'

/**
 * The customer screen (owner 2026-11-29): a second window, on the till's second monitor or the rear screen of a POS
 * terminal, showing the customer their sale as it is rung up. The till window publishes what the customer should see;
 * the customer window only listens. Both are the same address on the same computer, so a BroadcastChannel carries it
 * (the desktop till's two windows share one browser profile too), and the last state is kept in localStorage so a
 * screen opened mid-sale shows the sale at once. Nothing leaves the computer; it works offline.
 */

export type DisplayLine = { name: string; qty: string; unit: string; total: number; note?: string | null }

export type DisplayBrand = { name: string; color: string; on_color: string; logo_url: string | null; logo_dark_url: string | null
  /** Slides between sales and the mobile money QR code (Sales → Customer screen); missing on servers before them. */
  pictures?: DisplayPictures | null }

export type DisplayState =
  | { stage: 'idle'; brand: DisplayBrand; currency: string; exponent: number; message?: string | null }
  | { stage: 'sale'; brand: DisplayBrand; currency: string; exponent: number; lines: DisplayLine[]; discount: number; total: number }
  | { stage: 'pay'; brand: DisplayBrand; currency: string; exponent: number; lines: DisplayLine[]; total: number; paid: number; due: number; change: number; method?: string }
  | { stage: 'done'; brand: DisplayBrand; currency: string; exponent: number; total: number; paid: number; change: number }

const CHANNEL = 'zx-customer-display'
const KEY = 'zx-customer-display'

let channel: BroadcastChannel | null = null
const open = (): BroadcastChannel | null => {
  if (channel || typeof BroadcastChannel === 'undefined') return channel
  channel = new BroadcastChannel(CHANNEL)
  return channel
}

let last = ''

/** What the customer should see now. Repeats of the same state are not sent again. */
export function publish(state: DisplayState): void {
  const text = JSON.stringify(state)
  if (text === last) return
  last = text
  try { localStorage.setItem(KEY, text) } catch { /* private mode: the open screen still gets it live */ }
  open()?.postMessage(state)
  toPole(state)
}

let poleLast = ''
/** The customer pole display on the desktop till (pole.ts): the same moment in two lines. A failure never stops a sale. */
function toPole(state: DisplayState): void {
  if (!isDesktop()) return
  const [a, b] = poleLines(state)
  if (a + '|' + b === poleLast) return
  poleLast = a + '|' + b
  void poleShow(a, b).catch(() => { poleLast = '' })
}

/** The customer window: the last state at once, then every change. Returns a function that stops listening. */
export function subscribe(on: (s: DisplayState) => void): () => void {
  try {
    const saved = localStorage.getItem(KEY)
    if (saved) on(JSON.parse(saved) as DisplayState)
  } catch { /* nothing saved yet */ }
  const ch = open()
  const message = (e: MessageEvent<DisplayState>) => on(e.data)
  ch?.addEventListener('message', message)
  // Where BroadcastChannel is missing, the storage event between windows of one browser carries it.
  const storage = (e: StorageEvent) => { if (e.key === KEY && e.newValue) on(JSON.parse(e.newValue) as DisplayState) }
  window.addEventListener('storage', storage)
  return () => { ch?.removeEventListener('message', message); window.removeEventListener('storage', storage) }
}

/** This page is the customer screen (opened with ?display=customer), not a till. */
export const isCustomerScreen = (): boolean => new URLSearchParams(location.search).get('display') === 'customer'

/** The brand the customer sees: this till's branch's (trading name, colour, logo), as the till itself shows it. */
export function displayBrand(boot: Pick<Bootstrap, 'company' | 'brand' | 'display'>): DisplayBrand {
  return { name: tradeName(boot), color: boot.brand?.color ?? '#2b6cb0', on_color: boot.brand?.on_color ?? '#ffffff',
    logo_url: boot.brand?.logo_url ?? null, logo_dark_url: boot.brand?.logo_dark_url ?? null, pictures: boot.display ?? null }
}

type ScreenDetails = { screens: (Screen & { availLeft: number; availTop: number; isPrimary: boolean })[]; currentScreen: Screen }

/**
 * The browser till: open the customer screen in its own window, on the other screen where the browser may place it
 * (Window Management permission, Chrome and Edge); otherwise the cashier drags it there and presses F11. Must be
 * called from a click: browsers block windows opened by themselves.
 */
export async function openCustomerWindow(): Promise<string> {
  const url = `${location.origin}${location.pathname}?display=customer`
  let place = 'width=1024,height=640'
  let other = false
  const w = window as unknown as { getScreenDetails?: () => Promise<ScreenDetails> }
  if (w.getScreenDetails) {
    try {
      const d = await w.getScreenDetails()
      const s = d.screens.find((x) => !x.isPrimary) ?? d.screens.find((x) => x !== d.currentScreen)
      if (s) { place = `left=${s.availLeft},top=${s.availTop},width=${s.availWidth},height=${s.availHeight}`; other = true }
    } catch { /* permission refused: an ordinary window */ }
  }
  const win = window.open(url, 'zx-customer-screen', `popup,${place}`)
  if (!win) return 'The browser blocked the window: allow pop-ups for this till, then try again.'
  return other ? 'The customer screen is open on the other screen. Click it once and press F11 for full screen.'
    : 'The customer screen is open: drag it to the customer\'s screen, click it once and press F11 for full screen.'
}
