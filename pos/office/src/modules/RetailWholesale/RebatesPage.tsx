import { Button, makeStyles, MessageBar, MessageBarBody, SearchBox, Text, ToggleButton } from '@fluentui/react-components'
import { AddRegular, DeleteRegular, DismissRegular } from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type RebateList, type RebateRow, type RebateSchemeList, type RebateSchemeRow, type RebateSchemeValues } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, ChooseMany, TextField, useFieldStyles } from '../../form/Fields'
import { SearchPicker } from '../../form/SearchPicker'
import { money } from '../../home/format'
import { DataTable, Pager } from '../../list/DataTable'
import { PageHead, usePageStyles, when } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { navigate } from '../../nav'
import { ShowFilter, Status } from '../../pages/CompanyParts'
import { day, Panel, ToneBadge, useProcStyles } from '../../pages/ProcurementParts'
import { ArchiveAsk, type ToArchive } from './ArchiveAsk'

const useStyles = makeStyles({
  step: { display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1fr) 36px', gap: '8px 10px', alignItems: 'end', marginBottom: '8px' },
  picked: { display: 'flex', flexWrap: 'wrap', gap: '6px', marginTop: '6px' },
  chip: { maxWidth: '100%', height: 'auto', textAlign: 'left', whiteSpace: 'normal' },
  acts: { display: 'flex', gap: '6px', justifyContent: 'flex-end', flexWrap: 'wrap' },
})
const SHOW = [['proposed', 'To check'], ['issued', 'Issued'], ['cancelled', 'Cancelled'], ['all', 'All']] as const
const TONE = { proposed: 'warning', issued: 'success', cancelled: 'subtle' } as const
const DAYS = { running: ['success', 'Running'], later: ['informative', 'Not yet'], ended: ['subtle', 'Ended'] } as const
const SCHEME: RebateSchemeValues = { name: '', period: 'quarter', vat: 'lower', steps: [{ from: '', percent: '' }], products: [], category_ids: [], tier_ids: [], starts_on: '', ends_on: '' }

/**
 * Wholesale → Rebates: what trade customers earned when a month, quarter or year ended (worked out each night), for a
 * manager to check and issue, and the schemes behind them.
 */
