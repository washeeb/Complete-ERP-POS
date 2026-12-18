import { useCallback, useEffect, useRef, useState } from 'react'
import { rider } from '../api'
import { currentPosition } from '../distribution'
import { db } from '../db'
import { shrinkPhoto } from '../drawer'
import { formatMoney, parseMoney } from '../money'
import { retryRefused, sendQueue } from '../offline'
import { addFuel, cashHeld, deliver, directions, fail, loadDay, startRun, type Day, type DoneState } from '../riderWork'
import type { RiderDay, RiderJob, RiderRun } from '../types'
import { confirmLeave, useLeaveWarning } from '../unsaved'
import { count } from '../words'
import { LogoLoader } from './LogoLoader'

/**
 * A delivery rider's phone (Logistics): today's runs and stops in order, call and directions, proof of delivery (the
 * customer's code, a photo, a signature), money taken at the door, and why a delivery failed. Works without a signal
 * (riderWork.ts). Big targets, one thing at a time: it is used standing at a gate, with one hand.
 */
const msg = (e: unknown) => (e instanceof Error ? e.message : String(e))
const time = (iso: string) => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })
const open = (j: RiderJob) => j.status === 'out' || j.status === 'planned'

export function Rider({ onLogout }: { onLogout: () => void }) {
  const [state, setState] = useState<Day | null>(null)
  const [stopId, setStopId] = useState<string | null>(null)
  const [error, setError] = useState('')
  const [flash, setFlash] = useState<{ text: string; waits: boolean } | null>(null)
  const [busy, setBusy] = useState(false)
  const [fuelling, setFuelling] = useState(false)

  const refresh = useCallback(async () => {
    try {
      setState(await loadDay())
      setError('')
    } catch (e) {
      setError(msg(e))
    }
  }, [])
  // New runs and what was sent: every 30 seconds, and whenever the phone is picked up again.
  useEffect(() => {
    const look = () => { if (document.visibilityState === 'visible') void refresh() }
    const first = setTimeout(look, 0)
    const t = setInterval(look, 30_000)
    document.addEventListener('visibilitychange', look)
    window.addEventListener('online', look)
    return () => {
      clearTimeout(first)
      clearInterval(t)
      document.removeEventListener('visibilitychange', look)
      window.removeEventListener('online', look)
    }
  }, [refresh])

  // While a run is out, the customer who is next can see where the rider is (once a minute, only with this page open).
  const riding = state?.day.runs.some((r) => r.status === 'out') ?? false
  useEffect(() => {
    if (!riding) return
    const tell = () => {
      if (document.visibilityState !== 'visible' || !navigator.onLine) return
      void currentPosition().then((p) => p && rider.position(p.lat, p.lng)).catch(() => undefined) // a missed one does not matter
    }
    const first = setTimeout(tell, 0)
    const t = setInterval(tell, 60_000)
    return () => { clearTimeout(first); clearInterval(t) }
  }, [riding])

  if (!state) {
    return error ? (
      <div className="card narrow">
        <p className="error" role="alert">{error}</p>
        <div className="row"><button onClick={onLogout}>Sign out</button><button className="primary" onClick={refresh}>Try again</button></div>
      </div>
    ) : <LogoLoader variant="page" text="Getting your runs…" />
  }

  const { day } = state
  const done = async (r: DoneState, what: string) => {
    setStopId(null)
    setFuelling(false)
    setFlash({ text: what, waits: r !== 'done' })
    await refresh()
  }
  const stop = stopId ? day.runs.flatMap((r) => r.jobs).find((j) => j.id === stopId) : null
  if (stop?.status === 'out') return <Stop key={stop.id} job={stop} day={day} onBack={() => setStopId(null)} onDone={done} />

  if (fuelling) return <Fuel day={day} onBack={() => setFuelling(false)} onDone={done} />

  const start = async (r: RiderRun) => {
    setBusy(true)
    setError('')
    try {
      await done(await startRun(r.id, r.number), 'Run started. Ride safely.')
    } catch (e) {
      setError(msg(e))
    } finally {
      setBusy(false)
    }
  }
  const sendAgain = async () => {
    setBusy(true)
    try {
      await retryRefused()
      await sendQueue()
      await refresh()
    } finally {
      setBusy(false)
    }
  }
  const remove = (seq: number) => {
    if (window.confirm('Remove this from the phone? Only do this when the office has recorded it.')) void db.queue.delete(seq).then(refresh)
  }
  const held = cashHeld(day)

  return (
    <div className="rider">
      <header className="rider-head">
        <div><strong>{day.user.name}</strong><div className="muted small">{day.branch.name}</div></div>
        <button onClick={onLogout}>Sign out</button>
      </header>
      {day.company.demo && <p className="banner practice" role="status">{day.company.demo}</p>}
      {(state.offline || state.pending > 0) && (
        <p className="banner warn" role="status">
          {state.offline ? `No connection. Carry on: your work is kept on this phone.${state.savedAt ? ` Runs as of ${time(state.savedAt)}.` : ''} ` : ''}
          {state.pending > 0 ? `${count(state.pending, 'item')} waiting to be sent.` : ''}
        </p>
      )}
      {flash && <p className="banner ok" role="status">{flash.text}{flash.waits && state.pending > 0 ? ' It is saved on this phone and goes when there is a signal.' : ''}</p>}
      {error && <p className="error" role="alert">{error}</p>}
      {state.refused.length > 0 && (
        <section className="card">
          <h2>Not accepted</h2>
          <p className="muted small">Tell the office. When the cause is fixed, send again.</p>
          <ul className="rider-items">
            {state.refused.map((r) => <li key={r.seq}><strong>{r.label}:</strong> {r.error} <button className="link" onClick={() => remove(r.seq)}>Remove</button></li>)}
          </ul>
          <button disabled={busy} onClick={sendAgain}>Send again</button>
        </section>
      )}
      {held > 0 && <section className="card rider-cash"><span>Cash to hand in</span><strong>{formatMoney(held, day.company.currency)}</strong></section>}
      {day.runs.length === 0 && (
        <section className="card center"><h1>No runs for you now</h1><p className="muted">When the office plans one, it shows here by itself.</p></section>
      )}
      {day.runs.map((r) => (
        <section key={r.id} className="card" aria-label={`Run ${r.number}`}>
          <h2>{r.number}{r.vehicle_no ? ` · ${r.vehicle_no}` : ''}</h2>
          <p className="muted small">{r.status === 'back' ? 'All stops done. Hand the cash in at the office.' : r.status === 'closed' ? 'All stops done.' : `${count(r.jobs.filter(open).length, 'stop')} to go`}</p>
          {r.note && <p className="banner">{r.note}</p>}
          {r.status === 'planned' && <button className="primary big" disabled={busy} onClick={() => start(r)}>I have the goods: start</button>}
          <ol className="rider-stops">
            {r.jobs.map((j, i) => (
              <li key={j.id}>
                <button className={`rider-stop is-${j.status}`} disabled={j.status !== 'out'} onClick={() => { setFlash(null); setStopId(j.id) }}>
                  <span className="rider-no" aria-hidden>{j.status === 'delivered' ? '✓' : j.status === 'failed' ? '✕' : i + 1}</span>
                  <span className="rider-who"><strong>{j.name}</strong><span>{j.address}</span><span className="muted small">{underStop(j, day.company.currency)}</span></span>
                </button>
              </li>
            ))}
          </ol>
        </section>
      ))}
      {(day.vehicles ?? []).length > 0 && <button onClick={() => { setFlash(null); setFuelling(true) }}>I bought fuel</button>}
    </div>
  )
}

