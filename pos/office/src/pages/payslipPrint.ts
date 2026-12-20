import { type Params, serialize } from '../list/query'

export type Paper = { paper: string; turn: string }

export const PAPERS: [string, string, string][] = [
  ['a4', 'A4, one person a page', 'The full-size payslip.'],
  ['a5', 'A5, one person a page', 'Half the size, on A5 paper.'],
  ['two', 'A4, two people a page', 'Cut along the dotted line. Saves paper.'],
]

export const TURNS: [string, string][] = [['auto', 'Automatic (suits what is on the payslip)'], ['portrait', 'Portrait (upright)'], ['landscape', 'Landscape (sideways)']]

/** An address holds about this many ticked people; more are printed with the filters. */
export const MOST_TICKED = 150

/** The address of a printout or download: the list's filters and order, only the people ticked (if any), and the paper. */
export function printUrl(base: string, params: Params, ids: string[], paper: Paper | null = null): string {
  const q = serialize({ ...params, ...(ids.length ? { ids } : {}), ...(paper ?? {}) })
  return q ? `${base}?${q}` : base
}

const KEY = 'zx-payslip-paper'

/** The paper this person chose last, on this computer. */
export function lastPaper(): Paper {
  try {
    const v = JSON.parse(localStorage.getItem(KEY) ?? '') as Paper
    if (PAPERS.some(([k]) => k === v.paper) && TURNS.some(([k]) => k === v.turn)) return v
  } catch { /* none yet */ }
  return { paper: 'a4', turn: 'auto' }
}

export function keepPaper(p: Paper) {
  try { localStorage.setItem(KEY, JSON.stringify(p)) } catch { /* private window: asked again next time */ }
}
