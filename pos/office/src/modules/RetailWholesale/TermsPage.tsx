import { Button, makeStyles, MessageBar, MessageBarBody, Text } from '@fluentui/react-components'
import { AddRegular, DeleteRegular, DismissRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type TradeDealRow, type TradeDealValues, type TradeTermsList, type TradeTierRow, type TradeTierValues } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, ChooseMany, TextField, useFieldStyles } from '../../form/Fields'
import { SearchPicker } from '../../form/SearchPicker'
import { DataTable } from '../../list/DataTable'
import { PageHead, usePageStyles } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { ShowFilter, Status } from '../../pages/CompanyParts'
import { day, Panel, ToneBadge, useProcStyles } from '../../pages/ProcurementParts'
import { ArchiveAsk, type ToArchive } from './ArchiveAsk'

const useStyles = makeStyles({
  step: { display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1fr) 36px', gap: '8px 10px', alignItems: 'end', marginBottom: '8px' },
  picked: { display: 'flex', flexWrap: 'wrap', gap: '6px', marginTop: '6px' },
  chip: { maxWidth: '100%', height: 'auto', textAlign: 'left', whiteSpace: 'normal' },
})
const DEAL: TradeDealValues = { name: '', count_in: 'pack', steps: [{ from: '10', percent: '5' }], products: [], category_ids: [], tier_ids: [], starts_on: '', ends_on: '' }
const DAYS = { running: ['success', 'Running'], later: ['informative', 'Not yet'], ended: ['subtle', 'Ended'] } as const

/** Wholesale → Tiers & deals: what each kind of trade customer pays, and what buying enough in any mix gives. */
export function TermsPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.tradeTerms, serialize(params), refresh)
  const [tier, setTier] = useState<{ id: string | null; v: TradeTierValues } | null>(null)
  const [deal, setDeal] = useState<{ id: string | null; v: TradeDealValues } | null>(null)
  const [archive, setArchive] = useState<ToArchive | null>(null)
  const [done, setDone] = useState('')
  const finish = (x: { message: string }) => { setTier(null); setDeal(null); setArchive(null); setDone(x.message); setRefresh((n) => n + 1) }
  const put = (k: keyof TradeTierValues) => (x: string) => setTier((e) => e && { ...e, v: { ...e.v, [k]: x } })
  const act = (r: TradeTierRow | TradeDealRow, what: 'tiers' | 'deals') => (r.can_archive || r.can_restore) && (
    <Button size="small" appearance="subtle" onClick={(e) => { e.stopPropagation(); setDone(''); setArchive({ ...r, what }) }}>{r.archived ? 'Restore' : 'Archive'}</Button>)
  return (
    <div className={page.page}>
      <PageHead title="Tiers & deals" hint="What trade customers pay. A line gets its tier's discount or the best deal it reaches, whichever is more, never both." />
      <div className={s.bar}><ShowFilter value={str(params, 'show')} onChange={(v) => set({ show: v })} /></div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <Panel title="Tiers" about="Kinds of trade customer, such as Retailer, Wholesaler or Distributor."
        actions={data?.can_change && <Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setTier({ id: null, v: { name: '', price_list_id: '', discount: '', minimum: '' } }) }}>New tier</Button>}>
        <DataTable<TradeTierRow> label="Tiers" rows={data?.tiers ?? []} sort="name" dir="asc" loading={loading} empty="No tiers yet." onSort={() => undefined}
          onOpen={(r) => { if (data?.can_change && !r.archived) { setDone(''); setTier({ id: r.id, v: { ...r.values } }) } }}
          columns={[
            { key: 'name', label: 'Tier', render: (r) => <Text weight="semibold">{r.name}</Text> },
            { key: 'list', label: 'Price list', render: (r) => r.price_list ?? 'Company default' },
            { key: 'discount', label: 'Discount', end: true, render: (r) => (r.values.discount ? `${r.values.discount}%` : '—') },
            { key: 'minimum', label: `Minimum order${data ? ` (${data.currency})` : ''}`, end: true, render: (r) => r.values.minimum || '—' },
            { key: 'accounts', label: 'Customers', end: true, render: (r) => r.accounts },
            { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
            { key: 'act', label: '', render: (r) => act(r, 'tiers') },
          ]} />
      </Panel>
      <div style={{ height: 18 }} />
      <Panel title="Mixed deals" about="Buy enough of these together, in any mix, and each gets the discount."
        actions={data?.can_change && <Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setDeal({ id: null, v: DEAL }) }}>New deal</Button>}>
        <DataTable<TradeDealRow> label="Mixed deals" rows={data?.deals ?? []} sort="name" dir="asc" loading={loading} empty="No deals yet." onSort={() => undefined}
          onOpen={(r) => { if (data?.can_change && !r.archived) { setDone(''); setDeal({ id: r.id, v: { ...r.values } }) } }}
          columns={[
            { key: 'name', label: 'Deal', render: (r) => <Text weight="semibold">{r.name}</Text> },
            { key: 'steps', label: 'Gives', render: (r) => r.values.steps.map((x) => <Text key={x.from} block size={200} wrap={false}>{x.from} {r.values.count_in === 'pack' ? 'cartons' : 'pieces'}: {x.percent}%</Text>) },
            { key: 'covers', label: 'Covers', render: (r) => r.covers || 'Everything' },
            { key: 'for', label: 'For', render: (r) => r.for || 'Every trade account' },
            { key: 'days', label: 'Days', render: (r) => <><ToneBadge tone={DAYS[r.state][0]} label={DAYS[r.state][1]} />
              {(r.values.starts_on || r.values.ends_on) && <Text block size={200} className={s.muted}>{r.values.starts_on ? `from ${day(r.values.starts_on)} ` : ''}{r.values.ends_on ? `to ${day(r.values.ends_on)}` : ''}</Text>}</> },
            { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
            { key: 'act', label: '', render: (r) => act(r, 'deals') },
          ]} />
      </Panel>
      {tier && data && (
        <Ask title={tier.id ? `Change ${tier.v.name}` : 'New tier'} go="Save" width={600} ready={tier.v.name.trim() !== ''} onClose={() => setTier(null)} run={() => api.saveTradeTier(tier.id, tier.v).then(finish)}>
          <div className={f.grid}>
            <TextField label="Name" required maxLength={60} placeholder="Distributor" value={tier.v.name} onChange={put('name')} />
            <Choose label="Price list" hint="A customer's own price list comes before it." options={data.price_lists} value={tier.v.price_list_id} onChange={put('price_list_id')} placeholder="Company default" />
            <TextField label="Discount (%)" hint="Off whichever price list they buy from." value={tier.v.discount} onChange={put('discount')} />
            <TextField label={`Minimum order (${data.currency})`} hint="Empty: none. A customer may have their own." value={tier.v.minimum} onChange={put('minimum')} />
          </div>
        </Ask>
      )}
      {deal && data && <DealAsk id={deal.id} start={deal.v} data={data} onClose={() => setDeal(null)} onDone={finish} />}
      {archive && <ArchiveAsk row={archive} onClose={() => setArchive(null)} onDone={finish} />}
    </div>
  )
}

