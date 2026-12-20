import { makeStyles, mergeClasses, Text, ToggleButton, tokens } from '@fluentui/react-components'
import type { ReactNode } from 'react'
import { keepMoneyTogether } from '../home/format'

const useStyles = makeStyles({
  // A column, so a form's save bar can sit at the foot of the window even when the form is short (SaveBar: marginTop auto).
  page: { flex: '1 1 auto', overflowY: 'auto', display: 'flex', flexDirection: 'column', '& > *': { flexShrink: 0 }, '& > .fui-Button': { alignSelf: 'flex-start' }, /* a back link stays its own size, on the left */ padding: '16px 20px 32px', '--zx-pad-t': '16px', '--zx-pad-x': '20px', '--zx-pad-b': '32px',
    '@media (max-width: 760px)': { padding: '12px 10px 24px', '--zx-pad-t': '12px', '--zx-pad-x': '10px', '--zx-pad-b': '24px' } },
  head: { display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: '12px', flexWrap: 'wrap', marginBottom: '12px' },
  title: { fontSize: '22px', fontWeight: tokens.fontWeightSemibold, margin: 0 },
  muted: { color: tokens.colorNeutralForeground3 },
  seg: { display: 'flex', gap: '2px', flexWrap: 'wrap' },
  cards: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(min(210px, 100%), 1fr))', gap: '10px', marginBottom: '12px' },
  card: { padding: '12px 14px', borderRadius: tokens.borderRadiusLarge, backgroundColor: tokens.colorNeutralBackground1, border: `1px solid ${tokens.colorNeutralStroke2}` },
  opens: { display: 'flex', flexDirection: 'column', alignItems: 'stretch', justifyContent: 'flex-start', font: 'inherit', color: 'inherit', textAlign: 'start', cursor: 'pointer', ':hover': { boxShadow: tokens.shadow8 }, ':focus-visible': { outline: `2px solid ${tokens.colorStrokeFocus2}` } },
  big: { display: 'block', fontSize: '20px', fontWeight: tokens.fontWeightBold, fontVariantNumeric: 'tabular-nums', overflowWrap: 'anywhere' },
})

export function usePageStyles() {
  return useStyles()
}

/** A page's heading and its one-line explanation. */
export function PageHead({ title, hint }: { title: string; hint: string }) {
  const s = useStyles()
  return (
    <div className={s.head}>
      <div>
        <h1 className={s.title}>{title}</h1>
        <Text className={s.muted}>{hint}</Text>
      </div>
    </div>
  )
}

export const PERIODS: [string, string][] = [['today', 'Today'], ['7', '7 days'], ['30', '30 days'], ['90', '90 days'], ['', 'All']]

/** Today, 7, 30 or 90 days, or All. */
export function PeriodButtons({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  const s = useStyles()
  return (
    <div className={s.seg} role="group" aria-label="When">
      {PERIODS.map(([k, l]) => <ToggleButton key={k || 'all'} size="small" checked={value === k} onClick={() => onChange(k)}>{l}</ToggleButton>)}
    </div>
  )
}

/** Figures for what the list shows (how many, the total…). */
export function Cards({ items }: { items: { label: string; value: ReactNode; tone?: string; onOpen?: () => void }[] }) {
  const s = useStyles()
  return (
    <div className={s.cards}>
      {items.map((i) => {
        const inside = (
          <>
            <Text size={200} className={s.muted}>{i.label}</Text>
            <span className={s.big} style={i.tone ? { color: i.tone } : undefined}>{typeof i.value === 'string' ? keepMoneyTogether(i.value) : i.value}</span>
          </>
        )
        // A figure with more behind it is a button (list/DetailsPanel).
        return i.onOpen ? <button key={i.label} type="button" className={mergeClasses(s.card, s.opens)} title="See what is behind this figure" onClick={i.onOpen}>{inside}</button>
          : <div key={i.label} className={s.card}>{inside}</div>
      })}
    </div>
  )
}

export const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—')

/** Over is amber, short is red, balanced is green: the colour carries meaning, never on its own (the sign and amount stay). */
export const overShortColour = (v: number | null) => (v === null ? undefined : v < 0 ? 'var(--zx-bad)' : v > 0 ? 'var(--zx-warn)' : 'var(--zx-good)')