export function RebatesPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const st = useStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const list = useList(api.rebates, serialize(params), refresh)
  const schemes = useList(api.rebateSchemes, serialize({ show: str(params, 'show') }), refresh)
  const [q, setQ] = useState(str(params, 'q'))
  const [issue, setIssue] = useState<RebateRow | null>(null)
  const [cancel, setCancel] = useState<RebateRow | null>(null)
  const [scheme, setScheme] = useState<{ id: string | null; v: RebateSchemeValues } | null>(null)
  const [workOut, setWorkOut] = useState<RebateSchemeRow | null>(null)
  const [archive, setArchive] = useState<ToArchive | null>(null)
  const [done, setDone] = useState('')
  useEffect(() => {
    const t = setTimeout(() => { if (q !== str(params, 'q')) set({ q, page: '' }) }, 300)
    return () => clearTimeout(t)
  }, [q]) // eslint-disable-line react-hooks/exhaustive-deps
  const finish = (x: { message: string }) => { setIssue(null); setCancel(null); setScheme(null); setWorkOut(null); setArchive(null); setDone(x.message); setRefresh((n) => n + 1) }
  const d = list.data
  const m = (minor: number) => (d ? money(minor, d.currency, d.exponent) : '')
  return (
    <div className={page.page}>
      <PageHead title="Rebates" hint="What trade customers earned by buying enough in a month, quarter or year. Worked out each night once a period ends; a manager checks and issues each one." />
      {(list.error || schemes.error) && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{list.error || schemes.error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <Panel title="Rebates" about="Issuing puts it on the customer's account, pays it out, or keeps it for goods on their next orders."
        actions={<div className={st.acts}>{SHOW.map(([v, l]) => (
          <ToggleButton key={v} size="small" checked={(d?.status ?? 'proposed') === v} onClick={() => set({ status: v === 'proposed' ? '' : v, page: '' })}>
            {l}{v !== 'all' && d?.counts[v] ? ` (${d.counts[v]})` : ''}</ToggleButton>))}</div>}>
        <div className={s.bar} style={{ alignItems: 'flex-end' }}>
          <SearchBox aria-label="Search" placeholder="Customer or rebate number" value={q} onChange={(_, x) => setQ(x.value)} style={{ width: 240 }} />
          {d && d.scheme_choices.length > 1 && <Choose label="Scheme" options={d.scheme_choices} value={str(params, 'scheme')} onChange={(v) => set({ scheme: v, page: '' })} placeholder="All" />}
        </div>
        <DataTable<RebateRow> label="Rebates" rows={d?.rows ?? []} sort="period" dir="desc" loading={list.loading} onSort={() => {}} onOpen={(r) => navigate(`/office/customers/${r.customer_id}`)}
          empty={(d?.status ?? 'proposed') === 'proposed' ? 'Nothing to check. Rebates appear here the morning after a period ends.' : 'No rebates here.'}
          columns={[
            { key: 'customer', label: 'Customer', render: (r) => <><Text weight="semibold">{r.customer}</Text>
              {r.number && <Text size={200} block className={s.muted}>{r.number}</Text>}</> },
            { key: 'scheme', label: 'Scheme', render: (r) => <>{r.scheme}<Text size={200} block className={s.muted}>{r.period}</Text></> },
            { key: 'base', label: 'Bought before tax', end: true, render: (r) => <>{m(r.base)}<Text size={200} block align="end" className={s.muted}>{r.invoices === 1 ? '1 invoice' : `${r.invoices} invoices`}</Text></> },
            { key: 'rate', label: 'Rate', end: true, render: (r) => r.rate },
            { key: 'amount', label: 'Rebate', end: true, render: (r) => <><b>{m(r.amount)}</b>
              {r.total > r.amount && <Text size={200} block align="end" className={s.muted}>{m(r.total)} with VAT</Text>}</> },
            { key: 'status', label: 'Status', render: (r) => <><ToneBadge tone={TONE[r.status]} label={r.status_label} />
              {r.payout && <Text size={200} block className={s.muted}>{r.payout}{r.goods_left !== null && r.goods_left > 0 ? `: ${m(r.goods_left)} left` : ''}</Text>}
              {r.refund && <Text size={200} block className={s.muted}>{r.refund.number} · {r.refund.method}{r.refund.reference ? ` ${r.refund.reference}` : ''}</Text>}
              {r.credit_notes.length > 0 && <Text size={200} block className={s.muted}>{r.credit_notes.length === 1 ? r.credit_notes[0].number
                : `${r.credit_notes.length} credit notes, ${r.credit_notes[0].number} to ${r.credit_notes[r.credit_notes.length - 1].number}`}</Text>}
              {r.issued && <Text size={200} block className={s.muted}>{r.issued.by}, {when(r.issued.on)}</Text>}
              {r.cancel_reason && <Text size={200} block className={s.muted}>{r.cancel_reason}</Text>}</> },
            { key: 'act', label: '', render: (r) => r.status === 'proposed' && d?.can_change && <div className={st.acts}>
              <Button size="small" appearance="primary" onClick={(e) => { e.stopPropagation(); setDone(''); setIssue(r) }}>Issue</Button>
              <Button size="small" appearance="subtle" onClick={(e) => { e.stopPropagation(); setDone(''); setCancel(r) }}>Cancel</Button></div> },
          ]} />
        {d && d.total > 0 && <Pager page={d.page} per={d.per} total={d.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(p) => set({ per: String(p) })} />}
      </Panel>
      <div style={{ height: 18 }} />
      <Panel title="Schemes" about="Buy this much before tax in a period, and get this percentage of all of it back."
        actions={<div className={st.acts}><ShowFilter value={str(params, 'show')} onChange={(v) => set({ show: v })} />
          {schemes.data?.can_change && <Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setScheme({ id: null, v: SCHEME }) }}>New scheme</Button>}</div>}>
        <DataTable<RebateSchemeRow> label="Rebate schemes" rows={schemes.data?.schemes ?? []} sort="name" dir="asc" loading={schemes.loading} onSort={() => {}} empty="No rebate schemes yet."
          onOpen={(r) => { if (schemes.data?.can_change && !r.archived) { setDone(''); setScheme({ id: r.id, v: { ...r.values } }) } }}
          columns={[
            { key: 'name', label: 'Scheme', render: (r) => <><Text weight="semibold">{r.name}</Text><Text size={200} block className={s.muted}>{r.period}</Text></> },
            { key: 'steps', label: 'Gives', render: (r) => r.steps },
            { key: 'vat', label: 'VAT', render: (r) => (r.vat === 'lower' ? 'Lowers VAT' : 'Outside VAT') },
            { key: 'covers', label: 'Covers', render: (r) => r.covers || 'Everything' },
            { key: 'for', label: 'For', render: (r) => r.for || 'Every trade account' },
            { key: 'days', label: 'Days', render: (r) => <><ToneBadge tone={DAYS[r.state][0]} label={DAYS[r.state][1]} />
              {(r.values.starts_on || r.values.ends_on) && <Text block size={200} className={s.muted}>{r.values.starts_on ? `from ${day(r.values.starts_on)} ` : ''}{r.values.ends_on ? `to ${day(r.values.ends_on)}` : ''}</Text>}</> },
            { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
            { key: 'act', label: '', render: (r) => schemes.data?.can_change && <div className={st.acts}>
              {!r.archived && <Button size="small" onClick={(e) => { e.stopPropagation(); setDone(''); setWorkOut(r) }}>Work out</Button>}
              {(r.can_archive || r.can_restore) && <Button size="small" appearance="subtle" onClick={(e) => { e.stopPropagation(); setDone(''); setArchive({ ...r, what: 'schemes' }) }}>{r.archived ? 'Restore' : 'Archive'}</Button>}</div> },
          ]} />
      </Panel>
      {issue && d && <IssueAsk r={issue} data={d} onClose={() => setIssue(null)} onDone={finish} />}
      {cancel && <CancelAsk r={cancel} onClose={() => setCancel(null)} onDone={finish} />}
      {scheme && schemes.data && <SchemeAsk id={scheme.id} start={scheme.v} data={schemes.data} onClose={() => setScheme(null)} onDone={finish} />}
      {workOut && <WorkOutAsk r={workOut} onClose={() => setWorkOut(null)} onDone={finish} />}
      {archive && <ArchiveAsk row={archive} onClose={() => setArchive(null)} onDone={finish} />}
    </div>
  )
}

