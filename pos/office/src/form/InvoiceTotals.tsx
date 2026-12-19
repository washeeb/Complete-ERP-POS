import { Button, Field, makeStyles, MessageBar, MessageBarActions, MessageBarBody, Radio, RadioGroup, Text, tokens } from '@fluentui/react-components'
import { useEffect, useState } from 'react'
import type { CorrectForm, CorrectionRow, CorrectValues, InvoiceTotalsValues, Option, WorkedOut } from '../api'
import { money } from '../home/format'
import { Ask } from './Ask'
import { TextField, useFieldStyles } from './Fields'

const useStyles = makeStyles({
  muted: { color: tokens.colorNeutralForeground3 },
  sums: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(130px, 1fr))', gap: '8px 16px', marginTop: '14px', padding: '12px 14px',
    borderRadius: tokens.borderRadiusLarge, backgroundColor: tokens.colorNeutralBackground2, border: `1px solid ${tokens.colorNeutralStroke2}` },
  sum: { display: 'block', fontVariantNumeric: 'tabular-nums', fontWeight: tokens.fontWeightSemibold },
  bar: { marginTop: '10px' },
  line: { display: 'grid', gridTemplateColumns: 'minmax(0, 2fr) repeat(2, minmax(0, 1fr))', gap: '6px 10px', alignItems: 'end', padding: '8px 0',
    borderBottom: `1px solid ${tokens.colorNeutralStroke2}`, '@media (max-width: 600px)': { gridTemplateColumns: 'repeat(2, minmax(0, 1fr))' } },
  what: { alignSelf: 'center', '@media (max-width: 600px)': { gridColumn: '1 / -1' } },
  fix: { padding: '10px 0', borderBottom: `1px solid ${tokens.colorNeutralStroke2}`, ':last-child': { borderBottom: 'none' } },
  change: { display: 'grid', gridTemplateColumns: 'minmax(120px, 1fr) minmax(0, 2fr)', gap: '2px 12px', marginTop: '6px', fontSize: tokens.fontSizeBase200 },
})

const MODE_ABOUT: Record<string, string> = {
  none: 'The total is just the lines (less any discount). A heading that says “excl. VAT” or “incl. VAT” does not change that.',
  added: 'The prices are before VAT, and the invoice adds VAT and levies at the bottom.',
  included: 'The invoice shows how much of its total is VAT and levies, already inside the prices.',
}

/**
 * The invoice worked out as it is typed: asks a moment after the last change and drops answers that come back late.
 * `ask` sends what `key` (the values as text) describes.
 */
export function useWorkedOut(key: string, ask: () => Promise<WorkedOut>): { work: WorkedOut | null; problem: string } {
  const [work, setWork] = useState<WorkedOut | null>(null)
  const [problem, setProblem] = useState('')
  useEffect(() => {
    let live = true
    const t = setTimeout(() => {
      ask().then((w) => { if (live) { setWork(w); setProblem('') } }).catch((e: unknown) => { if (live) { setWork(null); setProblem(e instanceof Error ? e.message : String(e)) } })
    }, 350)
    return () => { live = false; clearTimeout(t) }
  }, [key]) // eslint-disable-line react-hooks/exhaustive-deps
  return { work, problem }
}

/** How the invoice shows VAT, its discount and delivery, and the figures printed at the bottom, with the answer beneath. */
export function InvoiceTotalsFields({ value: v, onChange, modes, currency, work, problem, below }: {
  value: InvoiceTotalsValues; onChange: (patch: Partial<InvoiceTotalsValues>) => void; modes: Option[]; currency: string; work: WorkedOut | null; problem: string
  /** What to do when the figures do not agree with the paper. */
  below: string
}) {
  const s = useStyles()
  const f = useFieldStyles()
  const m = (n: number) => money(n, currency, work?.exponent ?? 2)
  const t = work?.totals ?? null
  return (
    <>
      <Field label="VAT on this invoice" required>
        <RadioGroup value={v.tax_mode} onChange={(_, d) => onChange({ tax_mode: d.value })}>
          {modes.map((o) => <Radio key={o.id} value={o.id} label={<>{o.label} <Text size={200} className={s.muted}>— {MODE_ABOUT[o.id]}</Text></>} />)}
        </RadioGroup>
      </Field>
      <div className={f.grid} style={{ marginTop: 10 }}>
        <TextField label="Discount on the whole invoice" maxLength={20} placeholder="50.00 or 5%" value={v.discount} onChange={(x) => onChange({ discount: x })}
          hint="An amount, or a percentage with %. It lowers the cost of every product." />
        <TextField label="Delivery and other charges" type="number" min={0} step="any" prefix={currency} value={v.charges} onChange={(x) => onChange({ charges: x })}
          hint="Only if they are on this invoice. Shared over the products." />
        <TextField label="VAT and levies as printed" type="number" min={0} step="any" prefix={currency} required={v.tax_mode === 'included'} value={v.printed_tax}
          onChange={(x) => onChange({ printed_tax: x })} hint="Leave empty if the invoice shows no VAT amount." />
        <TextField label="Invoice total as printed" type="number" min={0} step="any" prefix={currency} required value={v.printed_total} onChange={(x) => onChange({ printed_total: x })}
          hint="The last figure: what the supplier asks for." />
      </div>
      {problem && <MessageBar intent="warning" className={s.bar}><MessageBarBody>{problem}</MessageBarBody></MessageBar>}
      {work?.suggestion && (
        <MessageBar intent="info" className={s.bar} layout="multiline">
          <MessageBarBody><strong>This looks like “{work.suggestion.label}”.</strong> {work.suggestion.why}</MessageBarBody>
          <MessageBarActions><Button size="small" onClick={() => onChange({ tax_mode: work.suggestion!.mode })}>Use it</Button></MessageBarActions>
        </MessageBar>
      )}
      {t && (
        <div className={s.sums} role="group" aria-label="What it comes to">
          <Sum label="Lines" value={m(t.subtotal)} />
          {t.discount > 0 && <Sum label="Discount" value={`− ${m(t.discount)}`} />}
          {t.charges > 0 && <Sum label="Delivery and charges" value={m(t.charges)} />}
          <Sum label="Before tax" value={m(t.net)} />
          <Sum label="VAT and levies" value={m(t.tax)} />
          <Sum label="Total" value={m(t.total)} tone={work!.problems.length ? 'var(--zx-warn)' : undefined} />
        </div>
      )}
      {work && work.problems.length > 0 && (
        <MessageBar intent="warning" className={s.bar} layout="multiline"><MessageBarBody>{work.problems.map((p) => <Text block key={p}>{p}</Text>)}<Text block>{below}</Text></MessageBarBody></MessageBar>
      )}
      {t && work!.problems.length === 0 && (work!.missing
        ? <Text block size={200} className={s.muted} style={{ marginTop: 8 }}>{work!.missing}</Text>
        : <MessageBar intent="success" className={s.bar}><MessageBarBody>Agrees with the invoice.</MessageBarBody></MessageBar>)}
    </>
  )
}

