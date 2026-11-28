import { formatMoney, prettyQty, toMilli } from './money'
import type { Raster } from './brand'
import type { Bootstrap, PostedSale } from './types'
import { sdcLines } from './evat'
import { footerLines } from './footer'
import { legalBeneath, tradeName } from './tradeName'

/**
 * ESC/POS receipts for 80 mm thermal printers (48 characters a line in font A; 32 on 58 mm), used by the desktop till for silent
 * printing. Text is sent as code page PC858 (Latin-1 + €): characters outside it become "?", and GH₵ is written "GHS".
 */
const ESC = 0x1b
const GS = 0x1d
export const WIDTH = 48

export class EscPos {
  private bytes: number[] = [ESC, 0x40, ESC, 0x74, 19] // initialise; code page 19 = PC858

  /** Characters a line: 48 on 80 mm paper, 32 on 58 mm (till Settings). */
  readonly width: number

  /**
   * What a line may hold: one character less than the paper's width. Some printers and their Windows drivers start a new
   * line when a line is completely full, so every amount printed on the line below its label (owner's photo, 2026-11-28).
   */
  get room(): number { return this.width - 1 }

  constructor(width = WIDTH) {
    this.width = width
  }

  text(s: string): this {
    for (const ch of s.replace(/GH₵/g, 'GHS').replace(/₵/g, 'GHS').normalize('NFC')) {
      const c = ch.codePointAt(0)!
      this.bytes.push(c < 0x80 ? c : (PC858[ch] ?? 0x3f))
    }
    return this
  }

  line(s = ''): this { return this.text(s).feed() }
  feed(n = 1): this { for (let i = 0; i < n; i++) this.bytes.push(0x0a); return this }
  align(a: 'left' | 'center' | 'right'): this { this.bytes.push(ESC, 0x61, { left: 0, center: 1, right: 2 }[a]); return this }
  bold(on: boolean): this { this.bytes.push(ESC, 0x45, on ? 1 : 0); return this }
  double(on: boolean): this { this.bytes.push(GS, 0x21, on ? 0x11 : 0); return this }

  /** Two columns on one line: left text, right text (left is cut if needed). */
  columns(left: string, right: string, width = this.room): this {
    const room = Math.max(1, width - right.length - 1)
    const l = left.length > room ? left.slice(0, room) : left
    return this.line(l + ' '.repeat(width - l.length - right.length) + right)
  }

  rule(): this { return this.line('-'.repeat(this.room)) }

  /** Text longer than a line, broken between words (never in the middle of a word, as the printer would). */
  wrapped(s: string, width = this.room): this {
    for (const l of wrap(s, width)) this.line(l)
    return this
  }

  /** QR code (model 2, error correction M), drawn by the printer. */
  qr(data: string, size = 6): this {
    const d = Array.from(new TextEncoder().encode(data))
    const len = d.length + 3
    this.bytes.push(GS, 0x28, 0x6b, 4, 0, 0x31, 0x41, 0x32, 0x00) // model 2
    this.bytes.push(GS, 0x28, 0x6b, 3, 0, 0x31, 0x43, size) // module size
    this.bytes.push(GS, 0x28, 0x6b, 3, 0, 0x31, 0x45, 0x31) // error correction M
    this.bytes.push(GS, 0x28, 0x6b, len & 0xff, len >> 8, 0x31, 0x50, 0x30, ...d) // store
    this.bytes.push(GS, 0x28, 0x6b, 3, 0, 0x31, 0x51, 0x30) // print
    return this
  }

  /** A black-and-white image (GS v 0, raster), e.g. the company logo. */
  image(r: { width: number; height: number; bytesPerRow: number; data: Uint8Array }): this {
    this.bytes.push(GS, 0x76, 0x30, 0, r.bytesPerRow & 0xff, r.bytesPerRow >> 8, r.height & 0xff, r.height >> 8)
    for (const b of r.data) this.bytes.push(b)
    return this
  }

  cut(): this { this.feed(4); this.bytes.push(GS, 0x56, 0x01); return this }

  toBytes(): Uint8Array { return Uint8Array.from(this.bytes) }

