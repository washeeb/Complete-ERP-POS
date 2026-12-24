import { Button, Link, MessageBar, MessageBarBody, Spinner, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, Text } from '@fluentui/react-components'
import { AddRegular } from '@fluentui/react-icons'
import { useCallback, useEffect, useState } from 'react'
import { api, type LeaveRow, type MyHrData } from '../api'
import { Ask } from '../form/Ask'
import { TextField } from '../form/Fields'
import { money } from '../home/format'
import { Cards, PageHead, usePageStyles } from '../list/ListParts'
import { LeaveAsk } from './LeavePage'
import { day, END, Panel, ToneBadge, useProcStyles } from './ProcurementParts'

/**
 * People → My leave & payslips (part 21): your shifts for two weeks and this month's hours, your leave left this year by type, your requests (cancel one not started
 * yet), Request leave, and your payslips once the payroll is approved.
 */
export function MyHrPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [d, setD] = useState<MyHrData | null>(null)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [asking, setAsking] = useState(false)
  const [cancel, setCancel] = useState<LeaveRow | null>(null)
  const [pw, setPw] = useState<{ password: string; again: string } | null>(null)
  const load = useCallback(() => { api.myHr().then(setD).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))) }, [])
  useEffect(load, [load])

  if (error && !d) return <div className={page.page}><MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar></div>
  if (!d) return <div className={page.page}><Spinner label="Opening your leave and payslips…" /></div>
  const finish = (m: string) => { setAsking(false); setCancel(null); setPw(null); setDone(m); load() }
  return (
    <div className={page.page}>
      <PageHead title="My leave & payslips" hint={`${d.name}: your shifts, leave and payslips.`} />
      <div className={s.bar}><span className={s.grow} /><Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setAsking(true) }}>Request leave</Button></div>
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {d.shifts.length > 0 && (
        <Panel title="My shifts, next two weeks">
          <Table size="small" aria-label="My shifts">
            <TableBody>
              {d.shifts.map((x) => (
                <TableRow key={x.date}><TableCell style={{ width: 140 }}>{new Date(`${x.date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}</TableCell>
                  <TableCell>{x.off ? <Text className={s.muted}>{x.text}</Text> : x.text}{x.holiday && <Text size={200} className={s.muted}> · {x.holiday}</Text>}</TableCell></TableRow>
              ))}
            </TableBody>
          </Table>
        </Panel>
      )}
      {d.hours && (d.hours.days > 0 || d.hours.missing.length > 0 || d.hours.late) && (
        <Panel title={`My hours in ${d.hours.month}`}>
          <Cards items={[{ label: 'Hours worked', value: d.hours.worked }, { label: 'Days', value: d.hours.days }, ...(d.hours.overtime_paid ? [{ label: 'Overtime approved', value: `${d.hours.approved} of ${d.hours.overtime}` }] : []),
            ...(d.hours.late ? [{ label: 'Late', value: d.hours.late }] : [])]} />
          {d.hours.missing.length > 0 && <Text style={{ color: 'var(--zx-bad)' }}>A clock-in or clock-out is missing around {d.hours.missing.join(', ')}. Tell your manager, so the hours count.</Text>}
        </Panel>
      )}
      <Panel title="Leave left this year">
        <Cards items={d.balances.map((b) => ({ label: `${b.name} (${b.allowance === null ? 'as needed' : `of ${b.allowance} days`})`, value: b.left === null ? '—' : b.left }))} />
      </Panel>
      <Panel title="My leave requests">
        <Table size="small" aria-label="My leave requests" style={{ minWidth: 560 }}>
          <TableHeader><TableRow><TableHeaderCell>Type</TableHeaderCell><TableHeaderCell>From</TableHeaderCell><TableHeaderCell>To</TableHeaderCell>
            <TableHeaderCell button={END}>Days</TableHeaderCell><TableHeaderCell>Status</TableHeaderCell><TableHeaderCell /></TableRow></TableHeader>
          <TableBody>
            {d.requests.length === 0 && <TableRow><TableCell colSpan={6}><Text className={s.muted}>No leave requested yet.</Text></TableCell></TableRow>}
            {d.requests.map((r) => (
              <TableRow key={r.id}><TableCell>{r.type}</TableCell><TableCell>{day(r.starts_on)}</TableCell><TableCell>{day(r.ends_on)}</TableCell><TableCell className={s.end}>{r.days}</TableCell>
                <TableCell><ToneBadge tone={r.tone} label={r.status_label} />{r.note && <Text size={200} className={s.muted}> — {r.note}</Text>}</TableCell>
                <TableCell>{r.can_cancel && <Button size="small" appearance="subtle" onClick={() => setCancel(r)}>Cancel</Button>}</TableCell></TableRow>
            ))}
          </TableBody>
        </Table>
      </Panel>
      <Panel title="My payslips">
        <Table size="small" aria-label="My payslips">
          <TableBody>
            {d.payslips.length === 0 && <TableRow><TableCell><Text className={s.muted}>No payslips yet.</Text></TableCell></TableRow>}
            {d.payslips.map((p) => (
              <TableRow key={p.id}><TableCell>{p.month}</TableCell><TableCell className={s.end}>{money(p.net, d.currency, d.exponent)}</TableCell>
                <TableCell><Link href={p.open} target="_blank" rel="noopener">Open payslip</Link></TableCell></TableRow>
            ))}
          </TableBody>
        </Table>
        <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 8, marginTop: 12 }}>
          <Text className={s.muted}>{d.payslip_password.set ? `Payslips e-mailed to you open with the payslip password you set${d.payslip_password.set_on ? ` on ${d.payslip_password.set_on}` : ''}.`
            : d.payslip_password.birth ? 'Payslips e-mailed to you open with your date of birth (DDMMYYYY) until you set your own payslip password.'
              : 'Set a payslip password so HR can e-mail your payslips (locked with it).'}</Text>
          <Button size="small" onClick={() => setPw({ password: '', again: '' })}>{d.payslip_password.set ? 'Change payslip password' : 'Set payslip password'}</Button>
        </div>
      </Panel>
      {pw && (
        <Ask title="Payslip password" go="Save" ready={pw.password.length >= 6 && pw.password === pw.again} onClose={() => setPw(null)}
          run={() => api.myPayslipPassword(pw.password, pw.again).then((x) => finish(x.message))}>
          <div className={s.one}>
            <Text>Payslips e-mailed to you are locked: only this password opens them. It is not your sign-in password, and HR never sees it. Keep it somewhere safe.</Text>
            <TextField label="New payslip password" hint="At least 6 characters" required type="password" autoComplete="new-password" maxLength={64} value={pw.password} onChange={(x) => setPw({ ...pw, password: x })} />
            <TextField label="Type it again" required type="password" autoComplete="new-password" maxLength={64} value={pw.again} onChange={(x) => setPw({ ...pw, again: x })} />
          </div>
        </Ask>
      )}
      {asking && <LeaveAsk mine onClose={() => setAsking(false)} onDone={finish} />}
      {cancel && (
        <Ask title="Cancel this leave?" go="Cancel the leave" ready onClose={() => setCancel(null)} run={() => api.leaveAction(cancel.id, 'cancel', { mine: true }).then((x) => finish(x.message))}>
          <Text>{cancel.type}, {day(cancel.starts_on)} to {day(cancel.ends_on)}.</Text>
        </Ask>
      )}
    </div>
  )
}
