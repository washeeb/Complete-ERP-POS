import type { AnswerTable } from '../api'

/**
 * Ask your business: what can be drawn from an answer's table, and the table as text to copy or a file for Excel.
 * The chart uses the same figures as the table (nothing is worked out again): the first column names the bars or the
 * points, one figure column gives their size.
 */

export type Figure = { prefix: string; suffix: string; decimals: number; value: number }

/** "GH₵ 68,433.84" → 68433.84 (prefix "GH₵ "), "34.5 %" → 34.5, "1,675" → 1675; null when it is not one figure. */
export function figure(v: unknown): Figure | null {
  if (typeof v === 'number') return Number.isFinite(v) ? { prefix: '', suffix: '', decimals: Number.isInteger(v) ? 0 : 2, value: v } : null
  if (typeof v !== 'string') return null
  const s = v.trim()
  if (/\d{4}-\d{2}/.test(s)) return null // a date, not a figure
  const m = /^(\D{0,5}?)\s*([-−]?)\s*(\d[\d,]*(?:\.(\d+))?)\s*(%|[A-Za-z ]{0,8})$/.exec(s)
  if (!m) return null
  const value = parseFloat(m[3].replace(/,/g, '')) * (m[2] ? -1 : 1)
  return Number.isFinite(value) ? { prefix: m[1] ? `${m[1].trim()} ` : '', suffix: m[5] ? (m[5] === '%' ? ' %' : ` ${m[5].trim()}`) : '', decimals: m[4]?.length ?? 0, value } : null
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const NOT_A_SIZE = /\b(code|sku|phone|number|no\.?|id|barcode|year|rank)\b/i
const PREFERRED = /sales|amount|total|value|owe|owed|balance|due|revenue|spent|cash|profit|margin|quantity|qty/i

export type AnswerChart =
  | { kind: 'time'; labels: string[]; values: number[]; column: string; format: (v: number) => string }
  | { kind: 'bars'; items: { name: string; value: number }[]; column: string; format: (v: number) => string; of: number }

/** A short axis label for a period in the first column ("2026-11-14" → "14", "2026-11" → "Nov"), or null. */
function period(v: string): string | null {
  let m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v)
  if (m) return String(Number(m[3]))
  m = /^(\d{4})-(\d{2})$/.exec(v)
  if (m) return MONTHS[Number(m[2]) - 1] ?? null
  m = /^\d{4}-?W(\d{1,2})$/i.exec(v)
  if (m) return `W${Number(m[1])}`
  return null
}

/** The chart for a table, or null when a chart would not help (one row, no figure column, mixed or negative figures). */
export function chartOf(t: AnswerTable, maxBars = 12): AnswerChart | null {
  if (t.rows.length < 2 || t.columns.length < 2) return null
  const candidates = t.columns.map((c, j) => ({ c, j })).slice(1).filter(({ c, j }) => {
    if (NOT_A_SIZE.test(c)) return false
    const f = t.rows.map((r) => figure(r[j]))
    return f.every((x) => x !== null) && f.every((x) => x!.prefix === f[0]!.prefix && x!.suffix === f[0]!.suffix) && f.some((x) => x!.value > 0) && f.every((x) => x!.value >= 0)
  })
  if (candidates.length === 0) return null
  const pick = candidates.find(({ c }) => PREFERRED.test(c) && c !== 'Share') ?? candidates.find(({ c }) => c !== 'Share') ?? candidates[0]
  const figures = t.rows.map((r) => figure(r[pick.j])!)
  const { prefix, suffix } = figures[0]
  const decimals = Math.max(...figures.map((f) => f.decimals))
  const format = (v: number) => `${prefix}${v.toLocaleString(undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals })}${suffix}`
  const names = t.rows.map((r) => String(r[0] ?? ''))
  const periods = names.map(period)
  if (periods.every((p) => p !== null) && names.length <= 31 && new Set(periods).size === periods.length) {
    return { kind: 'time', labels: periods as string[], values: figures.map((f) => f.value), column: pick.c, format }
  }
  const seen = new Map<string, number>()
  const items = names.map((n, i) => {
    const k = seen.get(n) ?? 0
    seen.set(n, k + 1)
    return { name: k ? `${n} (${k + 1})` : n || '—', value: figures[i].value }
  })
  const top = items.length > maxBars ? [...items].sort((a, b) => b.value - a.value).slice(0, maxBars) : items
  return { kind: 'bars', items: top, column: pick.c, format, of: items.length }
}

/** Tab-separated, so it pastes into Excel or a spreadsheet as columns, and reads well in a message. */
export function tableText(t: AnswerTable): string {
  const clean = (v: unknown) => String(v ?? '').replace(/[\t\r\n]+/g, ' ')
  return [t.title, t.columns.map(clean).join('\t'), ...t.rows.map((r) => r.map(clean).join('\t')), ...(t.note ? [t.note] : [])].join('\n')
}

/** CSV (with the mark that makes Excel read it as UTF-8, so "GH₵" shows right). */
export function tableCsv(t: AnswerTable): string {
  const cell = (v: unknown) => { const s = String(v ?? ''); return /[",\r\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s }
  return `﻿${[t.columns.map(cell).join(','), ...t.rows.map((r) => r.map(cell).join(','))].join('\r\n')}\r\n`
}

/** "Sales 2026-11-01 to 2026-11-30 by teller" → "sales-2026-11-01-to-2026-11-30-by-teller.csv" */
export function csvName(title: string): string {
  return `${title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80) || 'answer'}.csv`
}
