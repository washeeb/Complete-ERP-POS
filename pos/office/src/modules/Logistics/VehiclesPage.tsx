import { Button, MessageBar, MessageBarBody, Text } from '@fluentui/react-components'
import { AddRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type LogVehicle } from '../../api'
import { money } from '../../home/format'
import { DataTable } from '../../list/DataTable'
import { PageHead, usePageStyles } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { navigate } from '../../nav'
import { ShowFilter, Status } from '../../pages/CompanyParts'
import { useProcStyles } from '../../pages/ProcurementParts'
import { km, PaperBadge, Period, VehicleAsk } from './FleetParts'

/** Logistics → Vehicles: what delivers, whose papers are ending, and what a kilometre costs. */
export function VehiclesPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const { data, loading, error } = useList(api.logVehicles, serialize(params), 0)
  const [adding, setAdding] = useState(false)
  const m = (x: number | null) => (x === null || !data ? '—' : money(x, data.currency, data.exponent))
  return (
    <div className={page.page}>
      <PageHead title="Vehicles" hint="What delivers, the papers that are ending, and what each kilometre costs." />
      <div className={s.bar} style={{ alignItems: 'flex-end' }}>
        <ShowFilter value={str(params, 'show')} onChange={(v) => set({ show: v })} />
        {data && <Period from={data.from} to={data.to} set={set} />}
        <span className={s.grow} />
        {data?.can_change && <Button appearance="primary" icon={<AddRegular />} onClick={() => setAdding(true)}>New vehicle</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      <DataTable<LogVehicle> label="Vehicles" rows={data?.rows ?? []} sort="reg" dir="asc" loading={loading} empty="No vehicles yet. Add one to be reminded of its papers and to see what it costs." onSort={() => undefined}
        onOpen={(r) => navigate(`/office/logistics/vehicles/${r.id}?from=${data!.from}&to=${data!.to}`)}
        columns={[
          { key: 'reg', label: 'Vehicle', render: (r) => <><Text weight="semibold">{r.reg_no}</Text><Text size={200} block className={s.muted}>{[r.name, r.kind_label].filter(Boolean).join(' · ')}</Text></> },
          { key: 'branch', label: 'Branch', render: (r) => r.branch },
          { key: 'paper', label: 'Next paper', render: (r) => (r.next_paper ? <><Text block>{r.next_paper.label}</Text><PaperBadge state={r.next_paper.state} on={r.next_paper.on} /></> : 'None on file') },
          { key: 'clock', label: 'On the clock', end: true, render: (r) => km(r.km) },
          { key: 'km', label: 'Driven', end: true, render: (r) => (r.cost.km ? km(r.cost.km) : '—') },
          { key: 'done', label: 'Deliveries', end: true, render: (r) => r.cost.deliveries },
          { key: 'cost', label: 'Cost', end: true, render: (r) => m(r.cost.total) },
          { key: 'perkm', label: 'Per km', end: true, render: (r) => m(r.cost.per_km) },
          { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
        ]} />
      {adding && data && <VehicleAsk id={null} m={data} start={{ branch_id: data.branches[0]?.id ?? '', reg_no: '', name: '', kind: 'motorbike', fuel: 'petrol', asset_id: '', odometer_km: '' }}
        onClose={() => setAdding(false)} onDone={(x) => navigate(`/office/logistics/vehicles/${x.id}`)} />}
    </div>
  )
}