function DealAsk({ id, start, data, onClose, onDone }: { id: string | null; start: TradeDealValues; data: TradeTermsList; onClose: () => void; onDone: (x: { message: string }) => void }) {
  const st = useStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [v, setV] = useState(start)
  const unit = v.count_in === 'pack' ? 'cartons' : 'pieces'
  const step = (i: number, patch: Partial<TradeDealValues['steps'][number]>) => setV({ ...v, steps: v.steps.map((x, j) => (j === i ? { ...x, ...patch } : x)) })
  return (
    <Ask title={id ? `Change ${start.name}` : 'New deal'} go="Save" width={640} ready={v.name.trim() !== '' && v.steps.every((x) => Number(x.from) > 0 && Number(x.percent) > 0)} onClose={onClose}
      run={() => api.saveTradeDeal(id, v).then(onDone)}>
      <div className={f.grid}>
        <TextField label="Name" hint="Printed on the customer's quotation." required maxLength={80} placeholder="Mix any 10 cartons" value={v.name} onChange={(x) => setV({ ...v, name: x })} />
        <Choose label="What is counted" required options={data.count_in} value={v.count_in} onChange={(x) => setV({ ...v, count_in: x })} />
      </div>
      <div role="group" aria-label="Steps" style={{ marginTop: 12 }}>
        {v.steps.map((x, i) => (
          <div key={i} className={st.step}>
            <TextField label={`From how many ${unit}`} type="number" min={1} step="1" value={x.from} onChange={(y) => step(i, { from: y })} />
            <TextField label="Discount (%)" value={x.percent} onChange={(y) => step(i, { percent: y })} />
            <Button appearance="subtle" icon={<DeleteRegular />} aria-label={`Remove step ${i + 1}`} disabled={v.steps.length === 1} onClick={() => setV({ ...v, steps: v.steps.filter((_, j) => j !== i) })} />
          </div>
        ))}
        <Button size="small" icon={<AddRegular />} disabled={v.steps.length >= 10} onClick={() => setV({ ...v, steps: [...v.steps, { from: '', percent: '' }] })}>Add a step</Button>
      </div>
      <Text block size={200} className={s.muted} style={{ margin: '14px 0 6px' }}>Leave products and categories empty to cover everything.</Text>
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
