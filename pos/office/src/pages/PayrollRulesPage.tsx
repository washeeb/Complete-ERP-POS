import { Button, MessageBar, MessageBarBody, Spinner, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, Text } from '@fluentui/react-components'
import {
  AddRegular, CheckmarkStarburstRegular, DeleteRegular,
} from '@fluentui/react-icons'
import { useCallback, useEffect, useState } from 'react'
import { api, type PayrollRules, type PayrollRuleValues } from '../api'
import { Ask } from '../form/Ask'
import { Choose, TextField, useFieldStyles } from '../form/Fields'
import { ExportMenu } from '../list/ExportMenu'
import { PageHead, usePageStyles } from '../list/ListParts'
import { navigate } from '../nav'
import { END, Panel, useProcStyles } from './ProcurementParts'
import { BackLink } from '../list/BackLink'

/**
 * Payroll → Tax and SSNIT rules (part 38), as the current page: the monthly PAYE bands, SSNIT and pension rates, Tier 3
 * relief, junior staff overtime and the standard day payroll uses. Check and confirm records the accountant who compared
 * them with the current GRA and SSNIT rules; export to Excel, CSV or PDF. Each set starts in a month and payroll uses the
 * one in force for the month it pays: a change in the law is New rules from its month, so earlier months keep theirs.
 */
