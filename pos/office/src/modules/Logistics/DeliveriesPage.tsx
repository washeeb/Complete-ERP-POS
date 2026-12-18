import { MessageBar, MessageBarBody, SearchBox, Text } from '@fluentui/react-components'
import { useState } from 'react'
import { api, type LogJob } from '../../api'
import { money } from '../../home/format'
import { DataTable, Pager } from '../../list/DataTable'
import { PageHead, usePageStyles, when } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useDebounced, useList } from '../../list/useList'
import { navigate } from '../../nav'
import { Pick } from '../../pages/CrmLeadsPage'
import { ToneBadge, useProcStyles } from '../../pages/ProcurementParts'

/** Logistics → Deliveries: every delivery, past and present; a row opens it with its proof. */
export function DeliveriesPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const { data, loading, error } = useList(api.logJobs, serialize(params))
  const [q, setQ] = useState(str(params, 'q'))
  useDebounced(q, (v) => { if (v !== str(params, 'q')) set({ q: v }) })
  return (
    <div className={page.page}>
      <PageHead title="Deliveries" hint="Every delivery, with who received it and the proof." />
      <div className={s.bar}>
        <SearchBox className={s.search} placeholder="Number, order, name, phone or address" value={q} onChange={(_, d) => setQ(d.value)} aria-label="Search deliveries" />
        <Pick label="Status" any="Any status" options={data?.statuses ?? []} value={str(params, 'status')} onChange={(v) => set({ status: v })} />
        <Pick label="Rider" any="Any rider" options={data?.riders ?? []} value={str(params, 'rider')} onChange={(v) => set({ rider: v })} />
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      <DataTable<LogJob> label="Deliveries" rows={data?.rows ?? []} sort="created" dir="desc" loading={loading} empty="No deliveries yet. Add one from Dispatch." onSort={() => undefined}
        onOpen={(r) => navigate(`/office/logistics/deliveries/${r.id}`)}
        columns={[
          { key: 'number', label: 'Delivery', render: (r) => <><Text font="monospace" size={200}>{r.number}</Text>{r.source && <Text size={200} block className={s.muted}>{r.source}</Text>}</> },
          { key: 'contact', label: 'To', render: (r) => <><Text weight="semibold">{r.contact}</Text><Text size={200} block className={s.muted}>{r.address}</Text></> },
          { key: 'zone', label: 'Zone', render: (r) => r.zone ?? '—' },
          { key: 'rider', label: 'Rider', render: (r) => r.rider ?? '—' },
          { key: 'promised', label: 'Promised', render: (r) => when(r.promised) },
          { key: 'done', label: 'Done', render: (r) => when(r.done) },
          { key: 'collected', label: 'Collected', end: true, render: (r) => (data && r.collected > 0 ? money(r.collected, data.currency, data.exponent) : '—') },
          { key: 'status', label: 'Status', render: (r) => <ToneBadge tone={r.tone} label={r.status_label} /> },
        ]} />
      {data && <Pager page={data.page} per={data.per} total={data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(n) => set({ per: String(n) })} />}
    </div>
  )
}
