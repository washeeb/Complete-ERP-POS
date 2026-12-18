import { Button, MessageBar, MessageBarBody, Text } from '@fluentui/react-components'
import { useState } from 'react'
import { api, type LogRun } from '../../api'
import { money } from '../../home/format'
import { DataTable, Pager } from '../../list/DataTable'
import { PageHead, usePageStyles, when } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { Pick } from '../../pages/CrmLeadsPage'
import { ToneBadge, useProcStyles } from '../../pages/ProcurementParts'
import { SettleAsk } from './RunParts'

/** Logistics → Runs: each rider's trips, what they delivered and the cash they handed in. */
export function RunsPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.logRuns, serialize(params), refresh)
  const [settle, setSettle] = useState<LogRun | null>(null)
  const [done, setDone] = useState('')
  const m = (x: number | null) => (x === null || !data ? '—' : money(x, data.currency, data.exponent))
  return (
    <div className={page.page}>
      <PageHead title="Runs" hint="Each rider's trips, what they delivered and the cash they handed in." />
      <div className={s.bar}>
        <Pick label="Status" any="Any status" options={data?.statuses ?? []} value={str(params, 'status')} onChange={(v) => set({ status: v })} />
        <Pick label="Rider" any="Any rider" options={data?.riders ?? []} value={str(params, 'rider')} onChange={(v) => set({ rider: v })} />
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <DataTable<LogRun> label="Runs" rows={data?.rows ?? []} sort="created" dir="desc" loading={loading} empty="No runs yet. Plan one on Dispatch." onSort={() => undefined} onOpen={() => undefined}
        columns={[
          { key: 'number', label: 'Run', render: (r) => <Text font="monospace" size={200}>{r.number}</Text> },
          { key: 'rider', label: 'Rider', render: (r) => <><Text weight="semibold">{r.rider}</Text>{r.vehicle && <Text size={200} block className={s.muted}>{r.vehicle}</Text>}</> },
          { key: 'started', label: 'Left', render: (r) => when(r.started) },
          { key: 'finished', label: 'Finished', render: (r) => when(r.finished) },
          { key: 'stops', label: 'Delivered', end: true, render: (r) => `${r.delivered} of ${r.stops}` },
          { key: 'expected', label: 'Cash collected', end: true, render: (r) => m(r.cash_expected) },
          { key: 'counted', label: 'Handed in', end: true, render: (r) => <>{m(r.cash_counted)}{r.settled_by && <Text size={200} block className={s.muted}>{r.settled_by}</Text>}</> },
          { key: 'status', label: 'Status', render: (r) => <ToneBadge tone={r.tone} label={r.status_label} /> },
          { key: 'act', label: '', render: (r) => r.can_settle && <Button size="small" onClick={() => setSettle(r)}>Count the cash</Button> },
        ]} />
      {data && <Pager page={data.page} per={data.per} total={data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(n) => set({ per: String(n) })} />}
      {settle && data && <SettleAsk run={settle} m={data} onClose={() => setSettle(null)} onDone={(x) => { setSettle(null); setDone(x); setRefresh((n) => n + 1) }} />}
    </div>
  )
}
