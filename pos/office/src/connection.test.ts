import { beforeEach, describe, expect, it, vi } from 'vitest'

// The page: an event target the notices listen on (the tests run without a browser).
const page = Object.assign(new EventTarget(), { zxRequestLimit: 50 })
vi.stubGlobal('window', page)
const heard: string[] = []
const busy: number[] = []
page.addEventListener('zx-connection', (e) => heard.push((e as CustomEvent<string>).detail))
page.addEventListener('zx-busy', (e) => busy.push((e as CustomEvent<number>).detail))
const c = await import('./connection')

const ok = () => Promise.resolve(new Response('{}'))
const down = () => Promise.reject(new TypeError('Failed to fetch'))
const press = () => page.dispatchEvent(new Event('pointerdown'))

beforeEach(() => {
  heard.length = 0
  busy.length = 0
  vi.stubGlobal('fetch', () => Promise.resolve(new Response('null'))) // the progress check: no long work going
})

describe('what the new back office says about the connection (as the classic one)', () => {
  it('keeps quiet about one missed background refresh, says so when it keeps failing, then Connected again', async () => {
    await expect(c.reach(down)).rejects.toThrow(c.UNREACHABLE)
    expect(heard).toEqual([]) // one blip: nobody needs to hear about it
    await expect(c.reach(down)).rejects.toThrow(c.UNREACHABLE)
    expect(heard).toEqual(['background'])
    await expect(c.reach(down)).rejects.toBeInstanceOf(c.ConnectionError)
    expect(heard).toEqual(['background']) // said once
    await c.reach(ok)
    expect(heard).toEqual(['background', 'back'])
    await c.reach(ok)
    expect(heard).toEqual(['background', 'back'])
    expect(busy.at(-1)).toBe(0)
  })

  it('always says when something the person just did did not reach the server', async () => {
    press()
    await expect(c.reach(down)).rejects.toThrow(c.UNREACHABLE_CLICKED)
    await c.reach(ok)
    expect(heard).toEqual(['back'])
  })

  it('stops waiting for an answer that never comes, unless long work is still reporting', async () => {
    const never = (signal: AbortSignal) => new Promise<Response>((_, fail) => signal.addEventListener('abort', () => fail(new DOMException('aborted', 'AbortError'))))
    await expect(c.reach(never)).rejects.toThrow(c.STALLED)
    expect(heard).toEqual(['stalled'])
    await c.reach(ok)

    // An import reporting its progress: the page keeps waiting (here until it answers).
    let reports = 0
    vi.stubGlobal('fetch', () => { reports++; return Promise.resolve(new Response(JSON.stringify({ label: 'Importing', done: 1, total: 9, left: null, background: false }))) })
    const slow = () => new Promise<Response>((done) => setTimeout(() => done(new Response('{}')), 300))
    await expect(c.reach(slow)).resolves.toBeInstanceOf(Response)
    expect(reports).toBeGreaterThan(1)
  })

  it('leaves a request the page itself stopped (the person typed on) alone', async () => {
    const own = new AbortController()
    const run = (signal: AbortSignal) => new Promise<Response>((_, fail) => signal.addEventListener('abort', () => fail(new DOMException('aborted', 'AbortError'))))
    const p = c.reach(run, own.signal)
    own.abort()
    await expect(p).rejects.toThrow('aborted')
    expect(heard).toEqual([])
  })

  it('puts a server error in plain words, with the reference to give support', () => {
    expect(c.failureText(500, { problem: 'Phone was left empty.', reference: 'REF-1' })).toBe('Phone was left empty. Tell SyncLytics support this reference: REF-1')
    expect(c.failureText(422, { detail: 'Choose a branch.' })).toBe('Choose a branch.')
    expect(c.failureText(503, {})).toContain('being updated')
    expect(c.failureText(500, { message: 'Server Error' })).toContain('noted in the server log')
  })
})
