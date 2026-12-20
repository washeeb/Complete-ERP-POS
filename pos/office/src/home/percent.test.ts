import { describe, expect, it } from 'vitest'

// Every source file of the back office and the till, as text.
const sources = {
  ...import.meta.glob<string>('../**/*.{ts,tsx}', { query: '?raw', import: 'default', eager: true }),
  ...import.meta.glob<string>('../../../src/**/*.{ts,tsx}', { query: '?raw', import: 'default', eager: true }),
}

describe('a percentage stays on one line (owner 2026-12-20: the % dropped under its number)', () => {
  it('is written with percent() or a no-break space, never "{n} %"', () => {
    const bad = Object.entries(sources).filter(([f]) => !f.includes('.test.')).flatMap(([f, text]) => text.split('\n')
      .flatMap((line, i) => (/\} %(?![\w(])/.test(line) ? [`${f}:${i + 1} ${line.trim().slice(0, 120)}`] : [])))
    expect(Object.keys(sources).length).toBeGreaterThan(200)
    expect(bad).toEqual([])
  })
})
