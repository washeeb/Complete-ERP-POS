import type { DisplayState } from './customerDisplay'
import { formatMoney } from './money'

/**
 * The customer pole display (owner 2026-11-29): the small two-line screen (2 × 20 characters) on a pole facing the
 * customer, on the desktop till's serial port. It shows the same moments as the customer screen, in two lines:
 * the item just rung up and the total; what was paid and what is still to pay; the change and thank you.
 */
export const POLE_WIDTH = 20

/** Text on the left, amount on the right, within the width (the text is cut, never the amount). */
export function spread(left: string, right: string, width = POLE_WIDTH): string {
  const room = Math.max(0, width - right.length - 1)
  const l = left.length > room ? left.slice(0, room) : left
  return l + ' '.repeat(Math.max(1, width - l.length - right.length)) + right
}

const centre = (s: string, width = POLE_WIDTH) => {
  const t = s.slice(0, width)
  return ' '.repeat(Math.floor((width - t.length) / 2)) + t
}

/** The two lines for what the customer should see now. Amounts in plain ASCII (GHS, not ₵): the display has no ₵. */
export function poleLines(s: DisplayState, width = POLE_WIDTH): [string, string] {
  const m = (v: number) => formatMoney(v, s.currency, s.exponent).replace('GH₵', 'GHS').replace('₵', 'GHS')
  switch (s.stage) {
    case 'idle': return [centre(s.brand.name, width), centre('Welcome', width)]
    case 'sale': {
      const last = s.lines[s.lines.length - 1]
      return [last ? spread(last.name, m(last.total), width) : '', spread('TOTAL', m(s.total), width)]
    }
    case 'pay':
      return s.change > 0 ? [spread('PAID', m(s.paid), width), spread('CHANGE', m(s.change), width)]
        : [spread('TOTAL', m(s.total), width), spread('TO PAY', m(s.due), width)]
    case 'done':
      return s.change > 0 ? [spread('CHANGE', m(s.change), width), centre('Thank you!', width)] : [centre('Thank you!', width), centre(s.brand.name, width)]
  }
}