export function PayrollRulesPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [d, setD] = useState<PayrollRules | null>(null)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [v, setV] = useState<PayrollRuleValues | null>(null)
  const [adding, setAdding] = useState(false)
  const [from, setFrom] = useState('')
  const [id, setId] = useState('') // the set on screen; empty = the one in force
  const load = useCallback(() => { api.payrollRules(id).then(setD).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))) }, [id])
  useEffect(load, [load])
  const p = d?.profile
  const put = (k: Exclude<keyof PayrollRuleValues, 'bands'>) => (x: string) => setV((o) => (o ? { ...o, [k]: x } : o))
  const band = (i: number, k: 'width' | 'rate', x: string) => setV((o) => (o ? { ...o, bands: o.bands.map((b, j) => (j === i ? { ...b, [k]: x } : b)) } : o))
  const ready = !!v && v.bands.length > 0 && v.bands.every((b, i) => b.rate !== '' && (i === v.bands.length - 1 || Number(b.width) > 0))
    && [v.employee, v.employer, v.tier1, v.tier3_relief, v.ot_threshold, v.ot_low, v.ot_high, v.hours, v.bonus_rate, v.bonus_limit].every((x) => x !== '') && from !== ''
  const open = (add: boolean) => { if (!p) return; setDone(''); setAdding(add); setFrom(add ? '' : p.from); setV(p.values) }
  return (
    <div className={page.page}>
      {d?.can_payroll && <BackLink onClick={() => navigate('/office/payroll')}>Payroll</BackLink>}
      <PageHead title="Tax and SSNIT rules" hint="The PAYE bands and SSNIT rates payroll uses. An accountant checks and confirms them." />
      <div className={s.bar}>
        {d && d.sets.length > 1 && (
          <div style={{ width: 340, maxWidth: '100%' }}>
            <Choose label="Rules in use from" required value={p?.id ?? ''} onChange={(x) => { setDone(''); setId(x) }}
              options={d.sets.map((x) => ({ id: x.id, label: `${x.from}${x.current ? ' (in use now)' : ''}${x.checked ? '' : ' · not checked'}` }))} />
          </div>
        )}
        <span className={s.grow} />
        {p && <ExportMenu url="/office-api/payroll-rules/export" query={`id=${p.id}`} total={p.bands.length} />}
        {d?.can_verify && p && <Button appearance="primary" icon={<CheckmarkStarburstRegular />} onClick={() => open(false)}>Check and confirm</Button>}
        {d?.can_verify && p && <Button icon={<AddRegular />} onClick={() => open(true)}>New rules</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {!d ? !error && <Spinner label="Opening the rules…" /> : !p ? <Panel title="Rules"><Text>No payroll profile is set up.</Text></Panel> : (
        <Panel title={p.name}>
          {p.verified ? <Text block className={s.muted} style={{ marginBottom: 10 }}>{p.verified}</Text>
            : <MessageBar intent="warning" style={{ marginBottom: 10 }}><MessageBarBody>NOT YET CHECKED — an accountant must confirm these against current GRA and SSNIT rules before the first real payroll.</MessageBarBody></MessageBar>}
          {p.used && <Text block className={s.muted} style={{ marginBottom: 10 }}>{`Used up to the payroll of ${p.used}, so these figures stay as they are. When the law changes, press New rules.`}</Text>}
          <Table size="small" aria-label="PAYE bands" style={{ maxWidth: 480 }}>
            <TableHeader><TableRow><TableHeaderCell>Monthly taxable income</TableHeaderCell><TableHeaderCell className={s.end} button={END}>Rate</TableHeaderCell></TableRow></TableHeader>
            <TableBody>{p.bands.map((b, i) => <TableRow key={i}><TableCell>{b.band}</TableCell><TableCell className={s.end}>{b.rate}</TableCell></TableRow>)}</TableBody>
          </Table>
          <Text block style={{ marginTop: 10 }}>{p.note}</Text>
        </Panel>
      )}

      {v && (
        <Ask title={adding ? 'New rules' : 'Check and confirm'} go={adding ? 'Save' : 'Confirm'} width={760} ready={ready} onClose={() => setV(null)}
          run={() => (adding ? api.addPayrollRules({ ...v, id: p!.id, from }).then((x) => { setV(null); setDone(x.message); setId(x.id) })
            : api.verifyPayrollRules({ ...v, id: p!.id, from }).then((x) => { setV(null); setDone(x.message); load() }))}>
          <div className={s.one}>
            <Text>{adding ? 'Copied from the rules on screen: change what the law changed. Months before the one you choose keep their rules. Saving records you as the person who checked them.'
              : 'Compare with the current GRA PAYE bands and SSNIT rates. Saving records you as the person who checked them.'}</Text>
            {(adding || (p?.own && !p.used)) && <div className={f.grid}><TextField label="First month they apply to" required type="month" value={from} onChange={setFrom} /></div>}
            <Text weight="semibold">Monthly PAYE bands (leave the last band's width empty)</Text>
            {v.bands.map((b, i) => (
              <div key={i} className={s.grid} role="group" aria-label={`Band ${i + 1}`}>
                <TextField label="Band width (GHS)" type="number" min={0.01} step="any" value={b.width} onChange={(x) => band(i, 'width', x)} />
                <TextField label="Rate %" required type="number" min={0} max={100} step="any" value={b.rate} onChange={(x) => band(i, 'rate', x)} />
                <div style={{ display: 'flex', alignItems: 'flex-end', height: '100%' }}>
                  {v.bands.length > 1 && <Button appearance="subtle" icon={<DeleteRegular />} aria-label={`Remove band ${i + 1}`} onClick={() => setV({ ...v, bands: v.bands.filter((_, j) => j !== i) })} />}
                </div>
              </div>
            ))}
            <div><Button icon={<AddRegular />} onClick={() => setV({ ...v, bands: [...v.bands, { width: '', rate: '' }] })}>Add band</Button></div>
            <Text weight="semibold">SSNIT and pensions (% of basic)</Text>
            <div className={f.grid}>
              <TextField label="Employee" required type="number" step="any" value={v.employee} onChange={put('employee')} />
              <TextField label="Employer" required type="number" step="any" value={v.employer} onChange={put('employer')} />
              <TextField label="Of which Tier 1" required type="number" step="any" value={v.tier1} onChange={put('tier1')} />
              <TextField label="Tier 3 tax relief up to" required type="number" step="any" value={v.tier3_relief} onChange={put('tier3_relief')} />
              <TextField label="Highest basic SSNIT counts (GHS a month)" hint="SSNIT's maximum insurable earnings. Empty = no limit." type="number" min={0} step="any" value={v.max_basic} onChange={put('max_basic')} />
            </div>
            <Text weight="semibold">Bonuses and 13th month (a year's total)</Text>
            <div className={f.grid}>
              <TextField label="Tax on bonus %" required type="number" min={0} max={100} step="any" value={v.bonus_rate} onChange={put('bonus_rate')} />
              <TextField label="Up to (% of annual basic)" required type="number" min={0} max={100} step="any" value={v.bonus_limit} onChange={put('bonus_limit')} hint="Above this, the bonus is taxed in the PAYE bands." />
            </div>
            <Text weight="semibold">Overtime of qualifying junior staff</Text>
            <div className={f.grid}>
              <TextField label="Lower rate up to (% of basic)" required type="number" step="any" value={v.ot_threshold} onChange={put('ot_threshold')} />
              <TextField label="Lower rate %" required type="number" step="any" value={v.ot_low} onChange={put('ot_low')} />
              <TextField label="Higher rate %" required type="number" step="any" value={v.ot_high} onChange={put('ot_high')} />
              <TextField label="Standard day (hours)" required type="number" min={1} max={24} step="1" value={v.hours} onChange={put('hours')} />
            </div>
          </div>
        </Ask>
      )}
    </div>
  )
}