function underStop(j: RiderJob, currency: string): string {
  if (!open(j)) return [j.status === 'delivered' ? 'Delivered' : 'Not delivered', j.received_by ?? j.reason].filter(Boolean).join(': ')
  return [j.promised_at ? `by ${time(j.promised_at)}` : null, j.collect_minor > 0 ? `collect ${formatMoney(j.collect_minor, currency)}` : null, count(j.packages, 'package')].filter(Boolean).join(' · ')
}

/** Fuel bought on the way: how much, what it cost and the clock. The rider's own money becomes an expense claim. */
function Fuel({ day, onBack, onDone }: { day: RiderDay; onBack: () => void; onDone: (r: DoneState, what: string) => Promise<void> }) {
  const vehicles = day.vehicles ?? []
  const riding = day.runs.find((r) => r.status === 'out')?.vehicle_no
  const [vehicle, setVehicle] = useState(vehicles.find((v) => riding && v.label.startsWith(riding))?.id ?? (vehicles.length === 1 ? vehicles[0].id : ''))
  const [litres, setLitres] = useState('')
  const [amount, setAmount] = useState('')
  const [km, setKm] = useState('')
  const [own, setOwn] = useState<boolean | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const typed = !!(litres || amount || km)
  useLeaveWarning(typed)
  const chosen = vehicles.find((v) => v.id === vehicle)
  let minor = 0
  try { minor = amount ? parseMoney(amount) : 0 } catch { minor = 0 }
  const save = async () => {
    if (!chosen || own === null) return
    setBusy(true)
    setError('')
    try {
      await onDone(await addFuel(chosen.label, { vehicle_id: chosen.id, litres: Number(litres), amount_minor: minor, odometer_km: Number(km), own_money: own }), own ? 'Fuel saved. The office pays you back once it is approved.' : 'Fuel saved.')
    } catch (e) {
      setError(msg(e))
      setBusy(false)
    }
  }
  const number = (v: string) => v.replace(/[^0-9.]/g, '')
  return (
    <div className="rider">
      <header className="rider-head"><button onClick={() => { if (confirmLeave(typed, 'this fuel')) onBack() }} disabled={busy}>‹ Back</button></header>
      <section className="card">
        <h1>Fuel</h1>
        <form className="rider-form" onSubmit={(e) => { e.preventDefault(); void save() }}>
          <label>Vehicle
            <select value={vehicle} onChange={(e) => setVehicle(e.target.value)} required>
              <option value="">Choose</option>
              {vehicles.map((v) => <option key={v.id} value={v.id}>{v.label}</option>)}
            </select>
          </label>
          <label>Litres<input className="big mono" inputMode="decimal" autoComplete="off" value={litres} onChange={(e) => setLitres(number(e.target.value))} /></label>
          <label>Amount paid ({day.company.currency})<input className="big mono" inputMode="decimal" autoComplete="off" value={amount} onChange={(e) => setAmount(number(e.target.value))} /></label>
          <label>Kilometres on the clock<input className="big mono" inputMode="numeric" autoComplete="off" value={km} onChange={(e) => setKm(e.target.value.replace(/\D/g, '').slice(0, 7))} /></label>
          {chosen?.km ? <p className="muted small">Last time: {chosen.km.toLocaleString('en-GB')} km</p> : null}
          <fieldset>
            <legend>Whose money?</legend>
            <div className="rider-two">
              <button type="button" aria-pressed={own === true} className={own === true ? 'primary' : ''} onClick={() => setOwn(true)}>My own</button>
              <button type="button" aria-pressed={own === false} className={own === false ? 'primary' : ''} onClick={() => setOwn(false)}>The company’s</button>
            </div>
          </fieldset>
          {error && <p className="error" role="alert">{error}</p>}
          <button className="primary big" disabled={busy || !chosen || own === null || !(Number(litres) > 0) || minor <= 0 || !(Number(km) > 0)}>{busy ? 'Saving…' : 'Save'}</button>
        </form>
      </section>
    </div>
  )
}

