import { Button, Link, MessageBar, MessageBarBody, SearchBox, Text } from '@fluentui/react-components'
import { AddRegular, SendRegular } from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type TradeAccountRow, type TradeAccountValues } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, TextField, Toggle, useFieldStyles } from '../../form/Fields'
import { SearchPicker } from '../../form/SearchPicker'
import { money } from '../../home/format'
import { DataTable, Pager } from '../../list/DataTable'
import { PageHead, usePageStyles, when } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { navigate } from '../../nav'
import { ShowFilter, Status } from '../../pages/CompanyParts'
import { day, useProcStyles } from '../../pages/ProcurementParts'
import { ArchiveAsk, type ToArchive } from './ArchiveAsk'
import { PortalPeopleAsk } from './PortalPeople'

const BLANK: TradeAccountValues = { customer_id: '', tier_id: '', rep_id: '', minimum: '', order_note: '', backorders: true }

/** Wholesale → Trade accounts: who buys on trade terms, on which tier, who looks after them, and how they are doing. */
export function TradeAccountsPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.tradeAccounts, serialize(params), refresh)
  const [q, setQ] = useState(str(params, 'q'))
  const [edit, setEdit] = useState<{ fresh: boolean; name: string | null; v: TradeAccountValues } | null>(null)
  const [archive, setArchive] = useState<ToArchive | null>(null)
  const [done, setDone] = useState('')
  const [send, setSend] = useState<{ id: string | null; name: string | null } | null>(null)
  const [portal, setPortal] = useState<{ id: string; name: string } | null>(null)
  useEffect(() => {
    const t = setTimeout(() => { if (q !== str(params, 'q')) set({ q }) }, 300)
    return () => clearTimeout(t)
  }, [q]) // eslint-disable-line react-hooks/exhaustive-deps
  const finish = (x: { message: string }) => { setEdit(null); setArchive(null); setSend(null); setDone(x.message); setRefresh((n) => n + 1) }
  const put = (k: keyof TradeAccountValues) => (x: string | boolean) => setEdit((e) => e && { ...e, v: { ...e.v, [k]: x } })
  const m = (v: number) => money(v, data!.currency, data!.exponent)
  return (
    <div className={page.page}>
      <PageHead title="Trade accounts" hint="Customers who buy on trade terms: their tier, who looks after them, and what they order and owe." />
      <div className={s.bar} style={{ alignItems: 'flex-end' }}>
        <SearchBox aria-label="Search" placeholder="Name, code or phone" value={q} onChange={(_, d) => setQ(d.value)} style={{ width: 220 }} />
        <ShowFilter value={str(params, 'show')} onChange={(v) => set({ show: v })} />
        {data && data.tiers.length > 0 && <Choose label="Tier" options={data.tiers} value={str(params, 'tier')} onChange={(v) => set({ tier: v })} placeholder="All" />}
        {data && <Choose label="Rep" options={[{ id: 'none', label: 'Nobody yet' }, ...data.reps]} value={str(params, 'rep')} onChange={(v) => set({ rep: v })} placeholder="All" />}
        <span className={s.grow} />
        {data?.can_send && <Button icon={<SendRegular />} onClick={() => { setDone(''); setSend({ id: null, name: null }) }}>Send statements</Button>}
        {data?.can_change && <Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setEdit({ fresh: true, name: null, v: BLANK }) }}>New trade account</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <DataTable<TradeAccountRow> label="Trade accounts" rows={data?.rows ?? []} sort={data?.sort ?? 'name'} dir={data?.dir ?? 'asc'} loading={loading}
        empty="No trade accounts here. Give a customer one to sell to them on trade terms." onSort={(sort, dir) => set({ sort, dir })}
        onOpen={(r) => { if (data?.can_change && !r.archived) { setDone(''); setEdit({ fresh: false, name: r.name, v: { ...r.values } }) } }}
        columns={[
          { key: 'name', label: 'Customer', sort: 'name', render: (r) => <><Link onClick={(e) => { e.stopPropagation(); navigate(`/office/customers/${r.customer_id}`) }}>{r.name}</Link>
            <Text size={200} block className={s.muted}>{r.code}{r.phone ? ` · ${r.phone}` : ''}</Text></> },
          { key: 'tier', label: 'Tier', render: (r) => <>{r.tier ?? '—'}{(r.price_list || r.discount) && <Text size={200} block className={s.muted}>{[r.price_list, r.discount && `${r.discount} off`].filter(Boolean).join(', ')}</Text>}</> },
          { key: 'rep', label: 'Rep', render: (r) => r.rep ?? '—' },
          { key: 'minimum', label: 'Minimum order', end: true, render: (r) => (r.minimum ? m(r.minimum) : '—') },
          { key: 'ordered', label: 'Ordered, 90 days', sort: 'ordered', end: true, render: (r) => m(r.ordered) },
          { key: 'last', label: 'Last order', sort: 'last', render: (r) => day(r.last) },
          { key: 'balance', label: 'Owes', sort: 'balance', end: true, render: (r) => <>{m(r.balance)}{r.overdue > 0 && <Text size={200} block align="end" style={{ color: 'var(--zx-bad)' }}>{m(r.overdue)} overdue</Text>}
            {r.hold && <Text size={200} block align="end" style={{ color: 'var(--zx-bad)' }}>on credit hold</Text>}</> },
          { key: 'limit', label: 'Credit limit', end: true, render: (r) => (r.limit === null ? <Text className={s.muted}>cash</Text> : m(r.limit)) },
          { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
          { key: 'act', label: '', render: (r) => <div style={{ display: 'flex', gap: 4, justifyContent: 'flex-end' }}>
            {data?.portal && !r.archived && <Button size="small" appearance="subtle" title={r.portal_people ? `${r.portal_people} ${r.portal_people === 1 ? 'person signs' : 'people sign'} in` : 'Nobody signs in yet'}
              onClick={(e) => { e.stopPropagation(); setDone(''); setPortal({ id: r.id, name: r.name }) }}>Portal{r.portal_people ? ` (${r.portal_people})` : ''}</Button>}
            {data?.can_send && !r.archived && <Button size="small" appearance="subtle" title={r.statement_sent ? `Last sent ${when(r.statement_sent)}` : 'Not sent yet'}
              onClick={(e) => { e.stopPropagation(); setDone(''); setSend({ id: r.id, name: r.name }) }}>Statement</Button>}
            {(r.can_archive || r.can_restore) && <Button size="small" appearance="subtle" onClick={(e) => { e.stopPropagation(); setDone(''); setArchive({ ...r, what: 'accounts' }) }}>{r.archived ? 'Restore' : 'Archive'}</Button>}
          </div> },
        ]} />
      {data && data.total > 0 && <Pager page={data.page} per={data.per} total={data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(p) => set({ per: String(p) })} />}
      {edit && data && (
        <Ask title={edit.fresh ? 'New trade account' : `Trade terms of ${edit.name}`} go="Save" width={600} ready={!!edit.v.customer_id} onClose={() => setEdit(null)} run={() => api.saveTradeAccount(edit.v).then(finish)}>
          <div className={f.grid}>
            {edit.fresh && <SearchPicker label="Customer" required value={edit.v.customer_id} text={edit.name} search={api.tradeCustomers} placeholder="Name, code or phone"
              onChange={(c) => setEdit({ ...edit, name: c?.label ?? null, v: { ...edit.v, customer_id: c?.id ?? '' } })} />}
            <Choose label="Tier" hint="Sets their prices, unless they have a price list of their own." options={data.tiers} value={edit.v.tier_id} onChange={put('tier_id')} />
            <Choose label="Rep" hint="Who looks after them." options={data.reps} value={edit.v.rep_id} onChange={put('rep_id')} />
            <TextField label={`Minimum order (${data.currency})`} hint="Empty: the tier's. 0: none." value={edit.v.minimum} onChange={put('minimum')} />
            <Toggle label="Takes back-orders" hint={edit.v.backorders ? 'What cannot be delivered now waits for the next delivery.' : 'What cannot be delivered now is let go.'}
              value={edit.v.backorders} onChange={put('backorders')} />
            <TextField className={f.spanAll} label="Note for their orders" hint="Filled in on each new quotation." maxLength={255} placeholder="Deliver before 10, back gate" value={edit.v.order_note} onChange={put('order_note')} />
          </div>
          <Text block size={200} className={s.muted} style={{ marginTop: 10 }}>Their credit limit, payment days and own price list are on the customer's page.</Text>
        </Ask>
      )}
      {archive && <ArchiveAsk row={archive} onClose={() => setArchive(null)} onDone={finish} />}
      {portal && <PortalPeopleAsk account={portal} onClose={(changed) => { setPortal(null); if (changed) setRefresh((n) => n + 1) }} />}
      {send && data && <SendAsk to={send} periods={data.periods} monthly={data.monthly} onClose={() => setSend(null)} onDone={finish} />}
    </div>
  )
}

