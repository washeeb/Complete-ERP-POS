import { describe, expect, it } from 'vitest'
import { closeSlipEscPos, closeSlipSections, noteLines, type CloseSlip } from './closeSlip'
import type { Bootstrap } from './types'

const boot = { company: { name: 'Oheneba Demo', currency: 'GHS', exponent: 2, timezone: 'Africa/Accra' }, branch: { code: 'HQ', name: 'Head Office' },
  till: { code: 'T01' } } as unknown as Bootstrap
const ascii = (b: Uint8Array) => Array.from(b).map((c) => (c >= 0x20 && c < 0x7f ? String.fromCharCode(c) : c === 0x0a ? '\n' : '·')).join('')
const list = [{ key: 'n200', label: 'GH₵200 note', value: 20000 }, { key: 'n50', label: 'GH₵50 note', value: 5000 }, { key: 'c1', label: 'GH₵1 coin', value: 100 }]
const slip: CloseSlip = {
  at: '2026-12-17T18:05:00Z', cashier: 'Esi', counted: 34000, expected: 33500, diff: 500,
  notes: noteLines({ n200: 1, n50: 2, c1: 40 }, list),
  other: [{ key: 'momo:mtn', label: 'MTN MoMo', expected: 12000, counted: 11000, diff: -1000 }, { key: 'card', label: 'Card terminal', expected: 5000, counted: null, diff: null }],
  takings: { lines: [{ label: 'Cash', amount_minor: 23500 }, { label: 'MTN MoMo', amount_minor: 12000 }], total_minor: 35500 },
}

describe('the end-of-shift slip', () => {
  it('lists the notes and coins counted largest first, the cash against what was expected, and the checks', () => {
    expect(slip.notes).toEqual([{ label: 'GH₵200 note', pieces: 1, amount: 20000 }, { label: 'GH₵50 note', pieces: 2, amount: 10000 }, { label: 'GH₵1 coin', pieces: 40, amount: 4000 }])
    const sections = closeSlipSections(slip, boot)
    expect(sections.map((x) => x.title)).toEqual(['', 'Sales this shift', 'Notes and coins counted', 'Cash', 'Mobile money, card, vouchers and coupons'])
    expect(sections[2].total).toEqual(['Cash counted', 'GH₵ 340.00'])
    expect(sections[3].rows).toEqual([['Cash expected', 'GH₵ 335.00'], ['Over', 'GH₵ 5.00']])
    expect(sections[4].rows).toEqual([['MTN MoMo', 'GH₵ 110.00 (short GH₵ 10.00)']]) // the card was not checked: left off
    const text = ascii(closeSlipEscPos(slip, boot).toBytes())
    expect(text).toContain('SHIFT CLOSED')
    expect(text).toContain('Checked by (manager):')
    expect(text).not.toContain('offline') // nothing about the connection on paper (owner 2026-11-09)
  })

  it('shows the count alone on a vault (blind), and one amount when not counted note by note', () => {
    const blind = closeSlipSections({ ...slip, notes: [], expected: null, diff: null, other: [] }, boot)
    expect(blind.map((x) => x.title)).toEqual(['', 'Sales this shift', 'Cash'])
    expect(blind[2].rows).toEqual([['Cash counted', 'GH₵ 340.00']])
    expect(noteLines(null, list)).toEqual([])
  })
})
