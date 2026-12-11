import { describe, expect, it } from 'vitest'
import { count, list, pluralOf, word } from './words'

describe('counted words', () => {
  it('says 1 line, 3 lines and never line(s)', () => {
    expect(count(1, 'line')).toBe('1 line')
    expect(count(3, 'line')).toBe('3 lines')
    expect(count(0, 'sale')).toBe('0 sales')
    expect(count(-1, 'unit')).toBe('-1 unit')
    expect(count(1240, 'row')).toBe(`${(1240).toLocaleString()} rows`)
    expect(count('1.5', 'hour')).toBe('1.5 hours')
    expect(count('1', 'hour')).toBe('1 hour')
  })
  it('knows the usual English plurals', () => {
    expect(pluralOf('batch')).toBe('batches')
    expect(pluralOf('person')).toBe('people')
    expect(pluralOf('entry')).toBe('entries')
    expect(pluralOf('day')).toBe('days')
    expect(pluralOf('stock request')).toBe('stock requests')
    expect(count(2, 'size and colour pair')).toBe('2 size and colour pairs')
  })
  it('agrees the verb and lists names', () => {
    expect(word(1, 'is', 'are')).toBe('is')
    expect(word(4, 'has', 'have')).toBe('have')
    expect(list(['A'])).toBe('A')
    expect(list(['A', 'B', 'C'])).toBe('A, B and C')
    expect(list(['A', 'B', 'C', 'D', 'E'])).toBe('A, B, C and 2 more')
  })
})

describe('no "(s)" in what people read', () => {
  it('the till and back-office source has no word(s) left', async () => {
    const { readdirSync, readFileSync, statSync } = await import('node:fs')
    const { join } = await import('node:path')
    const bad: string[] = []
    const walk = (dir: string) => {
      for (const f of readdirSync(dir)) {
        const p = join(dir, f)
        if (statSync(p).isDirectory()) { if (f !== 'node_modules') walk(p); continue }
        if (!/\.tsx?$/.test(f) || /\.test\.tsx?$/.test(f)) continue
        readFileSync(p, 'utf8').split('\n').forEach((line, i) => {
          if (/^\s*(\/\/|\*|\/\*)/.test(line)) return
          // a word written "word(s)" in text: a lower-case word then (s) and a space or punctuation (calls such as setSrc(s) or btoa(s) are code)
          if (/(^|[\s>'"`{])[a-z]{3,}\((s|es|ies)\)( [a-z]|[.,:;!?'"`<])/.test(line)) bad.push(`${p}:${i + 1}`)
        })
      }
    }
    walk(join(__dirname))
    walk(join(__dirname, '..', 'office', 'src'))
    expect(bad).toEqual([])
  })
})
