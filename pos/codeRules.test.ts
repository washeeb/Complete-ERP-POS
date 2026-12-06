import { readdirSync, readFileSync } from 'node:fs'
import { dirname, join, relative, resolve, sep } from 'node:path'
import { describe, expect, it } from 'vitest'

// Source rules for the till (src) and the back office (office/src), run with npm test. Mistakes the type checker cannot see, found on screen by the owner. Each rule names the report that started it.
const roots = ['office/src', 'src']
const files = roots.flatMap(function walk(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const p = join(dir, e.name)
    if (e.isDirectory()) return walk(p)
    return /\.(ts|tsx)$/.test(e.name) && !/\.test\.tsx?$/.test(e.name) ? [p] : []
  })
})
const lines = files.flatMap((f) => readFileSync(f, 'utf8').split(/\r?\n/).map((text, i) => ({ where: `${relative('.', f)}:${i + 1}`, text })))

describe('code rules', () => {
  it('writes ${…} only inside `backticks`: in "quotes" it is sent as it is and the style is dropped (2026-12-04, progress card with no padding)', () => {
    const quoted = /(["'])(?:(?!\1)[^`\\]|\\.)*\$\{[^}]*\}(?:(?!\1)[^`\\]|\\.)*\1/
    const bad = lines.filter((l) => !l.text.includes('`') && !/^\s*(\/\/|\*)/.test(l.text) && quoted.test(l.text)).map((l) => l.where)
    expect(bad).toEqual([])
  })

  it('pins bars to the bottom of a page only through shell/edgeBar: a hand-written sticky bottom hangs above the window edge (2026-11-26 save bar, 2026-12-04 Ask box)', () => {
    const bad = lines.filter((l) => l.where.startsWith(join('office', 'src')) && !l.where.includes('edgeBar.ts')
      && /position:\s*'sticky'/.test(l.text) && /\bbottom:/.test(l.text)).map((l) => l.where)
    expect(bad).toEqual([])
  })

  it('keeps the industry modules behind their walls: shared code finds a module only through import.meta.glob, and no module imports another (2026-12-06, single-industry editions)', () => {
    // office/src/modules/<Name> and src/modules/<Name>: an edition built without a module folder must still build.
    const moduleOf = (p: string) => relative('.', resolve(p)).split(sep).join('/').match(/^((?:office\/)?src\/modules\/[^/]+)(\/|$)/)?.[1] ?? null
    const bad = files.flatMap((f) => [...readFileSync(f, 'utf8').matchAll(/(?:from|import)\s*\(?\s*'(\.{1,2}\/[^']+)'/g)]
      .filter((m) => { const target = moduleOf(join(dirname(f), m[1])); return target !== null && target !== moduleOf(f) })
      .map((m) => `${relative('.', f)} imports ${m[1]}`))
    expect(bad).toEqual([])
  })
})
