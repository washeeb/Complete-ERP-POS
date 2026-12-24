import { Button, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, Text, tokens } from '@fluentui/react-components'
import { DeleteRegular, MoneyRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type EmployeeForm, type SalaryRow } from '../api'
import { Ask } from '../form/Ask'
import { TextField } from '../form/Fields'
import { money } from '../home/format'
import { Panel, ToneBadge, useProcStyles } from './ProcurementParts'

const WHEN = { now: ['success', 'Now'], later: ['informative', 'Planned'], past: ['subtle', 'Earlier'] } as const

/**
 * Basic salary of someone already here: what they earn now, each change with the month it started, and a new one from a
 * month not paid yet. Saved by itself, apart from the rest of the page.
 */
export function SalaryPanel({ form, onForm }: { form: EmployeeForm; onForm: (f: EmployeeForm) => void }) {
  const s = useProcStyles()
  const [next, setNext] = useState<{ amount: string; from: string; reason: string } | null>(null)
  const [gone, setGone] = useState<SalaryRow | null>(null)
  const m = (x: number) => money(x, form.currency, form.exponent)
  return (
    <Panel title="Basic salary (per month)" about="A change holds from the month it starts. Months already paid keep the salary they were paid with."
      actions={<Button size="small" icon={<MoneyRegular />} onClick={() => setNext({ amount: '', from: form.salary_from, reason: '' })}>Change salary</Button>}>
      <Table size="small" aria-label="Salary history" style={{ minWidth: 520 }}>
        <TableHeader><TableRow><TableHeaderCell>From</TableHeaderCell><TableHeaderCell>Salary</TableHeaderCell><TableHeaderCell>Status</TableHeaderCell><TableHeaderCell>Reason</TableHeaderCell><TableHeaderCell style={{ width: 48 }} /></TableRow></TableHeader>
        <TableBody>
          {form.salaries.map((r) => (
            <TableRow key={r.id}>
              <TableCell>{r.from}</TableCell>
              <TableCell style={r.when === 'now' ? { fontWeight: tokens.fontWeightSemibold } : undefined}>{m(r.amount)}</TableCell>
              <TableCell><ToneBadge tone={WHEN[r.when][0]} label={WHEN[r.when][1]} /></TableCell>
              <TableCell>{r.reason ?? '—'}{r.by && <Text size={200} block className={s.muted}>{r.by}</Text>}</TableCell>
              <TableCell>{r.can_remove && <Button size="small" appearance="subtle" icon={<DeleteRegular />} aria-label={`Remove the change from ${r.from}`} onClick={() => setGone(r)} />}</TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
      {next && (
        <Ask title="Change salary" go="Save" ready={next.amount !== '' && Number(next.amount) >= 0 && next.from >= form.salary_from} onClose={() => setNext(null)}
          run={() => api.setSalary(form.id!, next).then((x) => { onForm(x.form); setNext(null) })}>
          <div className={s.one}>
            <TextField label="New basic salary a month" required type="number" min={0} step="any" prefix={form.currency} value={next.amount} onChange={(x) => setNext({ ...next, amount: x })} />
            <TextField label="First month" required type="month" value={next.from} onChange={(x) => setNext({ ...next, from: x })} hint="It holds for the whole month, and until the next change." />
            <TextField label="Reason" maxLength={255} value={next.reason} onChange={(x) => setNext({ ...next, reason: x })} placeholder="e.g. Yearly review" />
          </div>
        </Ask>
      )}
      {gone && (
        <Ask title="Remove this change?" go="Remove" ready onClose={() => setGone(null)} run={() => api.removeSalary(form.id!, gone.id).then((x) => { onForm(x.form); setGone(null) })}>
          <Text>{`The salary of ${m(gone.amount)} from ${gone.from} will not start; the one before it carries on.`}</Text>
        </Ask>
      )}
    </Panel>
  )
}
