import { describe, expect, it } from 'vitest'
import { lockedOnOpen, type Idle } from './idle'

const now = 1_800_000_000_000
const x = (over: Partial<Idle> = {}): Idle => ({ user: 'u', at: now - 60_000, locked: false, tries: 0, ...over })

describe('a till opened again', () => {
  it('is locked when it was locked, or was left longer than the idle time', () => {
    expect(lockedOnOpen(x({ locked: true }), 5, now)).toBe(true)
    expect(lockedOnOpen(x({ at: now - 5 * 60_000 }), 5, now)).toBe(true)
    expect(lockedOnOpen(x({ at: now + 3_600_000 }), 5, now)).toBe(true) // the clock was set back
  })
  it('is open while someone is using it, on a fresh sign-in, and when the lock is off', () => {
    expect(lockedOnOpen(x(), 5, now)).toBe(false)
    expect(lockedOnOpen(null, 5, now)).toBe(false)
    expect(lockedOnOpen(x({ locked: true }), 0, now)).toBe(false)
  })
})
