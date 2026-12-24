import {
  Button, Dropdown, Field, Link, MessageBar, MessageBarActions, MessageBarBody, Option, Radio, RadioGroup, SearchBox, Spinner, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, Text, tokens,
} from '@fluentui/react-components'
import {
  ArrowDownloadRegular, ArrowSyncRegular, CheckmarkRegular, ClipboardTaskListLtrRegular, MailRegular, MoneyRegular, PrintRegular,
} from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type PayslipRow, type PayslipSends } from '../api'
import { Ask } from '../form/Ask'
import { Choose, TextField } from '../form/Fields'
import { money } from '../home/format'
import { BackLink } from '../list/BackLink'
import { DataTable } from '../list/DataTable'
import { ExportMenu } from '../list/ExportMenu'
import { usePageStyles } from '../list/ListParts'
import { FilterChips, type FilterField, Filters } from '../list/PeopleFilters'
import { Person, renamedNow } from '../list/Person'
import { serialize, str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { navigate } from '../nav'
import { keepPaper, lastPaper, MOST_TICKED, PAPERS, printUrl, TURNS } from './payslipPrint'
import { day, END, Fact, Panel, ToneBadge, useProcStyles } from './ProcurementParts'

/**
 * One month's payroll (part 21), as the current page: gross, PAYE, SSNIT, net, who prepared, approved and paid it, the
 * tax and SSNIT rules used (and whether an accountant checked them), and each payslip. Recalculate (a draft), Approve
 * (someone other than who prepared it; posts to the books), Record payment (bank and MoMo from one account, cash from
 * another). The payslips filter by branch, department, employment type, status and how people are paid, sort and group
 * with totals. Overtime still waiting for approval is pointed out, and each deduction for lateness or absence is
 * accepted or removed here while it is a draft. Printing, the pay sheet, the bank / MoMo list and the export take what is shown, or the people ticked.
 */
export function PayrollRunPage({ id, onTitle }: { id: string; onTitle: (t: string) => void }) {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data: r, loading, error: failed } = useList((q) => api.payrollRun(id, q), serialize(params), refresh)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [dialog, setDialog] = useState<'approve' | 'pay' | 'print' | 'send' | null>(null)
  const [sends, setSends] = useState<PayslipSends | null>(null)
  const [skipped, setSkipped] = useState<{ name: string; why: string }[]>([])
  const [pay, setPay] = useState({ bank_account_id: '', cash_account_id: '', paid_on: '' })
  const [paper, setPaper] = useState(lastPaper)
  const [busy, setBusy] = useState(false)
  const [ticked, setTicked] = useState<ReadonlySet<string>>(new Set())
  const [q, setQ] = useState(str(params, 'q'))
  const title = r ? `${r.number} · ${r.month ?? ''}` : ''
  useEffect(() => { if (title) onTitle(title) }, [title, onTitle])
  // Who was sent their payslip, once the payroll is paid.
  const paidRun = r?.status === 'paid'
  useEffect(() => {
    if (!paidRun) return
    let live = true
    api.payslipSends(id).then((x) => { if (live) setSends(x) }).catch(() => { if (live) setSends(null) })
    return () => { live = false }
  }, [id, paidRun, refresh])
  useEffect(() => {
    const t = setTimeout(() => { if (q !== str(params, 'q')) set({ q }) }, 300)
    return () => clearTimeout(t)
  }, [q]) // eslint-disable-line react-hooks/exhaustive-deps

  if (failed && !r) return <div className={page.page}><MessageBar intent="error"><MessageBarBody>{failed}</MessageBarBody></MessageBar></div>
  if (!r) return <div className={page.page}><Spinner label="Opening the payroll…" /></div>
  const m = (x: number) => money(x, r.currency, r.exponent)
  // Recalculating makes new payslips, so the ticks go; the list loads again with its filters.
  const act = (action: 'recalculate' | 'approve' | 'pay', body: Record<string, unknown> = {}) => api.payrollAction(r.id, action, body)
    .then((x) => { setDialog(null); setDone(x.message); setTicked(new Set()); setRefresh((n) => n + 1) })
  const suggested = r.attendance.rows.filter((x) => x.status === 'suggested')
  const deduct = (rows: typeof suggested, decision: 'accepted' | 'removed') => {
    setBusy(true)
    setError('')
    setDone('')
    api.payrollDeductions(r.id, rows.map((x) => ({ employee: x.employee, kind: x.kind, decision })))
      .then((x) => { setDone(x.message); setTicked(new Set()); setRefresh((n) => n + 1) })
      .catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))).finally(() => setBusy(false))
  }
  const fields: FilterField[] = [
    { key: 'branch', label: 'Branch', options: r.filters.branches, many: true },
    { key: 'department', label: 'Department', options: r.filters.departments, many: true },
    { key: 'type', label: 'Employment type', options: r.filters.types, many: true },
    { key: 'pay', label: 'Paid by', options: r.filters.pay, many: true },
    { key: 'status', label: 'Status', options: r.filters.statuses },
  ]
  const ids = r.payslips.filter((p) => ticked.has(p.id)).map((p) => p.id) // only people still in the list
  const only = ids.length === r.payslips.length ? [] : ids // everyone shown: the filters say it
  const tooMany = only.length > MOST_TICKED
  const people = (n: number) => `${n.toLocaleString('en-GB')} ${n === 1 ? 'person' : 'people'}`
  const what = ids.length ? `${people(ids.length)} ticked` : r.shown.people === r.people ? `everyone (${people(r.people)})` : `the ${people(r.shown.people)} shown`
  const groupName = r.filters.groups.find((g) => g.id === r.group)?.label ?? ''
  const open = (url: string) => window.open(url, '_blank', 'noopener')
  return (
    <div className={page.page}>
      <BackLink onClick={() => (history.length > 1 ? history.back() : navigate('/office/payroll'))}>Payroll</BackLink>
      <div className={s.head}>
        <h1 className={s.title}><span style={{ fontFamily: tokens.fontFamilyMonospace }}>{r.number}</span>{r.month}<ToneBadge tone={r.tone} label={r.status_label} /></h1>
        <div className={s.actions}>
          {r.actions.recalculate && <Button icon={<ArrowSyncRegular />} disabled={busy}
            onClick={() => { setBusy(true); setError(''); setDone(''); act('recalculate').catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))).finally(() => setBusy(false)) }}>
            {busy ? 'Working…' : 'Recalculate'}</Button>}
          {r.actions.approve && <Button appearance="primary" icon={<CheckmarkRegular />} onClick={() => { setDone(''); setDialog('approve') }}>Approve</Button>}
          {r.actions.pay && <Button appearance="primary" icon={<MoneyRegular />} onClick={() => { setDone(''); setPay({ bank_account_id: r.actions.pay!.bank, cash_account_id: r.actions.pay!.cash, paid_on: r.actions.pay!.today }); setDialog('pay') }}>Record payment</Button>}
        </div>
      </div>
      {(error || failed) && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error || failed}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {r.profile && !r.checked && <MessageBar intent="warning" style={{ marginBottom: 12 }}><MessageBarBody>The tax and SSNIT rules ({r.profile}) are NOT YET CHECKED BY AN ACCOUNTANT.</MessageBarBody><MessageBarActions><Button size="small" onClick={() => navigate('/office/payroll-rules')}>See the rules</Button></MessageBarActions></MessageBar>}
      {r.rules_changed && <MessageBar intent="warning" style={{ marginBottom: 12 }}><MessageBarBody>The tax and SSNIT rules for this month have changed since this payroll was worked out. Recalculate it before it is approved.</MessageBarBody></MessageBar>}
      {r.bonuses.changed && <MessageBar intent="warning" style={{ marginBottom: 12 }}><MessageBarBody>Bonuses for this month, or this year's bonus tax limit, have changed since this payroll was worked out. Recalculate it before it is approved.</MessageBarBody></MessageBar>}
      <Panel title="Details">
        <div className={s.facts}>
          <Fact label="Pay day">{day(r.pay_date)}</Fact>
          <Fact label="Gross pay">{m(r.gross)}</Fact>
          <Fact label="PAYE">{m(r.paye)}</Fact>
          <Fact label="SSNIT (employee + employer)">{m(r.ssnit)}</Fact>
          <Fact label="Net pay"><b>{m(r.net)}</b></Fact>
          <Fact label="Prepared by"><Person name={r.prepared_by} now={renamedNow(r, 'prepared_by')} /></Fact>
          <Fact label="Approved by">{r.approved_by ?? '—'}</Fact>
          <Fact label="Paid">{r.paid ?? '—'}</Fact>
          <Fact label="Tax and SSNIT rules">{r.profile ?? '—'}{r.checked && <Text size={200} block className={s.muted}>{r.checked}</Text>}</Fact>
        </div>
      </Panel>

      {r.bonuses.people > 0 && (
        <Panel title="Bonuses in this payroll" actions={<Button size="small" onClick={() => navigate(`/office/bonuses?month=${r.bonuses.month}`)}>See each person</Button>}>
          {r.bonuses.names.map((x) => <Text key={x.name} block><b>{x.name}</b>: {m(x.total)} for {people(x.people)}</Text>)}
        </Panel>
      )}
      {r.changes && (r.changes.total > 0 || r.changes.joined.length > 0 || r.changes.left.length > 0) && (
        <Panel title={`Pay changed since ${r.changes.since}`} about="Salaries, allowances and deductions that differ from the payroll before this one. Check them before approving.">
          {r.changes.joined.length > 0 && <Text block>New on the payroll: {r.changes.joined.join(', ')}.</Text>}
          {r.changes.left.length > 0 && <Text block>No longer on it: {r.changes.left.join(', ')}.</Text>}
          {r.changes.rows.length > 0 && (
            <Table size="small" aria-label="Pay changes" style={{ marginTop: 8, maxWidth: 760 }}>
              <TableHeader><TableRow><TableHeaderCell>Employee</TableHeaderCell><TableHeaderCell>What</TableHeaderCell>
                <TableHeaderCell className={s.end} button={END}>Before</TableHeaderCell><TableHeaderCell className={s.end} button={END}>Now</TableHeaderCell></TableRow></TableHeader>
              <TableBody>{r.changes.rows.map((x, i) => (
                <TableRow key={i}><TableCell>{x.name}</TableCell><TableCell>{x.what}</TableCell>
                  <TableCell className={s.end}>{x.before === null ? '—' : m(x.before)}</TableCell><TableCell className={s.end}>{x.after === null ? '—' : m(x.after)}</TableCell></TableRow>))}</TableBody>
            </Table>
          )}
          {r.changes.total > r.changes.rows.length && <Text block className={s.muted} style={{ marginTop: 6 }}>{`The first ${r.changes.rows.length} of ${r.changes.total} changes.`}</Text>}
        </Panel>
      )}
      {r.attendance.waiting && (
        <MessageBar intent="warning" style={{ marginBottom: 12 }}>
          <MessageBarBody>Overtime of {r.attendance.waiting.people} ({r.attendance.waiting.hours} hours) is not approved, so it is not in these payslips. After approving it, recalculate. Approved later, it is paid with the next payroll.</MessageBarBody>
          {r.attendance.waiting.can_open && <MessageBarActions><Button size="small" onClick={() => navigate(`/office/timesheets?month=${r.attendance.waiting!.month}&check=waiting`)}>Open the timesheets</Button></MessageBarActions>}
        </MessageBar>
      )}
      {r.attendance.rows.length > 0 && (
        <Panel title="Lateness and absence" about={r.attendance.can_decide ? 'Accept or remove each deduction; the payroll is calculated again.' : undefined}
          actions={r.attendance.can_decide && suggested.length > 1 ? <div className={s.actions}><Button size="small" disabled={busy} onClick={() => deduct(suggested, 'accepted')}>Accept all suggested</Button>
            <Button size="small" appearance="subtle" disabled={busy} onClick={() => deduct(suggested, 'removed')}>Remove all suggested</Button></div> : undefined}>
          <Table size="small" aria-label="Lateness and absence" style={{ minWidth: 620 }}>
            <TableHeader><TableRow><TableHeaderCell>Employee</TableHeaderCell><TableHeaderCell>What</TableHeaderCell><TableHeaderCell button={END}>Deduction</TableHeaderCell><TableHeaderCell>Status</TableHeaderCell><TableHeaderCell /></TableRow></TableHeader>
            <TableBody>
              {r.attendance.rows.map((x) => (
                <TableRow key={x.employee + x.kind}><TableCell>{x.name}</TableCell><TableCell>{x.what}</TableCell><TableCell className={s.end}>{m(x.amount)}</TableCell>
                  <TableCell><ToneBadge tone={{ suggested: 'warning', deducted: 'danger', removed: 'subtle' }[x.status]} label={{ suggested: 'Suggested', deducted: 'Deducted', removed: 'Removed' }[x.status]} />{x.by && <Text size={200} className={s.muted}> {x.by}</Text>}</TableCell>
                  <TableCell>{r.attendance.can_decide && <div className={s.actions}>
                    {x.status !== 'deducted' && <Button size="small" disabled={busy} onClick={() => deduct([x], 'accepted')}>{x.status === 'removed' ? 'Deduct after all' : 'Accept'}</Button>}
                    {x.status !== 'removed' && <Button size="small" appearance="subtle" disabled={busy} onClick={() => deduct([x], 'removed')}>Remove</Button>}</div>}</TableCell></TableRow>
              ))}
            </TableBody>
          </Table>
        </Panel>
      )}

      <div className={s.head} style={{ marginTop: 4 }}>
        <h2 className={s.h2}>Payslips</h2>
        <div className={s.actions}>
          {sends?.can_send && <Button icon={<MailRegular />} disabled={!r.payslips.length} onClick={() => { setSkipped([]); setDialog('send') }}>Send payslips</Button>}
          <Button icon={<PrintRegular />} disabled={!r.payslips.length || tooMany} onClick={() => setDialog('print')}>Print payslips</Button>
          <Button icon={<ClipboardTaskListLtrRegular />} disabled={!r.payslips.length || tooMany} onClick={() => open(printUrl(r.print.sheet, params, only))}>Pay sheet</Button>
          <Button icon={<ArrowDownloadRegular />} disabled={!r.payslips.length || tooMany} as="a" href={printUrl(r.print.list, params, only)}>Bank / MoMo list (CSV)</Button>
          <ExportMenu url={`/office-api/payroll/${r.id}/export`} query={serialize({ ...params, ...(only.length ? { ids: only } : {}) })} total={tooMany ? 0 : ids.length || r.payslips.length} />
        </div>
      </div>
      <div className={s.bar}>
        <SearchBox className={s.search} placeholder="Name, number or job" value={q} onChange={(_, d) => setQ(d.value)} aria-label="Search payslips" />
        <Filters fields={fields} params={params} set={set} />
        <Dropdown aria-label="Group by" value={groupName ? `By ${groupName.toLowerCase()}` : 'No groups'} selectedOptions={[r.group]} style={{ minWidth: 180 }} onOptionSelect={(_, d) => set({ group: d.optionValue ?? '' })}>
          <Option value="">No groups</Option>{r.filters.groups.map((g) => <Option key={g.id} value={g.id}>{`By ${g.label.toLowerCase()}`}</Option>)}
        </Dropdown>
        <span className={s.grow} />
        <Text className={s.muted}>{ids.length ? `${people(ids.length)} ticked` : `${people(r.shown.people)}, net ${m(r.shown.net)}`}</Text>
      </div>
      <FilterChips fields={fields} params={params} set={set} />
      {tooMany && <MessageBar intent="warning" style={{ marginBottom: 12 }}><MessageBarBody>Tick up to {MOST_TICKED} people at a time, or clear the ticks and use the filters.</MessageBarBody></MessageBar>}
      {r.groups.length > 0 && (
        <Panel title={`Totals by ${groupName.toLowerCase()}`}>
          <Table size="small" aria-label="Totals" style={{ minWidth: 560 }}>
            <TableHeader><TableRow><TableHeaderCell>{groupName}</TableHeaderCell>{['Staff', 'Gross', 'SSNIT', 'PAYE', 'Net'].map((h) => <TableHeaderCell key={h} button={END}>{h}</TableHeaderCell>)}</TableRow></TableHeader>
            <TableBody>
              {[...r.groups, { ...r.shown, name: 'Total' }].map((g, i) => (
                <TableRow key={g.name || 'none'} style={i === r.groups.length ? { fontWeight: tokens.fontWeightSemibold } : undefined}>
                  <TableCell>{g.name || 'None'}</TableCell><TableCell className={s.end}>{g.people}</TableCell>
                  {[g.gross, g.ssnit, g.paye, g.net].map((x, k) => <TableCell key={k} className={s.end}>{m(x)}</TableCell>)}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Panel>
      )}
      <DataTable<PayslipRow> label="Payslips" rows={r.payslips} sort={r.sort} dir={r.dir} loading={loading} empty="No payslips match." onSort={(sort, dir) => set({ sort, dir })}
        onOpen={(p) => open(printUrl(p.open, {}, [], lastPaper()))} selected={ticked}
        onSelect={(some, on) => setTicked((o) => { const n = new Set(o); some.forEach((x) => (on ? n.add(x) : n.delete(x))); return n })}
        columns={[
          { key: 'employee', label: 'Employee', sort: 'name', render: (p) => <><Link href={p.open} target="_blank" rel="noopener" style={{ color: tokens.colorNeutralForeground1 }} onClick={(e) => e.stopPropagation()}>{p.employee}</Link>
            <Text size={200} block className={s.muted}>{[p.number, p.job_title, p.left && 'left'].filter(Boolean).join(' · ')}</Text></> },
          { key: 'branch', label: 'Branch', sort: 'branch', render: (p) => p.branch || '—' },
          { key: 'department', label: 'Department', sort: 'department', render: (p) => p.department || '—' },
          { key: 'type', label: 'Type', sort: 'type', render: (p) => p.type || '—' },
          { key: 'gross', label: 'Gross', sort: 'gross', end: true, render: (p) => m(p.gross) },
          { key: 'ssnit', label: 'SSNIT', sort: 'ssnit', end: true, render: (p) => m(p.ssnit) },
          { key: 'paye', label: 'PAYE', sort: 'paye', end: true, render: (p) => m(p.paye) },
          { key: 'net', label: 'Net', sort: 'net', end: true, render: (p) => <Text weight="semibold">{m(p.net)}</Text> },
          { key: 'paid_by', label: 'Paid by', render: (p) => p.paid_by },
        ]} />

      {sends && sends.rows.length > 0 && (
        <Panel title="Payslips sent">
          {skipped.length > 0 && <MessageBar intent="warning" style={{ marginBottom: 8 }}><MessageBarBody>
            Not sent: {skipped.map((x) => `${x.name} (${x.why})`).join('; ')}.</MessageBarBody></MessageBar>}
          <Table size="small" aria-label="Payslips sent" style={{ minWidth: 720 }}>
            <TableHeader><TableRow>{['Employee', 'E-mail', 'Notice', 'Opens with', 'Sent'].map((h) => <TableHeaderCell key={h}>{h}</TableHeaderCell>)}</TableRow></TableHeader>
            <TableBody>
              {sends.rows.map((x) => (
                <TableRow key={x.id}><TableCell>{x.name}</TableCell><TableCell>{x.email}</TableCell><TableCell>{x.notice}</TableCell><TableCell>{x.password}</TableCell>
                  <TableCell><Text size={200}>{x.when}</Text><Text size={200} block className={s.muted}>{x.by}</Text></TableCell></TableRow>
              ))}
            </TableBody>
          </Table>
        </Panel>
      )}
      {dialog === 'send' && (
        <Ask title="Send payslips" go="Send" ready onClose={() => setDialog(null)}
          run={() => api.sendPayslips(r.id, ids).then((x) => { setDialog(null); setDone(x.message); setSkipped(x.skipped); setRefresh((n) => n + 1) })}>
          <div className={s.one}>
            <Text>For {ids.length ? people(ids.length) + ' ticked' : `everyone in this payroll (${people(r.people)})`}.</Text>
            <Text>Each person gets their payslip by e-mail as a PDF locked with their own payslip password (set under My leave &amp; payslips), or their date of birth (DDMMYYYY) until they set one. A WhatsApp or SMS says it is ready, without amounts.</Text>
            <Text className={s.muted}>People without an e-mail address or a date of birth get the notice only; the list below says who and why.</Text>
          </div>
        </Ask>
      )}
      {dialog === 'approve' && (
        <Ask title="Approve this payroll?" go="Approve" ready onClose={() => setDialog(null)} run={() => act('approve')}>
          <Text>Approving locks the payslips and posts the payroll to the books (wages, SSNIT, PAYE, Tier 2 and 3, loan repayments).</Text>
          {!r.checked && <MessageBar intent="warning" style={{ marginTop: 10 }}><MessageBarBody>No accountant has checked the tax and SSNIT rules this payroll uses. Tax worked out on wrong rules has to be corrected with GRA and with each person.</MessageBarBody></MessageBar>}
        </Ask>
      )}
      {dialog === 'print' && (
        <Ask title="Print payslips" go="Open to print" ready onClose={() => setDialog(null)}
          run={async () => { keepPaper(paper); open(printUrl(r.print.payslips, params, only, paper)); setDialog(null) }}>
          <div className={s.one}>
            <Text>For {what}. Each person's payslip is on its own, in the order of the list.</Text>
            <Field label="Paper">
              <RadioGroup value={paper.paper} onChange={(_, d) => setPaper({ ...paper, paper: d.value })}>
                {PAPERS.map(([k, l, about]) => <Radio key={k} value={k} label={<>{l}<Text size={200} block className={s.muted}>{about}</Text></>} />)}
              </RadioGroup>
            </Field>
            <Field label="Direction">
              <RadioGroup value={paper.turn} onChange={(_, d) => setPaper({ ...paper, turn: d.value })}>
                {TURNS.map(([k, l]) => <Radio key={k} value={k} label={l} />)}
              </RadioGroup>
            </Field>
          </div>
        </Ask>
      )}
      {dialog === 'pay' && r.actions.pay && (
        <Ask title="Record payment" go="Record payment" ready={!!pay.paid_on} onClose={() => setDialog(null)} run={() => act('pay', pay)}>
          <div className={s.one}>
            <Choose label="Bank and MoMo pay from" options={r.actions.pay.accounts} value={pay.bank_account_id} onChange={(x) => setPay({ ...pay, bank_account_id: x })} clearable />
            <Choose label="Cash pay from" options={r.actions.pay.accounts} value={pay.cash_account_id} onChange={(x) => setPay({ ...pay, cash_account_id: x })} clearable />
            <TextField label="Paid on" required type="date" value={pay.paid_on} onChange={(x) => setPay({ ...pay, paid_on: x })} />
          </div>
        </Ask>
      )}
    </div>
  )
}