/** One stop: where and what, then delivered (proof and money) or not delivered (why). */
function Stop({ job, day, onBack, onDone }: { job: RiderJob; day: RiderDay; onBack: () => void; onDone: (r: DoneState, what: string) => Promise<void> }) {
  const [step, setStep] = useState<'look' | 'deliver' | 'fail'>('look')
  const [by, setBy] = useState('')
  const [code, setCode] = useState('')
  const [photo, setPhoto] = useState<string | null>(null)
  const [signature, setSignature] = useState<string | null>(null)
  const [signing, setSigning] = useState(false)
  const [method, setMethod] = useState('')
  const [cash, setCash] = useState('')
  const [reference, setReference] = useState('')
  const [reason, setReason] = useState('')
  const [other, setOther] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  const money = (n: number) => formatMoney(n, day.company.currency)
  const due = job.collect_minor
  let given = 0
  try { given = cash ? parseMoney(cash) : 0 } catch { given = 0 }
  const paid = due === 0 || (method === 'cash' && given >= due) || (method === 'momo' && reference.trim().length >= 4)
  const proof = code.length === 4 || !!photo || !!signature
  const why = reason === 'other' ? other.trim() : reason

  const typed = step !== 'look' && !!(by || code || photo || signature || reference || other)
  useLeaveWarning(typed)
  const back = () => {
    if (!confirmLeave(typed, 'this delivery')) return
    setError('')
    if (step === 'look') onBack()
    else setStep('look')
  }
  const takePhoto = (file: File | undefined) => { if (file) shrinkPhoto(file).then(setPhoto).catch((e) => setError(msg(e))) }
  const place = async () => {
    const p = await currentPosition()
    return p ? { lat: p.lat, lng: p.lng } : {}
  }
  async function save(work: () => Promise<DoneState>, what: string) {
    setBusy(true)
    setError('')
    try {
      await onDone(await work(), what)
    } catch (e) {
      setError(msg(e))
      setBusy(false)
    }
  }
  const delivered = () => save(async () => deliver(job, {
    received_by: by.trim(), code: code || undefined, photo, signature, paid_method: due > 0 ? method : null,
    paid_reference: method === 'momo' ? reference.trim() : null, ...(await place()),
  }), `Delivered to ${job.name}.`)
  const failed = () => save(async () => fail(job, why, await place()), 'Saved. Bring the goods back to the office.')

  return (
    <div className="rider">
      <header className="rider-head"><button onClick={back} disabled={busy}>‹ Back</button><span className="muted small">{job.number}</span></header>
      <section className="card">
        <h1>{job.name}</h1>
        <p className="rider-address">{job.address}{job.zone ? <span className="muted"> · {job.zone}</span> : null}</p>
        {job.landmark && <p>Near: {job.landmark}</p>}

        {step === 'look' && (
          <>
            <div className="rider-two">
              {job.phone && <a className="rider-link" href={`tel:${job.phone.replace(/[^+\d]/g, '')}`}>Call</a>}
              <a className="rider-link" href={directions(job, day.branch.country)} target="_blank" rel="noopener noreferrer">Directions</a>
            </div>
            {job.note && <p className="banner">{job.note}</p>}
            <ul className="rider-items">
              {job.items.map((x, i) => <li key={i}><strong>{x.qty} {x.unit}</strong> {x.name}</li>)}
              <li className="muted">{count(job.packages, 'package')}</li>
            </ul>
            {due > 0 ? <p className="rider-cash"><span>Collect</span><strong>{money(due)}</strong></p> : <p className="muted">Nothing to collect.</p>}
            <button className="primary big" onClick={() => setStep('deliver')}>Deliver</button>
            <button onClick={() => setStep('fail')}>Could not deliver</button>
          </>
        )}

        {step === 'deliver' && (
          <form className="rider-form" onSubmit={(e) => { e.preventDefault(); void delivered() }}>
            <label>Who received it?<input value={by} onChange={(e) => setBy(e.target.value)} maxLength={120} autoComplete="off" required /></label>
            {job.has_code && (
              <label>Customer’s code
                <input className="big mono" inputMode="numeric" autoComplete="off" placeholder="4 numbers" value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 4))} />
              </label>
            )}
            <p className="muted small">{job.has_code ? 'No code? Take a photo or a signature instead.' : 'Take a photo or a signature.'}</p>
            <div className="rider-two">
              <label className="rider-link">{photo ? 'Photo taken ✓' : 'Take a photo'}
                <input className="rider-file" type="file" accept="image/*" capture="environment" onChange={(e) => { takePhoto(e.target.files?.[0]); e.target.value = '' }} />
              </label>
              <button type="button" onClick={() => setSigning(true)}>{signature ? 'Signed ✓' : 'Signature'}</button>
            </div>
            {(photo || signature) && (
              <div className="rider-two">
                {photo ? <img src={photo} alt="The photo you took" /> : <span />}
                {signature && <img className="rider-sign" src={signature} alt="The signature" />}
              </div>
            )}
            {due > 0 && (
              <fieldset>
                <legend>Collect {money(due)}</legend>
                <div className="rider-two">
                  {day.methods.map((m) => <button key={m.value} type="button" aria-pressed={method === m.value} className={method === m.value ? 'primary' : ''} onClick={() => setMethod(m.value)}>{m.label}</button>)}
                </div>
                {method === 'cash' && <label>Cash received<input className="big mono" inputMode="decimal" value={cash} onChange={(e) => setCash(e.target.value.replace(/[^0-9.]/g, ''))} /></label>}
                {method === 'cash' && given > due && <p className="rider-cash"><span>Give back</span><strong>{money(given - due)}</strong></p>}
                {method === 'momo' && <label>Transaction ID from the customer’s message<input className="mono" value={reference} onChange={(e) => setReference(e.target.value)} maxLength={80} autoComplete="off" /></label>}
              </fieldset>
            )}
            {error && <p className="error" role="alert">{error}</p>}
            <button className="primary big" disabled={busy || !by.trim() || !proof || !paid}>{busy ? 'Saving…' : 'Delivered'}</button>
          </form>
        )}

        {step === 'fail' && (
          <form className="rider-form" onSubmit={(e) => { e.preventDefault(); void failed() }}>
            <h2>What happened?</h2>
            {[...day.reasons, 'other'].map((r) => (
              <button key={r} type="button" aria-pressed={reason === r} className={reason === r ? 'primary' : ''} onClick={() => setReason(r)}>{r === 'other' ? 'Something else' : r}</button>
            ))}
            {reason === 'other' && <label>Say what happened<input autoFocus value={other} onChange={(e) => setOther(e.target.value)} maxLength={255} /></label>}
            {error && <p className="error" role="alert">{error}</p>}
            <button className="primary big" disabled={busy || !why}>{busy ? 'Saving…' : 'Save: not delivered'}</button>
          </form>
        )}
      </section>
      {signing && <SignPad name={by.trim()} onCancel={() => setSigning(false)} onSigned={(s) => { setSignature(s); setSigning(false) }} />}
    </div>
  )
}

