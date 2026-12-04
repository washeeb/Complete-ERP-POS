import { Link, makeStyles, MessageBar, MessageBarBody, ProgressBar, Spinner, Text, Toast, ToastBody, ToastTitle, tokens, useToastController } from '@fluentui/react-components'
import { useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { api, type Frame } from '../api'
import { BUSY, CONNECTION, type ConnectionNotice, progress, type Progress } from '../connection'
import { navigate } from '../nav'

/**
 * What the classic back office showed around every page (classic removal part 4): the notices across the top (licence,
 * practice company, SyncLytics support connected, the owner still doing IT's work) and "Powered by" at the bottom. Read
 * when the back office opens and every two minutes, so a notice comes and goes without reloading.
 */
let shared: Frame | null = null
const listeners = new Set<(f: Frame) => void>()
let timer: ReturnType<typeof setInterval> | null = null
const load = () => { api.frame().then((f) => { shared = f; listeners.forEach((l) => l(f)) }).catch(() => undefined) }

export function useFrame(): Frame | null {
  const [frame, setFrame] = useState<Frame | null>(shared)
  useEffect(() => {
    listeners.add(setFrame)
    if (!timer) {
      load()
      timer = setInterval(load, 120000)
    }
    return () => {
      listeners.delete(setFrame)
      if (listeners.size === 0 && timer) {
        clearInterval(timer)
        timer = null
      }
    }
  }, [])
  return frame
}

const useStyles = makeStyles({
  bars: { display: 'flex', flexDirection: 'column', gap: tokens.spacingVerticalXS, marginBottom: tokens.spacingVerticalM },
  practice: { backgroundColor: '#7c3aed', color: '#fff', fontWeight: tokens.fontWeightSemibold, textAlign: 'center', letterSpacing: '.02em',
    padding: `${tokens.spacingVerticalXS} ${tokens.spacingHorizontalL}`, borderRadius: tokens.borderRadiusMedium },
  footer: { display: 'flex', justifyContent: 'center', marginTop: 'auto', flexShrink: 0, alignItems: 'center', gap: tokens.spacingHorizontalS, padding: `${tokens.spacingVerticalL} 0 ${tokens.spacingVerticalS}`,
    fontSize: tokens.fontSizeBase200, opacity: 0.75, color: tokens.colorNeutralForeground2 },
  logo: { height: '14px', width: 'auto' },
  card: { position: 'fixed', right: '16px', bottom: '16px', zIndex: 60, minWidth: '280px', maxWidth: 'min(420px, calc(100vw - 32px))', display: 'flex', flexDirection: 'column',
    gap: tokens.spacingVerticalS, padding: "${tokens.spacingVerticalM} ${tokens.spacingHorizontalM}", borderRadius: tokens.borderRadiusXLarge,
    backgroundColor: tokens.colorNeutralBackground1, boxShadow: tokens.shadow28 },
  cardHead: { display: 'flex', alignItems: 'center', gap: tokens.spacingHorizontalS },
})

export function FrameBanners() {
  const s = useStyles()
  const frame = useFrame()
  if (!frame || frame.banners.length === 0) return null
  return (
    <div className={s.bars} role="status">
      {frame.banners.map((b) => b.tone === 'practice'
        ? <div key={b.kind} className={s.practice}>{b.text}</div>
        : (
          <MessageBar key={b.kind} intent={b.tone} layout="multiline">
            <MessageBarBody>
              {b.text}
              {b.link && <> <Link href={b.link} onClick={(e) => { e.preventDefault(); navigate(b.link!) }}>{b.link_label}</Link></>}
            </MessageBarBody>
          </MessageBar>
        ))}
    </div>
  )
}

/** "Powered by …" with the product's lettermark (the light-lettered one on the dark theme); none when white-labelled. */
export function PoweredBy() {
  const frame = useFrame()
  const mark = useRef<HTMLSpanElement>(null)
  // Each page scrolls inside itself, so a line after it stayed pinned to the foot of the window. It goes at the end of
  // the page that scrolls instead, and shows once scrolled to the very bottom (owner, 2026-12-04). It has its own box
  // there, put back at the end whenever the page adds something below it (what loads later is added at the end).
  const box = useMemo(() => Object.assign(document.createElement('div'), { style: 'display: contents' }), [])
  useEffect(() => {
    const host = mark.current?.parentElement
    if (!host) return
    let page: HTMLElement | null = null
    const last = new MutationObserver(() => { if (page && page.lastElementChild !== box) page.appendChild(box) })
    const find = () => {
      const now = (Array.from(host.children) as HTMLElement[]).find((el) => el !== mark.current && el !== box && /auto|scroll/.test(getComputedStyle(el).overflowY)) ?? null
      if (now === page && box.parentElement) return
      last.disconnect()
      page = now
      ;(page ?? host).appendChild(box) // no scrolling page (a message or a spinner): under it, as before
      if (page) last.observe(page, { childList: true })
    }
    find()
    const watch = new MutationObserver(find)
    watch.observe(host, { childList: true })
    return () => { watch.disconnect(); last.disconnect(); box.remove() }
  }, [box])
  return <><span ref={mark} hidden />{createPortal(<PoweredByLine p={frame?.powered_by ?? null} dark={document.documentElement.dataset.theme === 'dark'} />, box)}</>
}

/** The "Powered by" line itself; the sign-in page shows it too, from its own answer (nobody is signed in yet). */
export function PoweredByLine({ p, dark }: { p: Frame['powered_by']; dark: boolean }) {
  const s = useStyles()
  if (!p) return null
  return (
    <footer className={s.footer}>
      <img className={s.logo} src={dark ? p.logo_dark : p.logo} alt="" height={14} />
      {p.website ? <a href={p.website} target="_blank" rel="noopener noreferrer" style={{ color: 'inherit' }}>{p.text}</a> : <span>{p.text}</span>}
    </footer>
  )
}

const NOTICES: Record<ConnectionNotice, { title: string; body: string | null; intent: 'error' | 'success' }> = {
  background: { intent: 'error', title: 'Could not reach the server', body: 'The internet or network connection keeps dropping. The page carries on by itself when it is back; if this lasts, check the connection, or tell SyncLytics support.' },
  stalled: { intent: 'error', title: 'No answer from the server', body: 'The connection stalled, so the page stopped waiting. What you typed is still here: try again. If you were saving, check whether it was saved before saving again.' },
  back: { intent: 'success', title: 'Connected again', body: null },
}

/** Says when the connection keeps dropping, when a request got no answer, and when it is back (connection.ts). */
export function ConnectionNotices({ toaster }: { toaster: string }) {
  const { dispatchToast, dismissToast } = useToastController(toaster)
  useEffect(() => {
    const on = (e: Event) => {
      const kind = (e as CustomEvent<ConnectionNotice>).detail
      const n = NOTICES[kind]
      if (!n) return
      // Problems stay until closed (or the connection is back); "Connected again" goes by itself.
      dispatchToast(
        <Toast>
          <ToastTitle action={n.intent === 'error' ? <Link onClick={() => dismissToast(`zx-connection-${kind}`)}>Close</Link> : undefined}>{n.title}</ToastTitle>
          {n.body && <ToastBody>{n.body}</ToastBody>}
        </Toast>,
        { intent: n.intent, timeout: n.intent === 'error' ? -1 : 4000, toastId: n.intent === 'error' ? `zx-connection-${kind}` : undefined })
      if (kind === 'back') dismissToast('zx-connection-background') // the "could not reach" notice goes: it is back
    }
    window.addEventListener(CONNECTION, on)
    return () => window.removeEventListener(CONNECTION, on)
  }, [dispatchToast, dismissToast])
  return null
}

/**
 * How far long work has got (imports, bulk changes, cost runs), as the classic back office's card: shown when a request
 * runs for more than a second and the server reports a count. Work in the background (a queued import) is left to its
 * own page. The time left comes from the server, so it matches the page.
 */
export function ProgressCard() {
  const s = useStyles()
  const [p, setP] = useState<Progress | null>(null)
  const [quiet, setQuiet] = useState(false)
  useEffect(() => {
    let wait: ReturnType<typeof setTimeout> | null = null
    let poll: ReturnType<typeof setInterval> | null = null
    let seen = false
    const check = () => {
      progress().then((x) => {
        if (x?.background) return setP(null)
        if (!x || !x.total) {
          if (seen) setQuiet(true) // it stopped reporting: say so rather than freeze the last figure
          return
        }
        seen = true
        setQuiet(false)
        setP(x)
      }).catch(() => undefined) // the next check tries again
    }
    const stop = () => {
      if (wait) clearTimeout(wait)
      if (poll) clearInterval(poll)
      wait = poll = null
      seen = false
      setP(null)
      setQuiet(false)
    }
    const on = (e: Event) => {
      const n = (e as CustomEvent<number>).detail
      if (n === 0) return stop()
      if (!wait && !poll) wait = setTimeout(() => { wait = null; check(); poll = setInterval(check, 1000) }, 900)
    }
    window.addEventListener(BUSY, on)
    return () => { window.removeEventListener(BUSY, on); stop() }
  }, [])
  if (!p) return null
  const n = (v: number) => v.toLocaleString()
  return (
    <div className={s.card} role="status" aria-live="polite">
      <div className={s.cardHead}><Spinner size="tiny" /><Text weight="semibold">{p.label} — {n(p.done)} of {n(p.total)}</Text></div>
      <ProgressBar value={Math.min(1, p.done / p.total)} thickness="large" />
      <Text size={200}>
        {quiet ? 'The server has not reported for a while. If no message appears, check the history before trying again.'
          : p.left ? `${p.left}. Please keep this page open.` : 'Please keep this page open.'}
      </Text>
    </div>
  )
}