function IssueAsk({ r, data, onClose, onDone }: { r: RebateRow; data: RebateList; onClose: () => void; onDone: (x: { message: string }) => void }) {
  const s = useProcStyles()
  const f = useFieldStyles()
  const [payout, setPayout] = useState('credit')
  const [method, setMethod] = useState('')
  const [provider, setProvider] = useState('')
  const [reference, setReference] = useState('')
  const needsRef = ['momo', 'bank', 'cheque'].includes(method)
  const ready = payout !== 'payout' || (method !== '' && (!needsRef || reference.trim() !== '') && (method !== 'momo' || provider !== ''))
  const m = (minor: number) => money(minor, data.currency, data.exponent)
  return (
    <Ask title={`Issue ${r.customer}'s rebate?`} go="Issue" width={560} ready={ready} onClose={onClose}
      run={() => api.rebateAction(r.id, { action: 'issue', payout, method: method || undefined, provider: provider || undefined, reference: reference || undefined }).then(onDone)}>
      <div className={s.one}>
        <Text>{r.rate} of {m(r.base)} bought in {r.period}: <b>{m(r.amount)}</b> before tax. It is worked out again as it is issued, in case an invoice was credited since.</Text>
        <Text size={200} className={s.muted}>{r.vat === 'lower'
          ? `It comes off the ${r.invoices === 1 ? 'invoice' : `${r.invoices} invoices`} as part-credits with their VAT, sent to GRA like any credit note.`
          : 'It goes on the account as credit, with no VAT.'}</Text>
        <Choose label="The customer gets it as" required options={data.payouts.filter((o) => o.id !== 'payout' || data.can_pay)} value={payout} onChange={setPayout} />
        {payout === 'goods' && <Text size={200} className={s.muted}>Kept for their next invoices: their older debts do not take it.</Text>}
        {payout === 'payout' && <div className={f.grid}>
          <Choose label="Paid by" required options={data.methods} value={method} onChange={setMethod} />
          {method === 'momo' && <Choose label="Network" required options={data.networks} value={provider} onChange={setProvider} />}
          {needsRef && <TextField label={method === 'cheque' ? 'Cheque number' : 'Transaction reference'} required maxLength={80} value={reference} onChange={setReference} />}
        </div>}
      </div>
    </Ask>
  )
}

function CancelAsk({ r, onClose, onDone }: { r: RebateRow; onClose: () => void; onDone: (x: { message: string }) => void }) {
  const s = useProcStyles()
  const [why, setWhy] = useState('')
  return (
    <Ask title={`Cancel ${r.customer}'s rebate?`} go="Cancel the rebate" ready={why.trim() !== ''} onClose={onClose} run={() => api.rebateAction(r.id, { action: 'cancel', reason: why }).then(onDone)}>
      <div className={s.one}>
        <Text>The customer does not get it, and working the period out again leaves it cancelled.</Text>
        <TextField label="Why" required maxLength={255} value={why} onChange={setWhy} />
      </div>
    </Ask>
  )
}

