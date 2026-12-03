/**
 * The top bar's calculator (as the classic back office's): + − × ÷, brackets and percent (200 + 10% = 220), without eval.
 * null for an empty sum; an Error with plain words when the sum cannot be worked out.
 */
export function calculate(input: string): number | null {
  const s = input.replace(/×/g, '*').replace(/÷/g, '/').replace(/−/g, '-').replace(/,/g, '').replace(/\s+/g, '')
  let i = 0
  const fail = (): never => { throw new Error('Check the sum') }
  const num = (): number => {
    const m = /^\d*\.?\d+|^\d+\./.exec(s.slice(i))
    if (!m) return fail()
    i += m[0].length
    return Number(m[0])
  }
  const factor = (): number => {
    if (s[i] === '-') { i++; return -factor() }
    if (s[i] === '+') { i++; return factor() }
    let v: number
    if (s[i] === '(') {
      i++
      v = expr()
      if (s[i] !== ')') fail()
      i++
    } else v = num()
    while (s[i] === '%') { i++; v = v / 100 }
    return v
  }
  const term = (): number => {
    let v = factor()
    while (s[i] === '*' || s[i] === '/') {
      const op = s[i++]
      const r = factor()
      if (op === '/' && r === 0) throw new Error('Cannot divide by zero')
      v = op === '*' ? v * r : v / r
    }
    return v
  }
  const expr = (): number => {
    let v = term()
    while (s[i] === '+' || s[i] === '-') {
      const op = s[i++]
      const start = i
      let r = term()
      if (s[i - 1] === '%' && !s.slice(start, i).includes('(')) r = v * r // 200 + 10% = 220
      v = op === '+' ? v + r : v - r
    }
    return v
  }
  if (s === '') return null
  const v = expr()
  if (i !== s.length || !Number.isFinite(v)) fail()
  return Math.round(v * 1e10) / 1e10
}
