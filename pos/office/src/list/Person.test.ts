import { describe, expect, it } from 'vitest'
import { renamedNow } from './Person'

describe('renamedNow', () => {
  it("gives today's name for a renamed person's field", () => {
    expect(renamedNow({ renamed: { by: 'Ama Owusu' } }, 'by')).toBe('Ama Owusu')
    expect(renamedNow({ renamed: { by: 'Ama Owusu' } }, 'approved_by')).toBeUndefined()
  })

  it('reads nothing from a row without renames (PHP sends an empty map as [])', () => {
    expect(renamedNow({ renamed: [] }, 'by')).toBeUndefined()
    expect(renamedNow({}, 'by')).toBeUndefined()
    expect(renamedNow(null, 'by')).toBeUndefined()
  })
})