  toBase64(): string {
    let s = ''
    for (const b of this.bytes) s += String.fromCharCode(b)
    return btoa(s)
  }
}

// The accented letters a receipt may need, in PC858.
const PC858: Record<string, number> = {
  'é': 0x82, 'è': 0x8a, 'ê': 0x88, 'ë': 0x89, 'à': 0x85, 'â': 0x83, 'ä': 0x84, 'ç': 0x87, 'î': 0x8c, 'ï': 0x8b, 'ô': 0x93, 'ö': 0x94, 'ù': 0x97, 'û': 0x96, 'ü': 0x81,
  'É': 0x90, 'Ç': 0x80, 'Ö': 0x99, 'Ü': 0x9a, 'ñ': 0xa4, 'Ñ': 0xa5, '£': 0x9c, '€': 0xd5, '°': 0xf8, '×': 0x9e, '−': 0x2d, '–': 0x2d, '—': 0x2d, '’': 0x27, '‘': 0x27, '“': 0x22, '”': 0x22, '…': 0x2e,
  '·': 0xfa, // the middle dot ("date · cashier", "ZionEX · Powered by SES Labs"): PC858 has it at 0xFA, not at Latin-1's 0xB7
}

const PLAIN_UNITS = new Set(['PC', 'EA', 'PCS'])

/** Words over as many lines of `width` as needed; a word longer than a line is cut into pieces. */
export function wrap(s: string, width: number): string[] {
  const out: string[] = []
  let cur = ''
  for (let word of s.split(/\s+/).filter(Boolean)) {
    while (word.length > width) { if (cur) { out.push(cur); cur = '' } out.push(word.slice(0, width)); word = word.slice(width) }
    if (!cur) cur = word
    else if (cur.length + 1 + word.length <= width) cur += ` ${word}`
    else { out.push(cur); cur = word }
  }
  if (cur) out.push(cur)
  return out.length ? out : ['']
}

/**
 * The item columns of the screen receipt (SN · Item · Qty · Price · Total) on 80 mm paper; null on narrow paper, where
 * the name goes on its own line and "qty x price ... total" under it.
 */
function itemColumns(room: number) {
  if (room < 40) return null
  const qty = 5, price = 8, total = 9, sn = 3
  const item = room - sn - (qty + 1) - (price + 1) - (total + 1)
  const row = (a: string, b: string, c: string, d: string, e: string) =>
    a.padEnd(sn) + b.padEnd(item) + ' ' + c.padStart(qty) + ' ' + d.padStart(price) + ' ' + e.padStart(total)
  return { item, row }
}

