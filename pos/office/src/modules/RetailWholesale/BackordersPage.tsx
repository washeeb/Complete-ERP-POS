import { Badge, Link, MessageBar, MessageBarBody, SearchBox, Text } from '@fluentui/react-components'
import { useEffect, useState } from 'react'
import { api, type BackorderRow } from '../../api'
import { Choose } from '../../form/Fields'
import { DataTable, Pager } from '../../list/DataTable'
import { PageHead, usePageStyles, when } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { navigate } from '../../nav'
import { useProcStyles } from '../../pages/ProcurementParts'

const CAN_GO: Record<BackorderRow['can_go'], [string, 'success' | 'warning' | 'subtle']> = {
  all: ['Can go now', 'success'], some: ['Part can go', 'warning'], none: ['Waiting for stock', 'subtle'],
}

/**
 * Wholesale → Back-orders: what partly delivered orders are still waiting for, oldest first, and whether the store has it
 * now. Pick it with the next pick list, or let the rest go on the order's page.
 */
export function BackordersPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const { data, loading, error } = useList(api.backorders, serialize(params))
  const [q, setQ] = useState(str(params, 'q'))
  useEffect(() => {
    const t = setTimeout(() => { if (q !== str(params, 'q')) set({ q, page: '' }) }, 300)
    return () => clearTimeout(t)
  }, [q]) // eslint-disable-line react-hooks/exhaustive-deps
  return (
    <div className={page.page}>
      <PageHead title="Back-orders" hint="What customers are still waiting for after a part delivery, and whether it is in stock now." />
      <div className={s.bar} style={{ alignItems: 'flex-end' }}>
        <SearchBox aria-label="Search" placeholder="Item, order or customer" value={q} onChange={(_, d) => setQ(d.value)} style={{ width: 240 }} />
        {data && data.stores.length > 1 && <Choose label="Store" options={data.stores} value={str(params, 'store')} onChange={(v) => set({ store: v, page: '' })} placeholder="All" />}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      <DataTable<BackorderRow> label="Back-orders" rows={data?.rows ?? []} sort="since" dir="asc" loading={loading} onSort={() => {}}
        empty="No back-orders. Every partly delivered order has been completed or let go." onOpen={(r) => navigate(`/office/customer-orders/${r.order_id}`)}
        columns={[
          { key: 'item', label: 'Item', render: (r) => <>{r.item}<Text size={200} block className={s.muted}>{r.unit}</Text></> },
          { key: 'order', label: 'Order', render: (r) => <>{r.order}<Text size={200} block className={s.muted}>
            {r.customer_open ? <Link onClick={(e) => { e.stopPropagation(); navigate(r.customer_open!) }}>{r.customer}</Link> : r.customer}</Text></> },
          { key: 'ordered', label: 'Ordered', end: true, render: (r) => r.ordered },
          { key: 'delivered', label: 'Delivered', end: true, render: (r) => r.delivered },
          { key: 'waiting', label: 'Waiting', end: true, render: (r) => <b>{r.waiting}</b> },
          { key: 'since', label: 'Last delivery', render: (r) => when(r.since) },
          { key: 'stock', label: 'In stock', end: true, render: (r) => <>{r.in_stock}<Text size={200} block align="end">
            <Badge appearance="tint" size="small" color={CAN_GO[r.can_go][1]}>{CAN_GO[r.can_go][0]}</Badge></Text></> },
        ]} />
      {data && data.total > 0 && <Pager page={data.page} per={data.per} total={data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(p) => set({ per: String(p) })} />}
    </div>
  )
}
