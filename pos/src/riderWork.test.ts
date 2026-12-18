import { describe, expect, it } from 'vitest'
import type { QueueItem } from './db'
import { batchOf } from './offline'
import { cashHeld, directions, withWaiting } from './riderWork'
import type { RiderDay, RiderJob } from './types'

const job = (id: string, more: Partial<RiderJob> = {}): RiderJob => ({
  id, number: `DLV-${id}`, status: 'out', name: `Customer ${id}`, phone: null, address: '12 Boundary Road, East Legon', landmark: null, zone: null, items: [],
  packages: 1, note: null, promised_at: null, collect_minor: 0, collected_minor: 0, paid_method: null, received_by: null, reason: null, has_code: true, ...more,
})
const day = (jobs: RiderJob[], status: 'planned' | 'out' = 'out', cash = 0): RiderDay => ({
  user: { id: 'u', name: 'Kwesi' }, branch: { id: 'b', code: 'HQ', name: 'Head Office', country: 'Ghana' }, company: { name: 'Demo', currency: 'GHS', demo: null },
  methods: [], reasons: [], runs: [{ id: 'r', number: 'RUN-1', status, vehicle_no: null, note: null, cash_minor: cash, jobs }],
})
const q = (type: QueueItem['type'], payload: Record<string, unknown>, status: QueueItem['status'] = 'pending') => ({ type, payload, status })

describe('the rider’s day with work still waiting on the phone', () => {
  it('starts a run, then shows the delivery done and the cash held', () => {
    const d = withWaiting(day([job('a', { status: 'planned', collect_minor: 8500 }), job('b', { status: 'planned' })], 'planned'),
      [q('rider_start', { run_id: 'r' }), q('rider_deliver', { job_id: 'a', received_by: 'Akosua', paid_method: 'cash' })])
    expect(d.runs[0].status).toBe('out')
    expect(d.runs[0].jobs.map((j) => j.status)).toEqual(['delivered', 'out'])
    expect(cashHeld(d)).toBe(8500)
  })

  it('finishes the run with the last stop: cash to hand in, or nothing', () => {
    const cash = withWaiting(day([job('a', { collect_minor: 8500 })]), [q('rider_deliver', { job_id: 'a', received_by: 'A', paid_method: 'cash' })])
    expect([cash.runs[0].status, cashHeld(cash)]).toEqual(['back', 8500])
    const momo = withWaiting(day([job('a', { collect_minor: 8500 })]), [q('rider_deliver', { job_id: 'a', received_by: 'A', paid_method: 'momo' })])
    expect([momo.runs[0].status, cashHeld(momo)]).toEqual(['closed', 0])
    const failed = withWaiting(day([job('a')]), [q('rider_fail', { job_id: 'a', reason: 'Nobody home' })])
    expect(failed.runs[0].jobs[0]).toMatchObject({ status: 'failed', reason: 'Nobody home' })
  })

  it('does not count work twice once the server has it, nor show refused work as done', () => {
    const had = day([job('a', { status: 'delivered', collect_minor: 8500, collected_minor: 8500, paid_method: 'cash' }), job('b')], 'out', 8500)
    expect(cashHeld(withWaiting(had, [q('rider_deliver', { job_id: 'a', paid_method: 'cash' })]))).toBe(8500)
    expect(withWaiting(day([job('a')]), [q('rider_deliver', { job_id: 'a' }, 'review')]).runs[0].jobs[0].status).toBe('out')
  })

  it('makes a directions link from the address', () => {
    expect(directions({ address: '12 Boundary Road & Lane' }, 'Ghana')).toContain('destination=12%20Boundary%20Road%20%26%20Lane%2C%20Ghana')
  })
})

describe('sending queued work', () => {
  it('splits photos over several requests, in order, and always sends at least one', () => {
    const big = (id: string) => ({ id, payload: { photo: 'x'.repeat(5_000_000) } })
    expect(batchOf([big('1'), big('2'), big('3')]).map((x) => x.id)).toEqual(['1'])
    expect(batchOf([{ id: '1', payload: { photo: 'x'.repeat(9_000_000) } }])).toHaveLength(1)
    expect(batchOf(Array.from({ length: 50 }, () => ({ payload: {} })))).toHaveLength(50)
  })
})