/** The receipt as the screen (preview) one, in ESC/POS: the same parts in the same order (owner 2026-11-28). */
export function receiptEscPos(sale: PostedSale, boot: Bootstrap, logo: Raster | null = null, width = WIDTH): EscPos {
  const m = (v: number) => formatMoney(v, sale.currency, boot.company.exponent)
  const when = new Date(sale.occurred_at).toLocaleString('en-GB', { timeZone: boot.company.timezone, dateStyle: 'medium', timeStyle: 'short' })
  const p = new EscPos(width).align('center')
  if (logo) p.image(logo).feed()
  // The name customers see (an industry's trading name, else the company's) large when it fits on one line at double
  // width; otherwise in bold, broken between words. The legal name follows a trading name.
  const name = tradeName(boot)
  if (name.length <= Math.floor(p.room / 2)) p.bold(true).double(true).line(name).double(false).bold(false)
  else p.bold(true).wrapped(name).bold(false)
  const legal = legalBeneath(boot)
  if (legal) p.wrapped(legal)
  p.wrapped(boot.branch.name + (boot.branch.phone ? ` · Tel ${boot.branch.phone}` : ''))
  if (boot.company.tin || boot.company.vat_no) p.line([boot.company.tin && `TIN ${boot.company.tin}`, boot.company.vat_no && `VAT ${boot.company.vat_no}`].filter(Boolean).join(' '))
  p.rule().bold(true).line(`${sale.kind === 'return' ? 'RETURN' : 'Receipt'} ${sale.receipt_no}`).bold(false).wrapped(`${when} · ${sale.cashier}`)
  if (sale.order_number) p.bold(true).line(`Order ${sale.order_number.slice(-3)}`).bold(false)
  if (sale.walk_in?.name) p.line(`Customer: ${sale.walk_in.name}`)
  p.align('left').rule()
  // Item amounts without the currency, which the column header states once (as on the screen receipt).
  const n = (v: number) => m(v).replace(/^(-?)\S+ /, '$1')
  const cols = itemColumns(p.room)
  if (cols) p.bold(true).line(cols.row('SN', 'Item', 'Qty', 'Price', 'Total')).bold(false).line(`Amounts in ${m(0).split(' ')[0]}`).rule()
  sale.lines.forEach((l, i) => {
    const unit = PLAIN_UNITS.has(l.uom) ? '' : ` ${l.uom}`
    const qty = `${prettyQty(toMilli(l.qty))}${unit}`
    // A unit too wide for the Qty column ("12 CTN") goes with the name instead.
    const fits = qty.length <= 5
    const label = fits || !unit ? l.name : `${l.name} (${l.uom})`
    const shortQty = fits ? qty : prettyQty(toMilli(l.qty))
    const first = cols && cols.row(String(i + 1), wrap(label, cols.item - 1)[0], shortQty, n(l.unit_price_minor), n(l.line_total_minor))
    if (cols && first && first.length <= p.room) {
      // The name in its column, broken between words; the numbers on its first line.
      const name = wrap(label, cols.item - 1)
      p.line(first)
      for (const more of name.slice(1)) p.line(cols.row('', more, '', '', '').trimEnd())
    } else { // narrow paper, or amounts too wide for the columns: the name, then "qty x price ... total" under it
      p.wrapped(l.name)
      p.columns(`  ${qty} x ${m(l.unit_price_minor)}`, m(l.line_total_minor))
    }
    for (const pr of l.promotions ?? []) p.columns(`  ${pr.name}`, `-${m(pr.saving_minor)}`)
    if (l.note) p.wrapped(`   ${l.note}`)
    if (l.dosage) p.wrapped(`   Dosage: ${l.dosage}`)
    if (l.serials?.length) p.wrapped(`  S/N ${l.serials.join(', ')}`)
  })
  if (sale.comment) p.rule().line(sale.comment)
  p.rule()
  if ((sale.discount_minor ?? 0) > 0) p.columns('You saved', m(sale.discount_minor ?? 0))
  p.bold(true).columns(sale.kind === 'return' ? 'REFUND' : 'TOTAL', m(sale.total_minor)).bold(false)
  if ((sale.tip_minor ?? 0) > 0) p.columns('Tip — thank you', m(sale.tip_minor ?? 0))
  for (const pay of sale.payments) p.columns(pay.method + (pay.reference ? ` ${pay.reference}` : ''), m(pay.tendered_minor))
  if (sale.change_minor > 0) p.columns('Change', m(sale.change_minor))
  p.rule().line(sale.prices_include_tax ? 'Prices include tax.' : 'Prices exclude tax.').columns('Before tax', m(sale.net_minor))
  for (const t of sale.tax_breakdown) p.columns(`${t.name} ${(t.rate_bp / 100).toFixed(2)}%`, m(t.amount_minor))
  p.align('center')
  if (sale.fiscal?.code) {
    p.feed().line(`GRA E-VAT ${sale.fiscal.code}`)
    for (const l of sdcLines(sale.fiscal.sdc)) p.line(l)
    if (sale.fiscal.qr) p.qr(sale.fiscal.qr, 5).feed()
  }
  p.feed().qr(sale.receipt_no).feed()
  if (sale.kind === 'return') { // a return slip: both sign, and it goes in the file
    if (sale.approved_by) p.columns('Approved by', sale.approved_by)
    p.feed().line('Customer ________________________').feed().line('Manager  ________________________')
  }
  for (const line of footerLines(boot.receipt_footer)) p.wrapped(line) // each message on its own line
  // The software maker's name and contact, in bold so they read clearly on thermal paper.
  p.bold(true)
  for (const line of boot.brand?.credit ?? []) p.wrapped(line)
  if (boot.brand?.powered_by) p.wrapped(boot.brand.powered_by)
  p.bold(false)
  return p.cut()
}
