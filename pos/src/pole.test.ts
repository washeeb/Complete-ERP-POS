import { describe, expect, it } from 'vitest'
import type { DisplayState } from './customerDisplay'
import { poleLines, spread } from './pole'

/** The customer pole display (owner 2026-11-29): two lines of 20, plain ASCII, the amount never cut. */
const brand = { name: 'Adom Mart Kasoa', color: '#7A1F5C', on_color: '#fff', logo_url: null, logo_dark_url: null }
const base = { brand, currency: 'GHS', exponent: 2 }
const lines = (s: DisplayState) => poleLines(s)

describe('pole display', () => {
  it('fits a name and an amount in 20, cutting the name and never the amount', () => {
    expect(spread('Milo 400g tin', 'GHS 50.00')).toBe('Milo 400g  GHS 50.00')
    expect(spread('Golden Tree chocolate bar', 'GHS 1,234.50')).toBe('Golden  GHS 1,234.50')
    expect(spread('X', 'GHS 50.00')).toHaveLength(20)
  })

  it('shows each moment of the sale in two lines', () => {
    expect(lines({ stage: 'idle', ...base })).toEqual(['  Adom Mart Kasoa', '      Welcome'])
    expect(lines({ stage: 'sale', ...base, discount: 0, total: 7500, lines: [{ name: 'Milo 400g tin', qty: '1', unit: 'PC', total: 5000 }, { name: 'Bread', qty: '1', unit: 'PC', total: 2500 }] }))
      .toEqual(['Bread      GHS 25.00', 'TOTAL      GHS 75.00'])
    expect(lines({ stage: 'pay', ...base, lines: [], total: 7500, paid: 2000, due: 5500, change: 0 })).toEqual(['TOTAL      GHS 75.00', 'TO PAY     GHS 55.00'])
    expect(lines({ stage: 'pay', ...base, lines: [], total: 7500, paid: 10000, due: 0, change: 2500 })).toEqual(['PAID      GHS 100.00', 'CHANGE     GHS 25.00'])
    expect(lines({ stage: 'done', ...base, total: 7500, paid: 10000, change: 2500 })).toEqual(['CHANGE     GHS 25.00', '     Thank you!'])
    for (const l of lines({ stage: 'done', ...base, total: 7500, paid: 7500, change: 0 })) expect(l.length).toBeLessThanOrEqual(20)
  })
})
