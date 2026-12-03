import { describe, expect, it } from 'vitest'
import { calculate } from './calc'

describe('the top bar calculator', () => {
  it('works out sums with the shop keys, brackets and percent', () => {
    expect(calculate('')).toBeNull()
    expect(calculate('2 + 3 × 4')).toBe(14)
    expect(calculate('(2 + 3) × 4')).toBe(20)
    expect(calculate('10 ÷ 4')).toBe(2.5)
    expect(calculate('200 + 10%')).toBe(220)
    expect(calculate('200 − 10%')).toBe(180)
    expect(calculate('50%')).toBe(0.5)
    expect(calculate('1,250.50 + 0.1 + 0.2')).toBe(1250.8)
    expect(calculate('-5 + 2')).toBe(-3)
  })

  it('says what is wrong instead of guessing', () => {
    expect(() => calculate('5 ÷ 0')).toThrow('Cannot divide by zero')
    expect(() => calculate('2 +')).toThrow('Check the sum')
    expect(() => calculate('(2 + 3')).toThrow('Check the sum')
    expect(() => calculate('alert(1)')).toThrow('Check the sum')
  })
})
