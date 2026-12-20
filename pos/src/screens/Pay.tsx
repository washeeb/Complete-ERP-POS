import { CreditCardPersonRegular, GiftCardRegular, MoneyRegular, PaymentRegular, PhoneRegular, StarRegular, WalletRegular } from '@fluentui/react-icons'
import { useEffect, useMemo, useState, type ReactElement } from 'react'
import { formatMoney, parseMoney } from '../money'
import { evenSplit } from '../restaurant'
import { changeBreakdown } from '../calc'
import { Calculator } from './TillTools'
import type { DiningOrder, Payment, Product, TillCustomer, TradeInItem } from '../types'
import { TradeInDialog } from './Electronics'
import { MomoRequest } from './MomoRequest'
import { manualAllowed, paymentFrom, promptAvailable } from '../momo'
import type { MomoMode } from '../momo'

/** The icon on each way to pay (new look, part 2). */
const ICON: Record<string, ReactElement> = { cash: <MoneyRegular />, momo: <PhoneRegular />, card: <PaymentRegular />, account: <CreditCardPersonRegular />,
  points: <StarRegular />, gift_card: <GiftCardRegular />, store_credit: <WalletRegular /> }
const LABEL: Record<string, string> = { cash: 'Cash', momo: 'Mobile money', card: 'Card', account: 'On account', points: 'Points', gift_card: 'Gift card', store_credit: 'Store credit',
  deposit: 'Booking deposit', aggregator: 'Delivery app', trade_in: 'Trade-in', nhis: 'NHIS' }
const PLATFORM: Record<string, string> = { bolt_food: 'Bolt Food', glovo: 'Glovo', chowdeck: 'Chowdeck' }

const MOMO = [
  { id: 'mtn', name: 'MTN MoMo' },
  { id: 'telecel', name: 'Telecel Cash' },
  { id: 'at', name: 'AT Money' },
]

/**
 * Split tender. Cash may exceed what is owed (change); mobile money and card are entered with
 * the reference from the confirmation message / terminal slip, or — with a provider set up — mobile money by a payment
 * request to the customer's phone, added only once the provider confirms it (MomoRequest).
 */
export type PayExtra = { tradeIns: TradeInItem[]; tradeInApproval: { username: string; pin: string } | null }

