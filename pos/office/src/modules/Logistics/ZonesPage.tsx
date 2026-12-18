import { Button, MessageBar, MessageBarBody, Text } from '@fluentui/react-components'
import { AddRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type LogZoneList } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, Tags, TextField, useFieldStyles } from '../../form/Fields'
import { DataTable } from '../../list/DataTable'
import { PageHead, usePageStyles } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { ShowFilter, Status } from '../../pages/CompanyParts'
import { useProcStyles } from '../../pages/ProcurementParts'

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
  const [archive, setArchive] = useState<Row | null>(null)
  const [why, setWhy] = useState('')
  const [done, setDone] = useState('')
  const finish = (x: { message: string }) => { setEdit(null); setArchive(null); setDone(x.message); setRefresh((n) => n + 1) }
  return (
    <div className={page.page}>
      <PageHead title="Delivery zones" hint="The areas each branch delivers to, and how long it usually takes. An address naming one of the places gets the zone by itself." />
      <div className={s.bar}>
        <ShowFilter value={str(params, 'show')} onChange={(v) => set({ show: v })} />
        <span className={s.grow} />
        {data?.can_create && <Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setEdit({ id: null, v: { branch_id: data.branches[0]?.id ?? '', name: '', areas: [], minutes: '' } }) }}>New zone</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <DataTable<Row> label="Delivery zones" rows={data?.rows ?? []} sort="name" dir="asc" loading={loading} empty="No zones yet. Deliveries work without them; zones add the promised time." onSort={() => undefined}
        onOpen={(r) => data?.can_create && !r.archived && setEdit({ id: r.id, v: { ...r.values } })}
        columns={[
          { key: 'name', label: 'Zone', render: (r) => <Text weight="semibold">{r.name}</Text> },
          { key: 'branch', label: 'Branch', render: (r) => r.branch },
          { key: 'areas', label: 'Places', render: (r) => r.values.areas.join(', ') || '—' },
          { key: 'minutes', label: 'Usual time', end: true, render: (r) => (r.values.minutes ? `${r.values.minutes} min` : '—') },
          { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
          { key: 'act', label: '', render: (r) => (r.can_archive || r.can_restore) && (
            <Button size="small" appearance="subtle" onClick={(e) => { e.stopPropagation(); setWhy(''); setArchive(r) }}>{r.archived ? 'Restore' : 'Archive'}</Button>) },
        ]} />
      {edit && data && (
        <Ask title={edit.id ? `Change ${edit.v.name}` : 'New zone'} go="Save" width={600} ready={edit.v.name.trim() !== '' && !!edit.v.branch_id} onClose={() => setEdit(null)} run={() => api.saveLogZone(edit.id, edit.v).then(finish)}>
          <div className={f.grid}>
            <Choose label="Branch" required disabled={!!edit.id} options={data.branches} value={edit.v.branch_id} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, branch_id: x } })} />
            <TextField label="Zone" required maxLength={80} placeholder="East Legon" value={edit.v.name} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, name: x } })} />
            <Tags className={f.spanAll} label="Places in it" hint="Names people write in their address: press Enter after each." value={edit.v.areas} onChange={(x) => setEdit({ ...edit, v: { ...edit.v, areas: x } })} placeholder="Adjiringanor" />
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
