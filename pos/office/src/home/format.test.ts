import { describe, expect, it } from 'vitest'
import { change, keepMoneyTogether, percent } from './format'

describe('lists keep their text readable (owner 2026-12-17)', () => {
  it('keeps an amount on one line after its currency sign', () => {
    expect(keepMoneyTogether('sold at an old price: LOFNAC GEL: GH₵ 20.00; the price now is GH₵ 15.00'))
      .toBe('sold at an old price: LOFNAC GEL: GH₵ 20.00; the price now is GH₵ 15.00')
    expect(keepMoneyTogether('-2 AMP in PHA-W1')).toBe('-2 AMP in PHA-W1')
  })

  it('never drops a percent sign (or °C) to the next line (owner 2026-12-20)', () => {
    expect(keepMoneyTogether('62.1 %')).toBe('62.1\u00a0%')
    expect(keepMoneyTogether('up 12 % at 4.5 °C, 10% off')).toBe('up 12\u00a0% at 4.5\u00a0°C, 10% off')
    expect(percent(11.5)).toBe('11.5\u00a0%')
    expect(change(6.94, 10)).toBe('+6.9\u00a0%')
  })
})