function WorkOutAsk({ r, onClose, onDone }: { r: RebateSchemeRow; onClose: () => void; onDone: (x: { message: string }) => void }) {
  const s = useProcStyles()
  const [period, setPeriod] = useState(r.ended[0]?.id ?? '')
  return (
    <Ask title={`Work out ${r.name}`} go="Work out" ready={period !== ''} onClose={onClose} run={() => api.workOutRebates(r.id, period).then(onDone)}>
      <div className={s.one}>
        <Text>This happens by itself each night once a period ends. Do it here after correcting invoices of a past period. Rebates already issued or cancelled stay as they are.</Text>
        <Choose label="Period" required options={r.ended} value={period} onChange={setPeriod} />
      </div>
    </Ask>
  )
}

function SchemeAsk({ id, start, data, onClose, onDone }: { id: string | null; start: RebateSchemeValues; data: RebateSchemeList; onClose: () => void; onDone: (x: { message: string }) => void }) {
  const st = useStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [v, setV] = useState(start)
  const step = (i: number, patch: Partial<RebateSchemeValues['steps'][number]>) => setV({ ...v, steps: v.steps.map((x, j) => (j === i ? { ...x, ...patch } : x)) })
  return (
    <Ask title={id ? `Change ${start.name}` : 'New rebate scheme'} go="Save" width={640} ready={v.name.trim() !== '' && v.steps.every((x) => Number(x.from) > 0 && Number(x.percent) > 0)} onClose={onClose}
      run={() => api.saveRebateScheme(id, v).then(onDone)}>
      <div className={f.grid}>
        <TextField label="Name" hint="Printed on the credit note." required maxLength={80} placeholder="Quarterly volume rebate" value={v.name} onChange={(x) => setV({ ...v, name: x })} />
        <Choose label="Worked out" required options={data.periods} value={v.period} onChange={(x) => setV({ ...v, period: x })} />
        <div className={f.spanAll}>
          <Choose label="VAT" required hint="As your accountant advises. Lowering VAT is the usual way: the rebate cuts the price of what was sold." options={data.vat} value={v.vat} onChange={(x) => setV({ ...v, vat: x })} />
        </div>
      </div>
      <div role="group" aria-label="Steps" style={{ marginTop: 12 }}>
        {v.steps.map((x, i) => (
          <div key={i} className={st.step}>
            <TextField label={`Bought from (${data.currency}, before tax)`} value={x.from} onChange={(y) => step(i, { from: y })} />
            <TextField label="Rebate (%)" value={x.percent} onChange={(y) => step(i, { percent: y })} />
            <Button appearance="subtle" icon={<DeleteRegular />} aria-label={`Remove step ${i + 1}`} disabled={v.steps.length === 1} onClick={() => setV({ ...v, steps: v.steps.filter((_, j) => j !== i) })} />
          </div>
        ))}
        <Button size="small" icon={<AddRegular />} disabled={v.steps.length >= 10} onClick={() => setV({ ...v, steps: [...v.steps, { from: '', percent: '' }] })}>Add a step</Button>
        <Text block size={200} className={s.muted} style={{ marginTop: 6 }}>The highest step reached counts for everything bought in the period.</Text>
      </div>
      <Text block size={200} className={s.muted} style={{ margin: '14px 0 6px' }}>Leave products and categories empty to count everything.</Text>
      <div className={f.grid}>
        <div className={f.spanAll}>
          <SearchPicker key={v.products.length} label="Products" value="" text={null} placeholder="Name or code" search={api.tradeProducts}
            onChange={(p) => p && !v.products.some((x) => x.id === p.id) && setV({ ...v, products: [...v.products, { id: p.id, label: p.label }] })} />
          <div className={st.picked}>{v.products.map((p) => (
            <Button key={p.id} className={st.chip} size="small" icon={<DismissRegular />} iconPosition="after" aria-label={`Remove ${p.label}`} onClick={() => setV({ ...v, products: v.products.filter((x) => x.id !== p.id) })}>{p.label}</Button>))}</div>
        </div>
        <ChooseMany label="Categories" options={data.categories} value={v.category_ids} onChange={(x) => setV({ ...v, category_ids: x })} />
        <ChooseMany label="For tiers" options={data.tier_choices} value={v.tier_ids} onChange={(x) => setV({ ...v, tier_ids: x })} placeholder="Every trade account" />
        <TextField label="First day" type="date" value={v.starts_on} onChange={(x) => setV({ ...v, starts_on: x })} />
        <TextField label="Last day" type="date" value={v.ends_on} onChange={(x) => setV({ ...v, ends_on: x })} />
      </div>
    </Ask>
  )
}