/** "Send statements now": to one trade customer, or to every trade customer with a balance. */
function SendAsk({ to, periods, monthly, onClose, onDone }: { to: { id: string | null; name: string | null }; periods: { id: string; label: string }[]; monthly: boolean
  onClose: () => void; onDone: (x: { message: string }) => void }) {
  const s = useProcStyles()
  const [period, setPeriod] = useState(to.id ? 'this' : 'last')
  return (
    <Ask title={to.name ? `Send ${to.name} their statement` : 'Send statements'} go="Send" ready={period !== ''} onClose={onClose} run={() => api.sendStatements(period, to.id).then(onDone)}>
      <div className={s.one}>
        <Text>{to.name ? 'By WhatsApp or SMS to their phone and by e-mail, as your message wording allows, with a link to the statement.'
          : 'To every trade customer who owes something or has credit at the end of the period, by WhatsApp or SMS and e-mail, with a link to their statement.'}
          {' '}It shows what they owe, what is overdue and how close they are to their next rebate.</Text>
        <Choose label="Statement for" required options={periods} value={period} onChange={setPeriod} />
        {!to.id && <Text size={200} className={s.muted}>{monthly ? 'Last month\'s statements also go by themselves in the first days of each month (Setup → Settings → Wholesale).'
          : 'Statements do not go by themselves each month; switch that on in Setup → Settings → Wholesale.'}</Text>}
      </div>
    </Ask>
  )
}
