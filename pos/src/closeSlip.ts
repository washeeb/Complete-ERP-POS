import { EscPos, WIDTH } from './escpos'
import { formatMoney } from './money'
import { tradeName } from './tradeName'
import type { Bootstrap, OtherCheck, Shift } from './types'

/**
 * The end-of-shift slip (owner 2026-12-17, a company setting, off until switched on): what the shift sold by payment
 * method, the cash counted (note by note when counted so) against what was expected, the mobile money and card checks,
 * and lines for the teller's and the manager's signatures. On a vault the count is blind, so the slip shows the count
 * alone, as the screen does. Nothing about the connection goes on paper (owner 2026-11-09). The same sections make the ESC/POS print (desktop till) and the print window (browser).
 */
export type CloseSlip = {
  at: string; cashier: string
  counted: number; expected: number | null; diff: number | null
  notes: { label: string; pieces: number; amount: number }[]
  other: OtherCheck[]; takings: Shift['takings']
}

export type SlipSection = { title: string; rows: [string, string][]; total?: [string, string] }

/** The notes and coins as counted ({key: pieces}), in the currency's own order, largest first. */
export function noteLines(denoms: Record<string, number> | null, list: { key: string; label: string; value: number }[]): CloseSlip['notes'] {
  if (!denoms) return []
  return list.filter((d) => (denoms[d.key] ?? 0) > 0).map((d) => ({ label: d.label, pieces: denoms[d.key], amount: denoms[d.key] * d.value }))
}

export function closeSlipSections(s: CloseSlip, boot: Bootstrap): SlipSection[] {
  const m = (v: number) => formatMoney(v, boot.company.currency, boot.company.exponent)
  const when = new Date(s.at).toLocaleString('en-GB', { timeZone: boot.company.timezone, dateStyle: 'medium', timeStyle: 'short' })
  const out: SlipSection[] = [{ title: '', rows: [['Date', when], ['Till', `${boot.branch.code} · ${boot.till?.code ?? ''}`], ['Teller', s.cashier]] }]
  if (s.takings && (s.takings.lines.length > 0 || (s.takings.refunds ?? []).length > 0)) {
    out.push({ title: 'Sales this shift', rows: [...s.takings.lines.map((l): [string, string] => [l.label, m(l.amount_minor)]),
      ...(s.takings.refunds ?? []).map((l): [string, string] => [`Refunded · ${l.label}`, `-${m(l.amount_minor)}`])], total: ['Total sales', m(s.takings.total_minor)] })
  }
  if (s.notes.length > 0) {
    out.push({ title: 'Notes and coins counted', rows: s.notes.map((n): [string, string] => [`${n.label} × ${n.pieces}`, m(n.amount)]), total: ['Cash counted', m(s.counted)] })
  }
  const cash: [string, string][] = s.notes.length > 0 ? [] : [['Cash counted', m(s.counted)]]
  if (s.expected !== null) {
    cash.push(['Cash expected', m(s.expected)])
    cash.push([(s.diff ?? 0) < 0 ? 'Short' : (s.diff ?? 0) > 0 ? 'Over' : 'Balanced', m(Math.abs(s.diff ?? 0))])
  }
  if (cash.length > 0) out.push({ title: 'Cash', rows: cash })
  const checks = s.other.filter((c) => c.counted !== null)
  if (checks.length > 0) {
    const v = (c: OtherCheck, n: number) => (c.pieces ? String(n) : m(n))
    out.push({ title: 'Mobile money, card, vouchers and coupons', rows: checks.map((c): [string, string] => [c.label,
      c.diff === 0 ? `${v(c, c.counted ?? 0)} balanced` : `${v(c, c.counted ?? 0)} (${(c.diff ?? 0) < 0 ? 'short' : 'over'} ${v(c, Math.abs(c.diff ?? 0))})`]) })
  }
  return out
}

export const CLOSE_SLIP_SIGNATURES = ['Teller', 'Checked by (manager)']

export function closeSlipEscPos(s: CloseSlip, boot: Bootstrap, width = WIDTH): EscPos {
  const p = new EscPos(width).align('center').bold(true).line(tradeName(boot)).bold(false).line(boot.branch.name)
  p.feed().bold(true).double(true).line('SHIFT CLOSED').double(false).bold(false)
  p.align('left')
  for (const sec of closeSlipSections(s, boot)) {
    p.rule()
    if (sec.title) p.bold(true).line(sec.title).bold(false)
    for (const [label, value] of sec.rows) {
      if (label.length + value.length + 1 > p.width) p.line(label).line(`  ${value}`)
      else p.columns(label, value)
    }
    if (sec.total) p.bold(true).columns(sec.total[0], sec.total[1]).bold(false)
  }
  p.rule()
  for (const who of CLOSE_SLIP_SIGNATURES) p.feed(2).line(`${who}:`).line('Signature ________________________________')
  return p.cut()
}
