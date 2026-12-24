import { Button, makeStyles, Text } from '@fluentui/react-components'
import { AddRegular, DeleteRegular } from '@fluentui/react-icons'
import type { EmployeeForm, PayLine } from '../api'
import { Choose, TextField } from '../form/Fields'
import { navigate } from '../nav'
import { Panel, useProcStyles } from './ProcurementParts'

const useStyles = makeStyles({
  row: { display: 'grid', gridTemplateColumns: 'minmax(0, 2fr) repeat(3, minmax(0, 1fr)) auto', gap: '8px 10px', alignItems: 'start', marginBottom: '10px',
    '@media (max-width: 760px)': { gridTemplateColumns: '1fr 1fr' } },
  item: { '@media (max-width: 760px)': { gridColumn: '1 / -1' } }, // on a phone the name has the whole line
  bin: { marginTop: '26px', justifySelf: 'start' },
})

/** Every line has its item and an amount, and does not end before it starts. */
export const linesReady = (lines: PayLine[]) => lines.every((l) => l.item !== '' && Number(l.value) > 0 && (!l.from || !l.to || l.to >= l.from))

/**
 * What the employee gets beside basic, and what is taken from their pay, each month: the company's own allowances and
 * deductions, with a first and last month. A raise is a last month on the old line and a new line from the next.
 */
export function PayLines({ form, lines, onChange }: { form: EmployeeForm; lines: PayLine[]; onChange: (l: PayLine[]) => void }) {
  const s = useProcStyles()
  const own = useStyles()
  const { choices } = form.pay_items
  const put = (i: number, d: Partial<PayLine>) => onChange(lines.map((l, j) => (j === i ? { ...l, ...d } : l)))
  return (
    <Panel title="Allowances and deductions (per month)" about="Leave the months empty for something with no first or last month. To change an amount from a certain month, give the old line a last month and add a new one."
      actions={form.can_add_items && <Button size="small" onClick={() => navigate('/office/pay-items')}>Set up the types</Button>}>
      {lines.length === 0 && <Text block className={s.muted} style={{ marginBottom: 10 }}>None yet: only basic salary is paid.</Text>}
      {lines.map((l, i) => {
        const c = choices.find((x) => x.id === l.item)
        return (
          <div key={i} className={own.row}>
            <Choose className={own.item} label={c?.kind === 'deduction' ? 'Deduction' : c ? 'Allowance' : 'Allowance or deduction'} required value={l.item}
              options={choices.map((x) => ({ id: x.id, label: x.kind === 'deduction' ? `${x.label} (deduction)` : x.label }))}
              onChange={(x) => { const n = choices.find((y) => y.id === x); put(i, { item: x, value: n && n.percent === c?.percent && l.value ? l.value : n?.value ?? '' }) }} />
            <TextField label={c?.percent ? '% of basic' : 'Amount'} required type="number" min={0} max={c?.percent ? 100 : undefined} step="any" prefix={c?.percent ? '%' : form.currency} value={l.value} onChange={(x) => put(i, { value: x })} />
            <TextField label="First month" type="month" value={l.from} onChange={(x) => put(i, { from: x })} />
            <TextField label="Last month" type="month" value={l.to} onChange={(x) => put(i, { to: x })} />
            <Button className={own.bin} appearance="subtle" icon={<DeleteRegular />} aria-label={`Remove ${c?.label ?? 'this line'}`} onClick={() => onChange(lines.filter((_, j) => j !== i))} />
          </div>
        )
      })}
      <Button icon={<AddRegular />} onClick={() => onChange([...lines, { id: null, item: '', value: '', from: '', to: '' }])}>Add allowance or deduction</Button>
    </Panel>
  )
}
