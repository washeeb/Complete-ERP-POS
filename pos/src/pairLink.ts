import { db, queueCounts, type CacheRecord } from './db'

/**
 * The sales demo's sign-in page opens the till at `/pos/#pair=CODE` ("Open this branch's till"): the till enrols with
 * that one-time code by itself. The code is taken off the address at once, so it is not left in the history. Anywhere
 * else it is only the code typed for you: it still has to be a valid, unused code the back office issued.
 */
export function takePairCode(hash = location.hash): string | null {
  const m = /^#pair=([A-Za-z0-9]{4}-?[A-Za-z0-9]{4}-?[A-Za-z0-9]{4})$/.exec(hash)
  if (!m) return null
  history.replaceState(null, '', location.pathname + location.search)
  return m[1].toUpperCase()
}

/**
 * A till already paired that is asked to become another branch's till: only in the sales demo, and only with nothing
 * waiting to be sent (a real till never forgets its pairing from a link, and no sale is ever lost).
 */
export async function mayRepairForDemo(): Promise<boolean> {
  const boot = (await db.cache.get('bootstrap')) as Extract<CacheRecord, { id: 'bootstrap' }> | undefined
  if (!boot?.data.company.demo) return false
  return (await queueCounts()).total === 0 && (await db.pendingSales.count()) === 0
}

/** Forget this browser's till (device, sign-in, shift, offline PINs and copies) before it enrols as another one. */
export async function forgetTill(): Promise<void> {
  await Promise.all([db.kv.clear(), db.cache.clear(), db.grants.clear()])
}
