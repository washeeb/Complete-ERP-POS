/**
 * Counted words for messages people read: "1 line", "3 lines", "2 batches", "1 person" / "4 people"; never "line(s)".
 * Shared by the till and the back office (pos/office imports it too). The server has the same rules (App\Support\Words).
 */
const IRREGULAR: Record<string, string> = { person: 'people', child: 'children', batch: 'batches', box: 'boxes', match: 'matches', medicine: 'medicines' }

/** The plural of one English noun (the last word of a phrase): line → lines, batch → batches, entry → entries. */
export function pluralOf(one: string): string {
  const m = /^(.*?)(\S+)$/.exec(one)
  if (!m) return one
  const [, head, word] = m
  const lower = word.toLowerCase()
  if (IRREGULAR[lower]) return head + IRREGULAR[lower]
  if (/[^aeiou]y$/i.test(word)) return head + word.slice(0, -1) + 'ies'
  if (/(s|x|z|ch|sh)$/i.test(word)) return head + word + 'es'
  return head + word + 's'
}

/** "1 line", "1,240 lines", "1.5 hours". A figure already formatted (a string such as "1,240") is shown as given. */
export function count(n: number | string, one: string, many?: string): string {
  const v = typeof n === 'string' ? Number(n.replace(/,/g, '')) : n
  return `${typeof n === 'string' ? n : n.toLocaleString()} ${Math.abs(v) === 1 ? one : many ?? pluralOf(one)}`
}

/** The word alone, to agree with a number: word(2, 'is', 'are') → "are". */
export function word(n: number, one: string, many?: string): string {
  return Math.abs(n) === 1 ? one : many ?? pluralOf(one)
}

/** "A", "A and B", "A, B and C"; past `max`: "A, B, C and 4 more". */
export function list(items: string[], max = 3): string {
  const xs = items.filter(Boolean)
  if (xs.length > max) return `${xs.slice(0, max).join(', ')} and ${xs.length - max} more`
  return xs.length <= 1 ? xs.join('') : `${xs.slice(0, -1).join(', ')} and ${xs[xs.length - 1]}`
}