function Sum({ label, value, tone }: { label: string; value: string; tone?: string }) {
  const s = useStyles()
  return <div><Text size={200} className={s.muted}>{label}</Text><span className={s.sum} style={tone ? { color: tone } : undefined}>{value}</span></div>
}

/**
 * Correct a posted purchase or bill: VAT, discount, prices and what was paid. The original stays as it is; the
 * difference is posted to the bill, the payment, the VAT and the cost of the goods.
 */
export function CorrectPurchase({ number, form, currency, workOut, save, onClose }: {
  number: string; form: CorrectForm; currency: string; workOut: (v: CorrectValues) => Promise<WorkedOut>; save: (v: CorrectValues) => Promise<unknown>; onClose: () => void
}) {
  const s = useStyles()
  const f = useFieldStyles()
  const [v, setV] = useState(form.values)
  // "Paid" follows the printed total until it is typed: the usual mistake is in both.
  const [paidTyped, setPaidTyped] = useState(false)
  const figures = JSON.stringify({ ...v, reason: '', paid: '' })
  const { work, problem } = useWorkedOut(figures, () => workOut(v))
  const line = (id: string, patch: Partial<CorrectValues['lines'][string]>) => setV({ ...v, lines: { ...v.lines, [id]: { ...v.lines[id], ...patch } } })
  return (
    <Ask title={`Correct ${number}`} go="Post the correction" width={860} onClose={onClose} run={() => save(v)}
      ready={!!v.tax_mode && v.printed_total !== '' && v.reason.trim().length >= 3 && !problem && !work?.missing}>
      <Text block style={{ marginBottom: 12 }}>
        Change what was entered wrongly. {number} itself stays as it is: the difference is posted to the supplier’s account{form.paid ? ', the payment' : ''}, VAT and the cost of the goods.
        To send goods back, use a return to the supplier.
      </Text>
      <InvoiceTotalsFields value={v} modes={form.modes} currency={currency} work={work} problem={problem}
        below="If the paper itself is wrong, someone who did not enter it may still correct it like this; the reason below is kept."
        onChange={(patch) => setV({ ...v, ...patch, ...(form.paid && !paidTyped && patch.printed_total !== undefined ? { paid: patch.printed_total } : {}) })} />
      <div style={{ marginTop: 14 }}>
        {form.lines.map((l) => (
          <div key={l.id} className={s.line} role="group" aria-label={l.what}>
            <Text className={s.what}>{l.what}<Text block size={200} className={s.muted}>{l.qty}{l.free ? `, ${l.free} of them free` : ''}</Text></Text>
            <TextField label="Unit price" type="number" min={0} step="any" prefix={currency} value={v.lines[l.id]?.price ?? ''} onChange={(x) => line(l.id, { price: x })} />
            <TextField label="Discount" maxLength={20} placeholder="5% or 10.00" value={v.lines[l.id]?.discount ?? ''} onChange={(x) => line(l.id, { discount: x })} />
          </div>
        ))}
      </div>
      <div className={f.grid} style={{ marginTop: 14 }}>
        {form.paid && <TextField label="What was really paid" type="number" min={0} step="any" prefix={currency} required value={v.paid}
          onChange={(x) => { setPaidTyped(true); setV({ ...v, paid: x }) }} hint="What left your account, MoMo or till. Check the payment message." />}
        <TextField label="What was wrong" required maxLength={255} className={f.span2} value={v.reason} onChange={(x) => setV({ ...v, reason: x })} hint="Kept with the correction." />
      </div>
    </Ask>
  )
}

const day = (d: string) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })

/** What was put right after posting: who, why, and each figure before and after. */
export function Corrections({ rows }: { rows: CorrectionRow[] }) {
  const s = useStyles()
  return (
    <>
      {rows.map((c) => (
        <div key={c.id} className={s.fix}>
          <Text weight="semibold">{c.reason}</Text>
          <Text block size={200} className={s.muted}>{[day(c.on), c.by, c.bill && `bill ${c.bill}`, c.payment && `payment ${c.payment}`].filter(Boolean).join(' · ')}</Text>
          <div className={s.change}>
            {c.changes.map((x) => [<span key={`${x.label}-l`} className={s.muted}>{x.label}</span>, <span key={`${x.label}-v`}>{x.from} → <strong>{x.to}</strong></span>])}
          </div>
        </div>
      ))}
    </>
  )
}
