import { Link, makeStyles, mergeClasses, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, Text, tokens } from '@fluentui/react-components'
import type { FrCell, FrTable } from '../api'
import { keepMoneyTogether } from '../home/format'

const useStyles = makeStyles({
  panel: { backgroundColor: tokens.colorNeutralBackground1, borderRadius: tokens.borderRadiusXLarge, border: `1px solid ${tokens.colorNeutralStroke2}`,
    boxShadow: tokens.shadow4, padding: '14px 16px', overflowX: 'auto', marginBottom: '12px' },
  // On a phone the columns take the width their words need, so the figures show beside the names; only a table too wide even then scrolls.
  table: { '@media (max-width: 760px)': { tableLayout: 'auto', minWidth: '0' } },
  wide: { '@media (min-width: 761px)': { minWidth: '560px' } },
  end: { textAlign: 'right', fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap', '& .fui-Text': { textAlign: 'inherit' } },
  head: { fontWeight: tokens.fontWeightBold, paddingTop: '12px' },
  sub: { fontWeight: tokens.fontWeightSemibold },
  total: { fontWeight: tokens.fontWeightBold, borderTop: `2px solid ${tokens.colorNeutralForeground1}` },
  muted: { color: tokens.colorNeutralForeground3 },
  caption: { display: 'block' },
  hint: { display: 'block', marginBottom: '6px' },
  click: { cursor: 'pointer', ':hover': { backgroundColor: tokens.colorNeutralBackground1Hover } },
  open: { textAlign: 'start' },
  track: { width: '160px', maxWidth: '30vw' },
  bar: { height: '10px', borderRadius: '4px', backgroundColor: 'var(--zx-bad)' },
  plain: { backgroundColor: tokens.colorBrandBackground },
})

const END = { style: { justifyContent: 'flex-end' } }
export const TONE = { good: 'var(--zx-good)', bad: 'var(--zx-bad)' } as const

/**
 * A report's table as the server wrote it (financial reports, Insights): columns (numbers to the right), rows of
 * ready-written cells — a cell may open another report or page (onOpen) or be shown good/bad — heading, subtotal and
 * total rows, and a total line. The export writes the same cells. A row with more behind it (drill) opens with a click
 * anywhere on it, or from the keyboard on its first cell.
 */
export function ReportTable({ table: t, caption, empty, onOpen, onDrill }: {
  table: FrTable; caption: boolean; empty?: string; onOpen: (to: string) => void; onDrill?: (drill: Record<string, string>) => void
}) {
  const s = useStyles()
  const cell = (c: FrCell) => {
    if (c === null || typeof c === 'string') return keepMoneyTogether(c ?? '')
    if (c.bar !== undefined) return <div className={s.track} role="img" aria-label={`${c.bar}% of the largest`}><div className={mergeClasses(s.bar, c.plain && s.plain)} style={{ width: `${Math.max(2, c.bar)}%` }} /></div>
    const words = keepMoneyTogether(c.t)
    const text = c.strong ? <Text weight="semibold">{words}</Text> : words
    if (c.to) return <Link onClick={(e) => { e.stopPropagation(); onOpen(c.to!) }} style={c.tone ? { color: TONE[c.tone] } : undefined}>{text}</Link>
    return c.tone ? <span style={{ color: TONE[c.tone], fontWeight: c.tone === 'bad' ? 600 : undefined }}>{text}</span> : text
  }
  return (
    <section className={s.panel} aria-label={t.title}>
      {caption && <Text weight="semibold" size={400} className={s.caption}>{t.title}</Text>}
      {t.hint && <Text size={200} className={`${s.muted} ${s.hint}`}>{t.hint}</Text>}
      <Table size="small" aria-label={t.title} className={mergeClasses(s.table, t.columns.length > 2 && s.wide)}>
        <TableHeader><TableRow>{t.columns.map((c, j) => <TableHeaderCell key={j} className={c.end ? s.end : undefined} button={c.end ? END : undefined}>{c.label}</TableHeaderCell>)}</TableRow></TableHeader>
        <TableBody>
          {t.rows.length === 0 && <TableRow><TableCell colSpan={t.columns.length}><Text className={s.muted}>{t.empty ?? empty ?? 'Nothing to show.'}</Text></TableCell></TableRow>}
          {t.rows.map((row, j) => {
            const open = row.drill && onDrill ? () => onDrill(row.drill!) : undefined
            return (
              <TableRow key={j} className={open ? s.click : undefined} onClick={open}>
                {row.cells.map((c, k) => (
                  <TableCell key={k} className={[t.columns[k]?.end ? s.end : '', row.kind ? s[row.kind] : ''].join(' ')}>
                    {open && k === 0 && !(c !== null && typeof c === 'object' && c.to) ? <Link as="button" className={s.open} onClick={(e) => { e.stopPropagation(); open() }}>{cell(c) || '—'}</Link> : cell(c)}
                  </TableCell>
                ))}
              </TableRow>
            )
          })}
          {t.foot.length > 0 && <TableRow>{t.foot.map((c, k) => <TableCell key={k} className={[t.columns[k]?.end ? s.end : '', s.total].join(' ')}>{cell(c)}</TableCell>)}</TableRow>}
        </TableBody>
      </Table>
    </section>
  )
}
