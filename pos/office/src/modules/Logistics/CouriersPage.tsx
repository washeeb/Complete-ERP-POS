import { Button, MessageBar, MessageBarBody, Text } from '@fluentui/react-components'
import { AddRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type LogCourier, type LogCourierValues } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, TextField, useFieldStyles } from '../../form/Fields'
import { SearchPicker } from '../../form/SearchPicker'
import { money } from '../../home/format'
import { DataTable } from '../../list/DataTable'
import { PageHead, usePageStyles } from '../../list/ListParts'
import { serialize, str, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { ShowFilter, Status } from '../../pages/CompanyParts'
import { useProcStyles } from '../../pages/ProcurementParts'
import { ArchiveAsk, Period } from './FleetParts'

/** Logistics → Couriers: outside people who deliver for a charge, and what they should have billed, to check their bill against. */
export function CouriersPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.logCouriers, serialize(params), refresh)
  const [edit, setEdit] = useState<{ id: string | null; supplier: string | null; v: LogCourierValues } | null>(null)
  const [archive, setArchive] = useState<LogCourier | null>(null)
  const [done, setDone] = useState('')
  const finish = (x: { message: string }) => { setEdit(null); setArchive(null); setDone(x.message); setRefresh((n) => n + 1) }
  const put = (k: keyof LogCourierValues) => (x: string) => setEdit((e) => e && { ...e, v: { ...e.v, [k]: x } })
  return (
    <div className={page.page}>
      <PageHead title="Couriers" hint="Outside people who deliver for you, what they charge, and what their bill for these days should come to." />
      <div className={s.bar} style={{ alignItems: 'flex-end' }}>
        <ShowFilter value={str(params, 'show')} onChange={(v) => set({ show: v })} />
        {data && <Period from={data.from} to={data.to} set={set} />}
        <span className={s.grow} />
        {data?.can_change && <Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setEdit({ id: null, supplier: null, v: { branch_id: data.branches[0]?.id ?? '', name: '', phone: '', charge: '', supplier_id: '' } }) }}>New courier</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <DataTable<LogCourier> label="Couriers" rows={data?.rows ?? []} sort="name" dir="asc" loading={loading} empty="No couriers yet. Add one to send goods with someone who is not your own rider." onSort={() => undefined}
        onOpen={(r) => { if (data?.can_change && !r.archived) { setDone(''); setEdit({ id: r.id, supplier: r.supplier, v: { ...r.values } }) } }}
        columns={[
          { key: 'name', label: 'Courier', render: (r) => <><Text weight="semibold">{r.name}</Text>{r.values.phone && <Text size={200} block className={s.muted}>{r.values.phone}</Text>}</> },
          { key: 'branch', label: 'Branch', render: (r) => r.branch },
          { key: 'supplier', label: 'Bills as', render: (r) => r.supplier ?? '—' },
          { key: 'charge', label: `Charge each${data ? ` (${data.currency})` : ''}`, end: true, render: (r) => r.values.charge || '—' },
          { key: 'sent', label: 'Delivered', end: true, render: (r) => (r.sent ? `${r.delivered} of ${r.sent}` : '—') },
          { key: 'charges', label: 'Should bill', end: true, render: (r) => money(r.charges, data!.currency, data!.exponent) },
          { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
          { key: 'act', label: '', render: (r) => (r.can_archive || r.can_restore) && (
            <Button size="small" appearance="subtle" onClick={(e) => { e.stopPropagation(); setDone(''); setArchive(r) }}>{r.archived ? 'Restore' : 'Archive'}</Button>) },
        ]} />
      {edit && data && (
        <Ask title={edit.id ? `Change ${edit.v.name}` : 'New courier'} go="Save" width={600} ready={edit.v.name.trim() !== '' && !!edit.v.branch_id} onClose={() => setEdit(null)} run={() => api.saveLogCourier(edit.id, edit.v).then(finish)}>
          <div className={f.grid}>
            <Choose label="Branch" required disabled={!!edit.id} options={data.branches} value={edit.v.branch_id} onChange={put('branch_id')} />
            <TextField label="Name" required maxLength={120} value={edit.v.name} onChange={put('name')} />
            <TextField label="Phone" maxLength={30} value={edit.v.phone} onChange={put('phone')} />
            <TextField label={`Charge for each delivery (${data.currency})`} hint="For every stop sent, delivered or not. Runs already planned keep their charge." value={edit.v.charge} onChange={put('charge')} />
            <SearchPicker label="Supplier who bills you" value={edit.v.supplier_id} text={edit.supplier} placeholder="Search suppliers" search={api.logSuppliers}
              onChange={(x) => setEdit({ ...edit, supplier: x?.label ?? null, v: { ...edit.v, supplier_id: x?.id ?? '' } })} />
          </div>
        </Ask>
      )}
      {archive && <ArchiveAsk what="couriers" row={archive} name={archive.name} about="New runs can no longer use them. Past runs and charges stay." onClose={() => setArchive(null)} onDone={finish} />}
    </div>
  )
}
