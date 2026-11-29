import { useEffect, useRef, useState } from 'react'
import { cachedImage } from '../brand'
import { subscribe, type DisplayState } from '../customerDisplay'
import { formatMoney } from '../money'
import './customerScreen.css'

/**
 * The customer screen (owner 2026-11-29), on the till's second monitor or a POS terminal's rear screen. It shows the
 * branch's brand and what the till publishes: a welcome while nothing is rung up, each item as it is scanned and the
 * total, then the payment and the change, then thank you. It takes no input and needs no sign-in: it only shows what
 * the till window on this computer sends (customerDisplay.ts). Large type, readable across a counter.
 */
export function CustomerScreen() {
  const [state, setState] = useState<DisplayState | null>(null)
  const [logo, setLogo] = useState<string | null>(null)
  const list = useRef<HTMLOListElement>(null)

  useEffect(() => subscribe(setState), [])
  // Thank you, then the welcome again (the till may stay on the receipt a while).
  useEffect(() => {
    if (state?.stage !== 'done') return
    const t = setTimeout(() => setState((s) => (s && s.stage === 'done' ? { stage: 'idle', brand: s.brand, currency: s.currency, exponent: s.exponent } : s)), 20_000)
    return () => clearTimeout(t)
  }, [state])
  const logoUrl = state ? (state.brand.logo_dark_url ?? state.brand.logo_url) : null
  useEffect(() => { void cachedImage(logoUrl).then(setLogo) }, [logoUrl]) // the till's own copy: shows offline too
  const lines = state && (state.stage === 'sale' || state.stage === 'pay') ? state.lines : []
  useEffect(() => { list.current?.lastElementChild?.scrollIntoView({ block: 'end', behavior: 'smooth' }) }, [lines.length])

  if (!state) {
    return <main className="cd cd-idle"><p className="cd-welcome">Welcome</p></main>
  }
  const m = (v: number) => formatMoney(v, state.currency, state.exponent)
  const style = { '--cd-brand': state.brand.color, '--cd-on-brand': state.brand.on_color } as React.CSSProperties
  const head = (
    <header className="cd-head">
      {logo ? <img className="cd-logo" src={logo} alt="" /> : null}
      <span className="cd-name">{state.brand.name}</span>
    </header>
  )

  if (state.stage === 'idle') {
    return (
      <main className="cd cd-idle" style={style} aria-label="Customer screen">
        {logo && <img className="cd-idle-logo" src={logo} alt="" />}
        <p className="cd-welcome">Welcome to {state.brand.name}</p>
        {state.message && <p className="cd-message">{state.message}</p>}
      </main>
    )
  }

  if (state.stage === 'done') {
    return (
      <main className="cd cd-done" style={style} aria-label="Customer screen">
        {head}
        <section className="cd-thanks">
          <p className="cd-thanks-title">Thank you!</p>
          <dl className="cd-sums">
            <dt>Total</dt><dd>{m(state.total)}</dd>
            <dt>Paid</dt><dd>{m(state.paid)}</dd>
            {state.change > 0 && <><dt className="cd-change">Your change</dt><dd className="cd-change">{m(state.change)}</dd></>}
          </dl>
        </section>
      </main>
    )
  }

  return (
    <main className="cd cd-sale" style={style} aria-label="Customer screen">
      {head}
      <section className="cd-body">
        <ol className="cd-lines" ref={list} aria-label="Your items">
          {lines.map((l, i) => (
            <li key={i} className={i === lines.length - 1 ? 'cd-latest' : undefined}>
              <span className="cd-line-name">{l.name}{l.note && <small>{l.note}</small>}</span>
              <span className="cd-line-qty">{l.qty} {l.unit}</span>
              <span className="cd-line-total">{m(l.total)}</span>
            </li>
          ))}
        </ol>
        <aside className="cd-total" aria-label="To pay">
          {state.stage === 'sale' ? (
            <>
              {state.discount > 0 && <p className="cd-save">You save {m(state.discount)}</p>}
              <p className="cd-total-label">Total</p>
              <p className="cd-total-amount">{m(state.total)}</p>
            </>
          ) : (
            <dl className="cd-sums">
              <dt>Total</dt><dd>{m(state.total)}</dd>
              {state.paid > 0 && <><dt>Paid</dt><dd>{m(state.paid)}</dd></>}
              {state.due > 0 && <><dt className="cd-due">To pay</dt><dd className="cd-due">{m(state.due)}</dd></>}
              {state.change > 0 && <><dt className="cd-change">Your change</dt><dd className="cd-change">{m(state.change)}</dd></>}
            </dl>
          )}
        </aside>
      </section>
    </main>
  )
}
