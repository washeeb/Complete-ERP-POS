import { Button, MessageBar, MessageBarBody, Text } from '@fluentui/react-components'
import { AddRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type LogSlotValues, type LogZoneList } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, ChooseMany, Tags, TextField, Toggle, useFieldStyles } from '../../form/Fields'
import { DataTable } from '../../list/DataTable'
import { PageHead, usePageStyles } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { ShowFilter, Status } from '../../pages/CompanyParts'
import { Panel, useProcStyles } from '../../pages/ProcurementParts'

type Row = LogZoneList['rows'][number]

/** Logistics → Delivery zones: the areas each branch delivers to. An address that names one of its places gets the zone by itself. */
export function ZonesPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.logZones, serialize(params), refresh)
  const [edit, setEdit] = useState<{ id: string | null; v: Row['values'] } | null>(null)
  const [slot, setSlot] = useState<{ id: string | null; v: LogSlotValues } | null>(null)
  const [archive, setArchive] = useState<Row | null>(null)
  const [why, setWhy] = useState('')
  const [done, setDone] = useState('')
  const finish = (x: { message: string }) => { setEdit(null); setSlot(null); setArchive(null); setDone(x.message); setRefresh((n) => n + 1) }
  return (
    <div className={page.page}>
      <PageHead title="Delivery zones" hint="The areas each branch delivers to, what it costs and how long it usually takes. An address naming one of the places gets the zone by itself." />
      <div className={s.bar}>
        <ShowFilter value={str(params, 'show')} onChange={(v) => set({ show: v })} />
        <span className={s.grow} />
        {data?.can_create && <Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setEdit({ id: null, v: { branch_id: data.branches[0]?.id ?? '', name: '', areas: [], minutes: '', fee: '', free_over: '' } }) }}>New zone</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {data && !data.fee_ready && data.rows.some((r) => r.values.fee) && (
        <MessageBar intent="warning" style={{ marginBottom: 12 }}><MessageBarBody>The online shop cannot charge these fees yet: create a "Delivery" product that does not track stock, then enter its SKU in Settings → Logistics.</MessageBarBody></MessageBar>)}
      <DataTable<Row> label="Delivery zones" rows={data?.rows ?? []} sort="name" dir="asc" loading={loading} empty="No zones yet. Deliveries work without them; zones add the promised time." onSort={() => undefined}
        onOpen={(r) => data?.can_create && !r.archived && setEdit({ id: r.id, v: { ...r.values } })}
        columns={[
          { key: 'name', label: 'Zone', render: (r) => <Text weight="semibold">{r.name}</Text> },
          { key: 'branch', label: 'Branch', render: (r) => r.branch },
          { key: 'areas', label: 'Places', render: (r) => r.values.areas.join(', ') || '—' },
          { key: 'fee', label: `Fee${data ? ` (${data.currency})` : ''}`, end: true, render: (r) => <>{r.values.fee || 'Free'}{r.values.fee && r.values.free_over && <Text size={200} block className={s.muted}>free from {r.values.free_over}</Text>}</> },
          { key: 'minutes', label: 'Usual time', end: true, render: (r) => (r.values.minutes ? `${r.values.minutes} min` : '—') },
          { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
          { key: 'act', label: '', render: (r) => (r.can_archive || r.can_restore) && (
            <Button size="small" appearance="subtle" onClick={(e) => { e.stopPropagation(); setWhy(''); setArchive(r) }}>{r.archived ? 'Restore' : 'Archive'}</Button>) },
        ]} />
      <div style={{ height: 18 }} />
      <Panel title="Delivery times" about="Times customers can choose in your online shop. Without any, they order and you call them."
        actions={data?.can_create && <Button icon={<AddRegular />} onClick={() => { setDone(''); setSlot({ id: null, v: { branch_id: data.branches[0]?.id ?? '', days: ['1', '2', '3', '4', '5'], starts_at: '14:00', ends_at: '16:00', cutoff_minutes: '60', capacity: '', is_active: true } }) }}>New time</Button>}>
        <DataTable<LogZoneList['slots'][number]> label="Delivery times" rows={data?.slots ?? []} sort="time" dir="asc" loading={loading} empty="No delivery times yet." onSort={() => undefined} onOpen={(r) => setSlot({ id: r.id, v: { ...r.values } })}
          columns={[
            { key: 'time', label: 'Time', render: (r) => <Text weight="semibold">{r.values.starts_at} to {r.values.ends_at}</Text> },
            { key: 'branch', label: 'Branch', render: (r) => r.branch },
            { key: 'days', label: 'Days', render: (r) => r.days },
            { key: 'capacity', label: 'Most deliveries', end: true, render: (r) => r.values.capacity || 'No limit' },
            { key: 'cutoff', label: 'Order before', end: true, render: (r) => `${r.values.cutoff_minutes} min` },
            { key: 'on', label: 'Offered', render: (r) => (r.values.is_active ? 'Yes' : 'No') },
          ]} />
      </Panel>
      {slot && data && (
        <Ask title={slot.id ? 'Change the delivery time' : 'New delivery time'} go="Save" width={600} ready={!!slot.v.branch_id && slot.v.days.length > 0 && !!slot.v.starts_at && !!slot.v.ends_at} onClose={() => setSlot(null)} run={() => api.saveLogSlot(slot.id, slot.v).then(finish)}>
          <div className={f.grid}>
            <Choose label="Branch" required disabled={!!slot.id} options={data.branches} value={slot.v.branch_id} onChange={(x) => setSlot({ ...slot, v: { ...slot.v, branch_id: x } })} />
            <ChooseMany label="Days" options={data.days} value={slot.v.days} onChange={(x) => setSlot({ ...slot, v: { ...slot.v, days: x } })} />
            <TextField label="From" type="time" required value={slot.v.starts_at} onChange={(x) => setSlot({ ...slot, v: { ...slot.v, starts_at: x } })} />
            <TextField label="To" type="time" required value={slot.v.ends_at} onChange={(x) => setSlot({ ...slot, v: { ...slot.v, ends_at: x } })} />
            <TextField label="Order at least this long before (minutes)" type="number" min={0} step="1" value={slot.v.cutoff_minutes} onChange={(x) => setSlot({ ...slot, v: { ...slot.v, cutoff_minutes: x } })} />
            <TextField label="Most deliveries" hint="Empty: no limit. A full time is no longer offered." type="number" min={1} step="1" value={slot.v.capacity} onChange={(x) => setSlot({ ...slot, v: { ...slot.v, capacity: x } })} />
            <Toggle className={f.spanAll} label="Offer it to customers" value={slot.v.is_active} onChange={(x) => setSlot({ ...slot, v: { ...slot.v, is_active: x } })} />
          </div>
        </Ask>
      )}
      {edit && data && (
        <Ask title={edit.id ? `Change ${edit.v.name}` : 'New zone'} go="Save" width={600} ready={edit.v.name.trim() !== '' && !!edit.v.branch_id} onClose={() => setEdit(null)} run={() => api.saveLogZone(edit.id, edit.v).then(finish)}>
          <div className={f.grid}>
            <Choose label="Branch" required disabled={!!edit.id} options={data.branches} value={edit.v.branch_id} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, branch_id: x } })} />
            <TextField label="Zone" required maxLength={80} placeholder="East Legon" value={edit.v.name} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, name: x } })} />
            <Tags className={f.spanAll} label="Places in it" hint="Names people write in their address: press Enter after each." value={edit.v.areas} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, areas: x } })} placeholder="Adjiringanor" />
            <TextField label={`Delivery fee (${data.currency})`} hint="Empty: free. Charged in the online shop." value={edit.v.fee} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, fee: x } })} />
            <TextField label={`Free from this much of goods (${data.currency})`} hint="Empty: the fee always applies." value={edit.v.free_over} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, free_over: x } })} />
            <TextField label="Usual time to the door (minutes)" type="number" min={1} step="1" value={edit.v.minutes} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, minutes: x } })} />
          </div>
        </Ask>
      )}
      {archive && (
        <Ask title={archive.archived ? `Restore ${archive.name}?` : `Archive ${archive.name}?`} go={archive.archived ? 'Restore' : 'Archive'} ready={archive.archived || why.trim().length >= 3} onClose={() => setArchive(null)}
          run={() => api.logZoneArchive(archive.id, archive.archived, why).then(finish)}>
          <div className={s.one}>
            <Text>{archive.archived ? 'New deliveries can get it again.' : 'New deliveries no longer get it. Past deliveries keep it.'}</Text>
            {!archive.archived && <TextField label="Why" required maxLength={255} value={why} onChange={setWhy} />}
          </div>
        </Ask>
      )}
    </div>
  )
}
