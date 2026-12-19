import { beforeEach, describe, expect, it, vi } from 'vitest'

// On a shared computer nobody sees which pages someone else opened (walk-through, 2026-12-19).
const store = new Map<string, string>()
vi.stubGlobal('localStorage', { getItem: (k: string) => store.get(k) ?? null, setItem: (k: string, v: string) => store.set(k, v), removeItem: (k: string) => store.delete(k) })

describe('recent pages', () => {
  beforeEach(() => { store.clear(); vi.resetModules() })

  it('are kept for each person, and the old list without a name is dropped', async () => {
    store.set('zx-recent', JSON.stringify([{ url: '/office/sales', label: 'Till sales' }]))
    const { recentOf, recentPages, rememberPage } = await import('./recent')
    rememberPage('/office/stock', 'Stock') // nobody signed in yet
    expect(recentPages()).toEqual([])
    recentOf('ama')
    expect(recentPages()).toEqual([])
    rememberPage('/office/customers', 'Customers')
    recentOf('kofi')
    expect(recentPages()).toEqual([])
    recentOf('ama')
    expect(recentPages()).toEqual([{ url: '/office/customers', label: 'Customers' }])
    expect(store.has('zx-recent')).toBe(false)
  })
})
