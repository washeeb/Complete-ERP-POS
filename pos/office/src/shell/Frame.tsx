import { Link, makeStyles, mergeClasses, MessageBar, MessageBarBody, ProgressBar, Spinner, Text, Toast, ToastBody, ToastTitle, tokens, useToastController } from '@fluentui/react-components'
import { useEffect, useState } from 'react'
import { api, type Frame } from '../api'
import { BUSY, CONNECTION, type ConnectionNotice, progress, type Progress } from '../connection'
import { navigate } from '../nav'

/**
 * What the classic back office showed around every page (classic removal part 4): the notices across the top (licence,
 * practice company, SyncLytics support connected, the owner still doing IT's work) and "Powered by" under the company name. Read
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
  footer: { display: 'flex', justifyContent: 'center', alignItems: 'center', gap: tokens.spacingHorizontalS, padding: `${tokens.spacingVerticalL} 0 ${tokens.spacingVerticalS}`,
    fontSize: tokens.fontSizeBase200, opacity: 0.75, color: tokens.colorNeutralForeground2 },
  logo: { height: '14px', width: 'auto' },
  mark: { display: 'inline-block', fontSize: tokens.fontSizeBase100, lineHeight: '14px', color: tokens.colorNeutralForeground3,
    textDecoration: 'none', whiteSpace: 'nowrap', ':hover': { color: tokens.colorNeutralForeground2 }, ':focus-visible': { outline: `2px solid ${tokens.colorStrokeFocus2}` },
    '@media (max-width: 760px)': { display: 'none' } }, // a phone has no room for it beside the menu
  // The lettermark SVG has only a viewBox (536 × 160): without the ratio, a shrink-to-fit box draws it 0 wide.
  markLogo: { display: 'inline-block', height: '11px', width: 'auto', aspectRatio: '536 / 160', marginLeft: '4px', verticalAlign: '-2px' },
  card: { position: 'fixed', right: '16px', bottom: '16px', zIndex: 60, minWidth: '280px', maxWidth: 'min(420px, calc(100vw - 32px))', display: 'flex', flexDirection: 'column',
    gap: tokens.spacingVerticalS, padding: `${tokens.spacingVerticalM} ${tokens.spacingHorizontalL}`, borderRadius: tokens.borderRadiusXLarge,
    backgroundColor: tokens.colorNeutralBackground1, border: `1px solid ${tokens.colorNeutralStroke2}`, boxShadow: tokens.shadow28 },
  cardHead: { display: 'flex', alignItems: 'center', gap: tokens.spacingHorizontalS, minWidth: 0, overflowWrap: 'anywhere' },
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

/**
 * "Powered by" and the product's lettermark, small and greyed under the company name in the back office's header,
 * aligned right (owner, 2026-12-04: the line at the foot of every page went). Opens the publisher's site; none when
 * white-labelled.
 */
export function PoweredByMark({ className }: { className?: string }) {
  const s = useStyles()
  const p = useFrame()?.powered_by
  if (!p) return null
  const inner = <>Powered by<img className={s.markLogo} src={document.documentElement.dataset.theme === 'dark' ? p.logo_dark : p.logo} alt={p.product ?? ''} height={11} /></>
  return p.website
    ? <a className={mergeClasses(s.mark, className)} href={p.website} target="_blank" rel="noopener noreferrer" title={p.text}>{inner}</a>
    : <span className={mergeClasses(s.mark, className)} title={p.text}>{inner}</span>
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
  const [lift, setLift] = useState(0)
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
        // Above a bar pinned to the bottom of the page (save bar, Ask box: shell/edgeBar), not over its buttons.
        const bar = [...document.querySelectorAll<HTMLElement>('[data-edge=bottom]')].find((e) => e.offsetParent)
        setLift(bar ? Math.max(0, window.innerHeight - bar.getBoundingClientRect().top) : 0)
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
    <div className={s.card} style={lift ? { bottom: lift + 12 } : undefined} role="status" aria-live="polite">
      <div className={s.cardHead}><Spinner size="tiny" /><Text weight="semibold">{p.counted === false ? `${p.label}…` : `${p.label} — ${n(p.done)} of ${n(p.total)}`}</Text></div>
      <ProgressBar value={p.counted === false ? undefined : Math.min(1, p.done / p.total)} thickness="large" />
      <Text size={200}>
        {quiet ? 'The server has not reported for a while. If no message appears, check the history before trying again.'
          : p.left ? `${p.left}. Please keep this page open.` : 'Please keep this page open.'}
      </Text>
    </div>
  )
}