const PAD = { w: 600, h: 260 }

/** Sign with a finger; kept as a small picture (black on white, whatever the theme). */
function SignPad({ name, onCancel, onSigned }: { name: string; onCancel: () => void; onSigned: (png: string) => void }) {
  const ref = useRef<HTMLCanvasElement>(null)
  const last = useRef<{ x: number; y: number } | null>(null)
  const [drawn, setDrawn] = useState(0) // how far the finger went: a tap is not a signature

  const wipe = useCallback(() => {
    const g = ref.current?.getContext('2d')
    if (!g) return
    g.fillStyle = '#fff'
    g.fillRect(0, 0, PAD.w, PAD.h)
  }, [])
  useEffect(wipe, [wipe])

  const at = (e: React.PointerEvent) => {
    const b = e.currentTarget.getBoundingClientRect()
    return { x: ((e.clientX - b.left) / b.width) * PAD.w, y: ((e.clientY - b.top) / b.height) * PAD.h }
  }
  const move = (e: React.PointerEvent) => {
    const g = ref.current?.getContext('2d')
    const from = last.current
    if (!from || !g) return
    const to = at(e)
    g.strokeStyle = '#000'
    g.lineWidth = 4
    g.lineCap = 'round'
    g.beginPath()
    g.moveTo(from.x, from.y)
    g.lineTo(to.x, to.y)
    g.stroke()
    last.current = to
    setDrawn((n) => n + Math.hypot(to.x - from.x, to.y - from.y))
  }
  const lift = () => { last.current = null }

  return (
    <div className="modal" role="dialog" aria-modal="true" aria-label="Signature">
      <div className="card rider-pad">
        <h2>{name ? `${name}, sign here` : 'Sign here'}</h2>
        <canvas ref={ref} width={PAD.w} height={PAD.h} aria-label="Sign with your finger" onPointerMove={move} onPointerUp={lift} onPointerCancel={lift}
          onPointerDown={(e) => { e.currentTarget.setPointerCapture(e.pointerId); last.current = at(e) }} />
        <div className="row">
          <button onClick={onCancel}>Cancel</button>
          <button onClick={() => { wipe(); setDrawn(0) }}>Clear</button>
          <button className="primary" disabled={drawn < 80} onClick={() => onSigned(ref.current!.toDataURL('image/png'))}>Done</button>
        </div>
      </div>
    </div>
  )
}
