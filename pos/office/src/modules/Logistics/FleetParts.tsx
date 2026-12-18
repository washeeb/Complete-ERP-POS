import { Text } from '@fluentui/react-components'
import { useState } from 'react'
import { api, type LogArchive, type LogVehicleList, type LogVehicleValues } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, TextField, useFieldStyles } from '../../form/Fields'
import { ToneBadge, useProcStyles } from '../../pages/ProcurementParts'

/** What Logistics' vehicle and courier pages share. */
export const day = (d: string) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
export const km = (n: number | null) => (n === null ? '—' : `${n.toLocaleString('en-GB')} km`)

type Saved = (x: { id?: string; message: string }) => void

/** From and to, for what the figures on the page cover (this month to begin with). */
export function Period({ from, to, set }: { from: string; to: string; set: (p: Record<string, string>) => void }) {
  return (
    <>
      <TextField label="From" type="date" value={from} onChange={(v) => v && set({ from: v })} />
      <TextField label="To" type="date" value={to} onChange={(v) => v && set({ to: v })} />
    </>
  )
}

export function PaperBadge({ state, on }: { state: string; on: string }) {
  if (state === 'expired') return <ToneBadge tone="danger" label={`Ended ${day(on)}`} />
  if (state === 'soon') return <ToneBadge tone="warning" label={`Ends ${day(on)}`} />
  return <Text size={200}>{state === 'old' ? 'Renewed' : `Until ${day(on)}`}</Text>
}

export function VehicleAsk({ id, start, m, onClose, onDone }: { id: string | null; start: LogVehicleValues; m: Pick<LogVehicleList, 'branches' | 'kinds' | 'fuels' | 'assets'>; onClose: () => void; onDone: Saved }) {
  const f = useFieldStyles()
  const [v, setV] = useState(start)
  const put = (k: keyof LogVehicleValues) => (x: string) => setV((o) => ({ ...o, [k]: x }))
  return (
    <Ask title={id ? `Change ${start.reg_no}` : 'New vehicle'} go="Save" width={640} ready={v.reg_no.trim() !== '' && !!v.branch_id} onClose={onClose} run={() => api.saveLogVehicle(id, v).then(onDone)}>
      <div className={f.grid}>
        <Choose label="Branch" required disabled={!!id} options={m.branches} value={v.branch_id} onChange={put('branch_id')} />
        <TextField label="Registration number" required maxLength={30} placeholder="M-24-GR 1234" value={v.reg_no} onChange={put('reg_no')} />
        <TextField label="Name" hint="What your people call it, if anything." maxLength={80} placeholder="Blue Boxer" value={v.name} onChange={put('name')} />
        <Choose label="What it is" required options={m.kinds} value={v.kind} onChange={put('kind')} />
        <Choose label="Runs on" required options={m.fuels} value={v.fuel} onChange={put('fuel')} />
        <TextField label="Kilometres on the clock" type="number" min={0} step="1" value={v.odometer_km} onChange={put('odometer_km')} />
        {m.assets.length > 0 && <Choose className={f.spanAll} label="Its equipment record" hint="In the service desk. Its servicing then counts in the cost, and servicing by kilometres comes due by itself." options={m.assets} value={v.asset_id} onChange={put('asset_id')} />}
      </div>
    </Ask>
  )
}

export function ArchiveAsk({ what, row, name, about, onClose, onDone }: { what: 'vehicles' | 'couriers'; row: LogArchive & { id: string }; name: string; about: string; onClose: () => void; onDone: Saved }) {
  const s = useProcStyles()
  const [why, setWhy] = useState('')
  return (
    <Ask title={row.archived ? `Restore ${name}?` : `Archive ${name}?`} go={row.archived ? 'Restore' : 'Archive'} ready={row.archived || why.trim().length >= 3} onClose={onClose}
      run={() => api.logArchive(what, row.id, row.archived, why).then(onDone)}>
      <div className={s.one}>
        <Text>{row.archived ? 'New runs can use it again.' : about}</Text>
        {!row.archived && <TextField label="Why" required maxLength={255} value={why} onChange={setWhy} />}
      </div>
    </Ask>
  )
}
