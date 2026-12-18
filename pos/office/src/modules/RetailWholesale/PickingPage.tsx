import { Badge, Button, Link, MessageBar, MessageBarBody, Text, ToggleButton } from '@fluentui/react-components'
import { ClipboardTaskRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type PickListRow, type PickWaiting } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, TextField } from '../../form/Fields'
import { money } from '../../home/format'
import { DataTable, Pager } from '../../list/DataTable'
import { PageHead, usePageStyles, when } from '../../list/ListParts'
import { serialize, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { navigate } from '../../nav'
import { Panel, ToneBadge, useProcStyles } from '../../pages/ProcurementParts'

const SHOW: [string, string][] = [['open', 'Open'], ['done', 'Delivered'], ['cancelled', 'Cancelled'], ['all', 'All']]

const STOCK: Record<PickWaiting['stock'], [string, 'success' | 'warning' | 'subtle']> = {
  all: ['All in stock', 'success'], some: ['Part in stock', 'warning'], none: ['Not in stock', 'subtle'],
}

/**
 * Wholesale → Pick lists: the store's confirmed orders waiting for their goods, oldest first. Tick several and make one
 * pick list: one walk through the store, bin by bin. What is not in stock stays on its order as a back-order.
 */
export function PickingPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.picking, serialize(params), refresh)
  const [ticked, setTicked] = useState<Set<string>>(new Set())
  const [making, setMaking] = useState(false)
  const [note, setNote] = useState('')
  const tick = (ids: string[], on: boolean) => setTicked((t) => { const n = new Set(t); ids.forEach((id) => (on ? n.add(id) : n.delete(id))); return n })
  const picked = data?.waiting.filter((w) => ticked.has(w.id)) ?? []
  return (
    <div className={page.page}>
      <PageHead title="Pick lists" hint="Gather several orders in one walk through the store, bin by bin; pack them; deliver each with its invoice." />
      <div className={s.bar} style={{ alignItems: 'flex-end' }}>
        {data && data.stores.length > 1 && <Choose label="Store" required options={data.stores} value={data.store ?? ''} onChange={(v) => { setTicked(new Set()); set({ store: v, page: '' }) }} />}
        <span className={s.grow} />
        <Button appearance="primary" icon={<ClipboardTaskRegular />} disabled={picked.length === 0} onClick={() => { setNote(''); setMaking(true) }}>
          {picked.length ? `Make pick list (${picked.length})` : 'Make pick list'}
        </Button>
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {data && data.stores.length === 0 && <MessageBar intent="info" style={{ marginBottom: 12 }}><MessageBarBody>No store here has Retail & Wholesale switched on where you may deliver.</MessageBarBody></MessageBar>}

      <Panel title="Waiting to be picked" about="Confirmed orders, oldest first. Stock is shared out in this order, after what open pick lists already hold.">
        <DataTable<PickWaiting> label="Orders waiting" rows={data?.waiting ?? []} sort="since" dir="asc" loading={loading} onSort={() => {}} selected={ticked} onSelect={tick}
          empty="Nothing is waiting. Confirmed orders from this store appear here."
          onOpen={(r) => tick([r.id], !ticked.has(r.id))}
          columns={[
            { key: 'order', label: 'Order', render: (r) => <><Link onClick={(e) => { e.stopPropagation(); navigate(`/office/customer-orders/${r.id}`) }}>{r.order}</Link>
              {r.backorder && <Text size={200} block className={s.muted}>back-order</Text>}</> },
            { key: 'customer', label: 'Customer', render: (r) => r.customer ?? '—' },
            { key: 'since', label: 'Confirmed', render: (r) => when(r.since) },
            { key: 'lines', label: 'Lines', end: true, render: (r) => r.lines },
            { key: 'value', label: 'Still to deliver', end: true, render: (r) => money(r.value, r.currency, r.exponent) },
            { key: 'stock', label: 'Stock', render: (r) => <Badge appearance="tint" color={STOCK[r.stock][1] === 'subtle' ? 'subtle' : STOCK[r.stock][1]}>{STOCK[r.stock][0]}</Badge> },
          ]} />
      </Panel>

      <Panel title="Pick lists" actions={<div className={s.actions}>{SHOW.map(([v, l]) => (
        <ToggleButton key={v} size="small" checked={(data?.show ?? 'open') === v} onClick={() => set({ show: v === 'open' ? '' : v, page: '' })}>{l}</ToggleButton>))}</div>}>
        <DataTable<PickListRow> label="Pick lists" rows={data?.lists ?? []} sort="created" dir="desc" loading={loading} onSort={() => {}} empty="No pick lists here."
          onOpen={(r) => navigate(`/office/wholesale/pick-lists/${r.id}`)}
          columns={[
            { key: 'number', label: 'Pick list', render: (r) => <span style={{ fontFamily: 'monospace' }}>{r.number}</span> },
            { key: 'status', label: 'Status', render: (r) => <ToneBadge tone={r.tone} label={r.status_label} /> },
            { key: 'orders', label: 'Orders', end: true, render: (r) => r.orders },
            { key: 'lines', label: 'Lines', end: true, render: (r) => r.lines },
            { key: 'packages', label: 'Packages', end: true, render: (r) => r.packages || '—' },
            { key: 'by', label: 'Made by', render: (r) => <>{r.created_by}<Text size={200} block className={s.muted}>{when(r.created_at)}</Text></> },
          ]} />
        {data && data.total > 0 && <Pager page={data.page} per={data.per} total={data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(p) => set({ per: String(p) })} />}
      </Panel>

      {making && data?.store && (
        <Ask title="Make a pick list" go="Make pick list" ready={picked.length > 0} onClose={() => setMaking(false)}
          run={() => api.makePickList(data.store!, picked.map((p) => p.id), note).then((r) => { setMaking(false); setTicked(new Set()); setRefresh((n) => n + 1); navigate(`/office/wholesale/pick-lists/${r.id}`) })}>
          <Text block style={{ marginBottom: 8 }}>{picked.map((p) => p.order).join(', ')}. The list takes what is in stock now, bin by bin; the rest stays on the orders as back-orders.</Text>
          <TextField label="Note for the picker" maxLength={255} value={note} onChange={setNote} placeholder="e.g. truck leaves at 2" />
        </Ask>
      )}
    </div>
  )
}
