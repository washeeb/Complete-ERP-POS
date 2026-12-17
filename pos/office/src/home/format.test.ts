import { describe, expect, it } from 'vitest'
import { keepMoneyTogether } from './format'

describe('lists keep their text readable (owner 2026-12-17)', () => {
  it('keeps an amount on one line after its currency sign', () => {
    expect(keepMoneyTogether('sold at an old price: LOFNAC GEL: GH₵ 20.00; the price now is GH₵ 15.00'))
      .toBe('sold at an old price: LOFNAC GEL: GH₵ 20.00; the price now is GH₵ 15.00')
    expect(keepMoneyTogether('-2 AMP in PHA-W1')).toBe('-2 AMP in PHA-W1')
  })
})
