import { beforeEach, describe, expect, it, vi } from 'vitest'

// The demo's "Open this branch's till" link (/pos/#pair=CODE): the code is read once and taken off the address.
const state = { boot: null as unknown, queued: 0, pending: 0 }
vi.mock('./db', () => ({
  db: { cache: { get: vi.fn(async () => state.boot) }, pendingSales: { count: vi.fn(async () => state.pending) } },
  queueCounts: vi.fn(async () => ({ pending: state.queued, review: 0, total: state.queued })),
}))
const replaced: string[] = []
vi.stubGlobal('location', { pathname: '/pos/', search: '' })
vi.stubGlobal('history', { replaceState: (_: unknown, __: string, url: string) => replaced.push(url) })
const { mayRepairForDemo, takePairCode } = await import('./pairLink')

describe('pair link', () => {
  beforeEach(() => { replaced.length = 0; state.boot = null; state.queued = 0; state.pending = 0 })

  it('reads the one-time code and takes it off the address', () => {
    expect(takePairCode('#pair=abcd-EFGH-jkmn')).toBe('ABCD-EFGH-JKMN')
    expect(replaced).toEqual(['/pos/'])
  })

  it('ignores anything else', () => {
    expect(takePairCode('')).toBeNull()
    expect(takePairCode('#pair=ABCD')).toBeNull()
    expect(takePairCode('#pair=ABCD-EFGH-JKMN&x=1')).toBeNull()
    expect(replaced).toEqual([])
  })

  it('lets a paired till become another branch\'s only in the demo, and only with nothing waiting to be sent', async () => {
    expect(await mayRepairForDemo()).toBe(false) // nothing known about this till yet
    state.boot = { data: { company: { demo: null } } }
    expect(await mayRepairForDemo()).toBe(false) // a real till
    state.boot = { data: { company: { demo: 'Sales demo' } } }
    expect(await mayRepairForDemo()).toBe(true)
    state.queued = 1
    expect(await mayRepairForDemo()).toBe(false)
    state.queued = 0; state.pending = 2
    expect(await mayRepairForDemo()).toBe(false)
  })
})
