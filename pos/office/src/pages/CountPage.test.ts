import { describe, expect, it } from 'vitest'
import { diffColour, reasonsWanted, repeated } from './CountPage'

describe('entering counts', () => {
  it('points out a product counted twice in one go (only the later count would stand)', () => {
    expect(repeated([{ product_id: 'milo' }, { product_id: 'sugar' }, { product_id: 'milo' }])).toEqual([3])
    expect(repeated([{ product_id: 'milo' }, { product_id: '' }, { product_id: '' }])).toEqual([])
  })
})

describe('a count difference', () => {
  it('is red when short, amber when over, green when exact, and plain when not counted', () => {
    expect(diffColour('-2')).toBe('var(--zx-bad)')
    expect(diffColour('3')).toBe('var(--zx-warn)')
    expect(diffColour('0')).toBe('var(--zx-good)')
    expect(diffColour(null)).toBeUndefined()
  })
})

describe('reasons for differences', () => {
  it('asks for them before submitting a count that shows the expected figures, and before approving any count', () => {
    expect(reasonsWanted({ status: 'counting', unexplained: 2, reasons_at_submit: true })).toContain('2 lines are short or over without a reason')
    expect(reasonsWanted({ status: 'counting', unexplained: 1, reasons_at_submit: true })).toContain('before submitting')
    expect(reasonsWanted({ status: 'counting', unexplained: 1, reasons_at_submit: false })).toBe('') // blind: the counter cannot see them
    expect(reasonsWanted({ status: 'submitted', unexplained: 1, reasons_at_submit: false })).toContain('before it is approved')
    expect(reasonsWanted({ status: 'submitted', unexplained: 0, reasons_at_submit: true })).toBe('')
    expect(reasonsWanted({ status: 'posted', unexplained: 3, reasons_at_submit: true })).toBe('')
  })
})
