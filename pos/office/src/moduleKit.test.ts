import { describe, expect, it } from 'vitest'
import type { ModulePages, ModuleRoutes } from './moduleKit'
import { adminEquivalent, appPathFor, modulePage, routeOf } from './paths'

// The industry modules' back-office pages (office/src/modules/<Name>): each address has a screen, no two modules claim
// the same page, and an address opens the module's page through the shared address map.
const routes = import.meta.glob<ModuleRoutes>('./modules/*/routes.ts', { eager: true, import: 'routes' })
const pages = import.meta.glob<ModulePages>('./modules/*/pages.tsx', { eager: true, import: 'pages' })
const folder = (p: string) => p.split('/')[2]

describe('industry modules in the back office', () => {
  it('gives every page key a screen, in the same module, and no key twice', () => {
    expect(Object.keys(routes).map(folder).sort()).toEqual(Object.keys(pages).map(folder).sort())
    const screens = new Map(Object.entries(pages).map(([file, p]) => [folder(file), p]))
    const owner = new Map<string, string>()
    for (const [file, r] of Object.entries(routes)) {
      expect(new Set(r.pages.map((p) => p.key))).toEqual(new Set(Object.keys(screens.get(folder(file)) ?? {})))
      for (const key of new Set(r.pages.map((p) => p.key))) {
        expect(owner.get(key), key).toBeUndefined()
        owner.set(key, folder(file))
      }
    }
    expect(owner.size).toBe(45)
  })

  it('opens a module page from its address and from its classic address', () => {
    expect(routeOf('/office/manufacturing/boms/0190c3a4-5b6d-7e8f-9a0b-1c2d3e4f5a6b/edit'))
      .toEqual({ page: 'module', key: 'mfg-bom-form', id: '0190c3a4-5b6d-7e8f-9a0b-1c2d3e4f5a6b' })
    expect(routeOf('/office/prescriptions')).toEqual({ page: 'module', key: 'prescriptions', id: null })
    expect(adminEquivalent({ page: 'module', key: 'nhis-claim', id: 'x' })).toBe('/admin/nhis-claims/x')
    expect(adminEquivalent({ page: 'module', key: 'not-a-page', id: null })).toBeNull()
    expect(appPathFor('/admin/van-settlements')).toBe('/office/distribution/settlements')
    expect(modulePage('rest-report')?.title).toBe('Tips & voids')
    expect(routeOf('/office/restaurant/nope')).toEqual({ page: 'home' })
  })
})