export function Pay({ total: bill, currency, exponent, busy, error, customer, tips = false, bill: order = null, tradeInProducts = null, momoMode = 'manual', online = true, nhis = null, onPay, onCancel, onProgress }: {
  total: number; currency: string; exponent: number; busy: boolean; error: string; customer?: TillCustomer | null
  tips?: boolean // Restaurant: ask for a tip, paid on top of the bill
  bill?: DiningOrder | null // Restaurant: the bill being paid (its booking deposit, or the delivery app that pays for it)
  tradeInProducts?: Product[] | null // Electronics: used items can be handed in as part-payment
  momoMode?: MomoMode; online?: boolean // mobile money: typed ID and/or payment request
  nhis?: { amount: number; no: string } | null // Pharmacy: what the NHIS pays for this sale (the patient's card)
  onPay: (payments: Payment[], tipMinor: number, extra: PayExtra) => void; onCancel: () => void
  /** What the customer screen shows while paying (customerDisplay.ts). */
  onProgress?: (p: { total: number; paid: number; due: number; change: number; method: string }) => void
}) {
  const [tradeIns, setTradeIns] = useState<TradeInItem[]>([])
  const [tradeInApproval, setTradeInApproval] = useState<PayExtra['tradeInApproval']>(null)
  const [tradingIn, setTradingIn] = useState(false)
  const extra = (list = tradeIns): PayExtra => ({ tradeIns: list, tradeInApproval })
  const [tipInput, setTipInput] = useState('')
  const [guests, setGuests] = useState('')
  let tip = 0
  try { tip = tips && tipInput ? parseMoney(tipInput, exponent) : 0 } catch { tip = 0 }
  const total = bill + tip
  const [payments, setPayments] = useState<Payment[]>([])
  const [method, setMethod] = useState<Payment['method']>('cash')
  const [amount, setAmount] = useState('')
  const [provider, setProvider] = useState('mtn')
  const [reference, setReference] = useState('')
  const [phone, setPhone] = useState('')
  const [formError, setFormError] = useState('')
  const [calcOpen, setCalcOpen] = useState(false)
  const money = (m: number) => formatMoney(m, currency, exponent)

  const applied = payments.reduce((a, p) => a + p.amount_minor, 0)
  const due = total - applied
  const change = payments.reduce((a, p) => a + (p.tendered_minor - p.amount_minor), 0)
  // The customer sees what they handed over (cash given = what it pays + the change).
  // The way to pay chosen, so the customer screen can show the mobile money QR code.
  useEffect(() => { onProgress?.({ total, paid: applied + change, due: Math.max(0, due), change, method }) }, [onProgress, total, applied, due, change, method])
  const quick = useMemo(() => {
    const unit = 10 ** exponent
    const steps = [1, 5, 10, 20, 50, 100, 200].map((n) => n * unit)
    return [...new Set([due, ...steps.map((s) => Math.ceil(due / s) * s)])].filter((v) => v >= due).slice(0, 4)
  }, [due, exponent])

  /** A tender with nothing to type: the booking deposit, or the delivery app paying for the order. */
  function quickPay(p: Pick<Payment, 'method' | 'provider' | 'reference'>, amount: number) {
    const next = [...payments, { ...p, amount_minor: amount, tendered_minor: amount } as Payment]
    setPayments(next)
    if (next.reduce((a, x) => a + x.amount_minor, 0) === total) onPay(next, tip, extra())
  }

  /** A trade-in: a payment of its value, and the item that goes into stock. */
  function addTradeIn(item: TradeInItem, approval: PayExtra['tradeInApproval']) {
    const list = [...tradeIns, item]
    setTradeIns(list)
    if (approval) setTradeInApproval(approval)
    setTradingIn(false)
    const next = [...payments, { method: 'trade_in', amount_minor: item.value_minor, tendered_minor: item.value_minor, reference: item.serial ?? undefined } as Payment]
    setPayments(next)
    if (next.reduce((a, x) => a + x.amount_minor, 0) === total) onPay(next, tip, { tradeIns: list, tradeInApproval: approval ?? tradeInApproval })
  }

  /** A payment request the provider confirmed as paid. */
  function addPaid(p: Payment) {
    const next = [...payments, p]
    setPayments(next)
    setAmount('')
    setPhone('')
    if (next.reduce((a, x) => a + x.amount_minor, 0) === total) onPay(next, tip, extra())
  }

  function add(tenderedOverride?: number) {
    setFormError('')
    try {
      const tendered = tenderedOverride ?? (amount ? parseMoney(amount, exponent) : due)
      if (tendered <= 0) throw new Error('Enter an amount.')
      if (method !== 'cash' && tendered > due) throw new Error('Only cash can be more than the amount due.')
      if (method === 'momo' && reference.trim().length < 4) throw new Error('Enter the transaction ID from the MoMo confirmation.')
      const applyAmount = Math.min(tendered, due)
      const p: Payment = { method, amount_minor: applyAmount, tendered_minor: method === 'cash' ? tendered : applyAmount }
      if (method === 'momo') Object.assign(p, { provider, reference: reference.trim(), payer_phone: phone.trim() || undefined })
      if (method === 'card' && reference.trim()) p.reference = reference.trim()
      if (method === 'gift_card' || method === 'store_credit') {
        if (reference.trim().length < 6) throw new Error('Scan or type the card code.')
        p.reference = reference.trim().toUpperCase()
      }
      if (method === 'points' && applyAmount > (customer?.points ?? 0)) throw new Error(`${customer?.name} has ${customer?.points ?? 0} points (worth ${money(customer?.points ?? 0)}).`)
      const next = [...payments, p]
      setPayments(next)
      setAmount('')
      setReference('')
      setPhone('')
      if (next.reduce((a, x) => a + x.amount_minor, 0) === total) onPay(next, tip, extra())
    } catch (e) {
      setFormError(e instanceof Error ? e.message : String(e))
    }
  }

  return (
    <div className="modal" role="dialog" aria-modal="true" aria-label="Payment" onKeyDown={(e) => e.key === 'Escape' && !busy && onCancel()}>
      <div className="card pay pay-window">
        <h2>Payment</h2>
        {tips && payments.length === 0 && (
          <div className="row wrap tip">
            <label className="inline">Tip<input className="mono" inputMode="decimal" value={tipInput} onChange={(e) => setTipInput(e.target.value)} aria-label="Tip" placeholder="0.00" /></label>
            {[500, 1000, 1500].map((bp) => (
              <button key={bp} type="button" onClick={() => setTipInput((Math.round(bill * bp / 10000) / 10 ** exponent).toFixed(exponent))}>{`${bp / 100}\u00a0%`}</button>
            ))}
          </div>
        )}
        <dl className="totals pay-totals">
          {tip > 0 && <><dt>Bill</dt><dd>{money(bill)}</dd><dt>Tip</dt><dd>{money(tip)}</dd></>}
          <dt>Total</dt><dd>{money(total)}</dd>
          {applied > 0 && <><dt>Paid</dt><dd>{money(applied)}</dd></>}
          <dt className="strong due">Due</dt><dd className="strong due">{money(due)}</dd>
          {change > 0 && <><dt className="change">Change</dt><dd className="strong change">{money(change)}</dd></>}
        </dl>
        {change > 0 && changeBreakdown(change, exponent).length > 0 && (
          <p className="muted small change-notes" aria-label="Change in notes and coins">
            {changeBreakdown(change, exponent).map((c) => `${c.count} × ${money(c.value)}`).join(' · ')}</p>
        )}

        {/* What is due stays in view; the ways to pay scroll; the buttons stay at the bottom (owner 2026-11-28: on a
            shorter screen the other methods pushed Add and Back out of the window). */}
        <div className="pay-scroll">
        {payments.length > 0 && (
          <ul className="payments">
            {payments.map((p, i) => (
              <li key={i}>
                {p.method === 'momo' ? MOMO.find((m) => m.id === p.provider)?.name : p.method === 'account' ? `On account (${customer?.name ?? ''})` : LABEL[p.method]} {money(p.amount_minor)}
                {p.reference ? ` · ${p.reference}` : ''}
                {!busy && <button type="button" className="link" onClick={() => {
                  if (p.method === 'trade_in') { const n = payments.slice(0, i).filter((x) => x.method === 'trade_in').length; setTradeIns(tradeIns.filter((_, j) => j !== n)) }
                  setPayments(payments.filter((_, j) => j !== i))
                }}>remove</button>}
              </li>
            ))}
          </ul>
        )}

        {due > 0 && (
          <>
            <div className="segmented pay-methods" role="tablist" aria-label="Ways to pay">
              {(customer ? (['cash', 'momo', 'card', 'account', 'points', 'gift_card', 'store_credit'] as const) : (['cash', 'momo', 'card', 'gift_card', 'store_credit'] as const)).map((m) => (
                <button key={m} type="button" role="tab" aria-selected={method === m} className={method === m ? 'active' : ''} onClick={() => setMethod(m)}>
                  <span className="pay-icon" aria-hidden>{ICON[m]}</span>{LABEL[m]}
                </button>
              ))}
            </div>
            {method === 'cash' && (
              <div className="quick-cash" role="group" aria-label="Cash received: quick amounts">
                {quick.map((q) => <button key={q} type="button" className="big" onClick={() => add(q)} disabled={busy}>{money(q)}</button>)}
              </div>
            )}
            {method === 'account' && customer && (
              <p className={customer.credit_limit_minor === null || customer.credit_hold || customer.overdue_minor > 0 ? 'error' : 'muted'}>
                {customer.credit_limit_minor === null ? `${customer.name} has no credit account — a supervisor must approve.`
                  : customer.credit_hold ? 'This account is on credit hold — a supervisor must approve.'
                    : `Credit available ${money(customer.available_minor ?? 0)}${customer.overdue_minor > 0 ? ` · ${money(customer.overdue_minor)} overdue — a supervisor must approve` : ''}.`}
              </p>
            )}
            {method === 'points' && customer && (
              <p className="muted">{customer.name} has {customer.points ?? 0} points, worth {money(customer.points ?? 0)} (100 points = {money(100)}).</p>
            )}
            {method === 'momo' && promptAvailable(momoMode, online) && (
              <MomoRequest network={provider} amountMinor={(() => { try { return amount ? Math.min(parseMoney(amount, exponent), due) : due } catch { return due } })()}
                money={money} disabled={busy} onPaid={(c) => addPaid(paymentFrom(c))} />
            )}
            {method === 'momo' && (
              <div className="row wrap">
                {MOMO.map((m) => (
                  <label key={m.id} className="chip">
                    <input type="radio" name="net" checked={provider === m.id} onChange={() => setProvider(m.id)} /> {m.name}
                  </label>
                ))}
              </div>
            )}
            {order?.reservation && order.reservation.deposit_left_minor > 0 && !payments.some((p) => p.method === 'deposit') && (
              <button type="button" className="big" disabled={busy} onClick={() => quickPay({ method: 'deposit', reference: order.reservation!.number },
                Math.min(order.reservation!.deposit_left_minor, due))}>Use deposit {order.reservation.number} ({money(Math.min(order.reservation.deposit_left_minor, due))})</button>
            )}
            {order?.kind === 'delivery' && order.platform && (
              <button type="button" className="big primary" disabled={busy} onClick={() => quickPay({ method: 'aggregator', provider: order.platform!, reference: order.external_ref ?? '' }, due)}>
                Paid by {PLATFORM[order.platform] ?? order.platform} ({money(due)})</button>
            )}
            {nhis && !payments.some((p) => p.method === 'nhis') && (
              <button type="button" className="big" disabled={busy} onClick={() => quickPay({ method: 'nhis', reference: nhis.no }, Math.min(nhis.amount, due))}>
                NHIS pays {money(Math.min(nhis.amount, due))} (card {nhis.no})</button>
            )}
            {tradeInProducts && <button type="button" disabled={busy} onClick={() => setTradingIn(true)}>Trade-in</button>}
            <div className="row wrap split">
              <label className="inline">Split between<input inputMode="numeric" value={guests} onChange={(e) => setGuests(e.target.value.replace(/\D/g, '').slice(0, 2))} aria-label="Guests sharing" placeholder="1" /> guests</label>
              {Number(guests) > 1 && <button type="button" onClick={() => setAmount((evenSplit(due, Number(guests) - payments.length)[0] / 10 ** exponent).toFixed(exponent))}>
                Each pays {money(evenSplit(due, Math.max(1, Number(guests) - payments.length))[0])}</button>}
            </div>
            <form id="pay-add" className="grid2" onSubmit={(e) => { e.preventDefault(); add() }}>
              <label>
                {method === 'cash' ? 'Cash received' : 'Amount'} <span className="muted">(blank = {money(due)})</span>
                <input autoFocus className="big mono" inputMode="decimal" value={amount} onChange={(e) => setAmount(e.target.value)} />
              </label>
              {((method === 'momo' && manualAllowed(momoMode, online)) || method === 'card' || method === 'gift_card' || method === 'store_credit') && (
                <label>
                  {method === 'momo' ? 'Transaction ID' : method === 'card' ? 'Approval code (optional)' : 'Card code'}
                  <input className="big mono" value={reference} onChange={(e) => setReference(e.target.value)} maxLength={80} />
                </label>
              )}
              {method === 'momo' && manualAllowed(momoMode, online) && (
                <label>
                  Customer phone (optional)
                  <input inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} maxLength={20} />
                </label>
              )}
              <button type="button" onClick={() => setCalcOpen(true)} disabled={busy}>Calculator</button>
            </form>
          </>
        )}
        </div>
        {(formError || error) && <p className="error" role="alert">{formError || error}</p>}
        {calcOpen && <Calculator useLabel="Use as amount" onUse={(v) => setAmount(v.toFixed(exponent))} onClose={() => setCalcOpen(false)} />}
        {tradingIn && tradeInProducts && <TradeInDialog products={tradeInProducts} currency={currency} exponent={exponent} due={due}
          onAdd={addTradeIn} onCancel={() => setTradingIn(false)} />}
        <div className="row pay-foot">
          <button type="button" onClick={onCancel} disabled={busy}>Back to cart (Esc)</button>
          {due > 0 && (method !== 'momo' || manualAllowed(momoMode, online)) && (
            <button form="pay-add" className="primary big" disabled={busy}>Add {method === 'account' ? 'to account' : method === 'momo' && promptAvailable(momoMode, online) ? 'with transaction ID' : LABEL[method].toLowerCase()}</button>
          )}
          {due === 0 && <button type="button" className="primary big" disabled={busy} onClick={() => onPay(payments, tip, extra())}>{busy ? 'Saving…' : 'Complete sale'}</button>}
        </div>
      </div>
    </div>
  )
}
