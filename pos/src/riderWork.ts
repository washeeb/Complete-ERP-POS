import { v7 as uuidv7 } from 'uuid'
import { ApiError, rider } from './api'
import { db, getSession, type QueueItem, type RiderOp } from './db'
import { enqueue, grantFor, sendQueue } from './offline'
import type { RiderDay, RiderJob } from './types'

/**
 * The rider's phone (Logistics). It shows the rider's own runs and keeps working without a signal: the day is kept on the
 * phone, and starting a run, a delivery and a failed delivery are queued like a till's sale, signed by the phone and sent
 * when there is a connection. With a connection the server is asked directly, so a wrong code is refused at the door.
 */
export type DeliverBody = {
  received_by: string
  code?: string
  photo?: string | null
  signature?: string | null
  paid_method?: string | null
  paid_reference?: string | null
  lat?: number
  lng?: number
}
export type DoneState = 'done' | 'queued'

const OPS: RiderOp[] = ['rider_start', 'rider_deliver', 'rider_fail', 'rider_fuel']
const isRiderOp = (q: Pick<QueueItem, 'type'>) => (OPS as string[]).includes(q.type)
const unreachable = (e: unknown) => e instanceof ApiError && (e.code === 'network' || e.code === 'signed_out')

/** The day as the rider should see it: what the server last said, with the work still waiting on this phone done. Pure. */
export function withWaiting(day: RiderDay, queue: Pick<QueueItem, 'type' | 'payload' | 'status'>[]): RiderDay {
  let runs = day.runs
  const change = (id: unknown, f: (j: RiderJob) => Partial<RiderJob>) => {
    runs = runs.map((r) => {
      if (!r.jobs.some((j) => j.id === id && j.status === 'out')) return r // the server has it already
      const jobs = r.jobs.map((j) => (j.id === id ? { ...j, ...f(j) } : j))
      const now = jobs.find((j) => j.id === id)!
      const cash_minor = r.cash_minor + (now.paid_method === 'cash' ? now.collected_minor : 0)
      const left = jobs.some((j) => j.status === 'out')
      return { ...r, jobs, cash_minor, status: left ? r.status : cash_minor > 0 ? ('back' as const) : ('closed' as const) }
    })
  }
  for (const q of queue) {
    if (q.status !== 'pending') continue // refused: the server's word stands until it is sent again
    const p = q.payload
    if (q.type === 'rider_start') {
      runs = runs.map((r) => (r.id === p.run_id && r.status === 'planned' ? { ...r, status: 'out' as const, jobs: r.jobs.map((j) => ({ ...j, status: 'out' as const })) } : r))
    } else if (q.type === 'rider_deliver') {
      const method = (p.paid_method as string | null | undefined) ?? null
      change(p.job_id, (j) => ({ status: 'delivered', received_by: String(p.received_by ?? ''), paid_method: method, collected_minor: method ? j.collect_minor : 0 }))
    } else if (q.type === 'rider_fail') {
      change(p.job_id, () => ({ status: 'failed', reason: String(p.reason ?? '') }))
    }
  }
  return { ...day, runs }
}

/** Cash the rider holds now: every run whose cash nobody has counted in. Pure. */
export const cashHeld = (day: RiderDay) => day.runs.filter((r) => r.status === 'out' || r.status === 'back').reduce((n, r) => n + r.cash_minor, 0)

/** Directions to the address in the phone's own maps. */
export const directions = (j: Pick<RiderJob, 'address'>, country: string | null) =>
  `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent([j.address, country].filter(Boolean).join(', '))}`

const riderQueue = async () => (await db.queue.orderBy('seq').toArray()).filter(isRiderOp)

export type Day = { day: RiderDay; offline: boolean; savedAt: string | null; pending: number; refused: { seq: number; label: string; error: string }[] }

/** Today's runs: from the server when it answers (a copy is kept), else the phone's copy; waiting work is shown as done. */
export async function loadDay(): Promise<Day> {
  const session = await getSession()
  if (!session) throw new ApiError('signed_out', 'Sign in again.', 401)
  let offline = false
  try {
    if (!session.token) throw new ApiError('network', 'Signed in offline.', 0)
    const day = await rider.day()
    await db.cache.put({ id: `rider:${session.userId}`, data: day, savedAt: new Date().toISOString() })
  } catch (e) {
    if (!unreachable(e)) throw e
    offline = true
  }
  const copy = (await db.cache.get(`rider:${session.userId}`)) as { data: RiderDay; savedAt: string } | undefined
  if (!copy) throw new ApiError('network', 'No connection, and this phone has no copy of your runs yet. Connect it once.', 0)
  const queue = await riderQueue()
  return {
    day: withWaiting(copy.data, queue), offline, savedAt: copy.savedAt,
    pending: queue.filter((q) => q.status === 'pending').length,
    refused: queue.filter((q) => q.status === 'review').map((q) => ({ seq: q.seq ?? 0, label: q.label ?? q.type, error: q.lastError ?? '' })),
  }
}

/** Ask the server; without one, keep the work on the phone. `beforeKeeping` may refuse (a code cannot be checked here). */
async function doOrKeep(type: RiderOp, payload: Record<string, unknown>, label: string, ask: () => Promise<unknown>, beforeKeeping?: () => void): Promise<DoneState> {
  const session = await getSession()
  const grant = session ? await grantFor(session.userId) : undefined // before asking: a sign-in that ended is forgotten on the way
  if (session?.token) {
    await sendQueue() // earlier work first: a delivery cannot arrive before its run started
    if (!(await riderQueue()).some((q) => q.status === 'pending')) {
      try {
        await ask()
        return 'done'
      } catch (e) {
        if (!unreachable(e)) throw e
      }
    }
  }
  beforeKeeping?.()
  if (!grant) throw new Error('Sign in again on this phone while it is connected, so it can keep working without a signal.')
  await enqueue({ id: uuidv7(), type, payload: { ...payload, at: new Date().toISOString() }, grant, label })
  return 'queued'
}

export const startRun = (id: string, number: string) => doOrKeep('rider_start', { run_id: id }, `Start ${number}`, () => rider.start(id))

export const deliver = (j: RiderJob, body: DeliverBody) =>
  doOrKeep('rider_deliver', { job_id: j.id, ...body }, `Delivered to ${j.name}`, () => rider.deliver(j.id, body), () => {
    if (!body.photo && !body.signature) throw new Error('No connection, so the code cannot be checked now. Add a photo or a signature as well.')
  })

export const fail = (j: RiderJob, reason: string, at: { lat?: number; lng?: number }) =>
  doOrKeep('rider_fail', { job_id: j.id, reason, ...at }, `Not delivered to ${j.name}`, () => rider.fail(j.id, { reason, ...at }))

export type FuelBody = { vehicle_id: string; litres: number; amount_minor: number; odometer_km: number; own_money: boolean }

/** Fuel put in. The phone chooses its id, so sending it twice still makes one entry. */
export const addFuel = (label: string, body: FuelBody) => {
  const entry = { id: uuidv7(), ...body }
  return doOrKeep('rider_fuel', entry, `Fuel for ${label}`, () => rider.fuel(entry))
}
