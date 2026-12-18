import { Button, MessageBar, MessageBarBody, Spinner, Text } from '@fluentui/react-components'
import { useCallback, useEffect, useState } from 'react'
import { api, type LogPaper, type LogVehicleDetail } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, TextField, Toggle, useFieldStyles } from '../../form/Fields'
import { money } from '../../home/format'
import { BackLink } from '../../list/BackLink'
import { DataTable } from '../../list/DataTable'
import { Cards, usePageStyles } from '../../list/ListParts'
import { serialize, useQueryParams } from '../../list/query'
import { navigate } from '../../nav'
import { Fact, Panel, useProcStyles } from '../../pages/ProcurementParts'
import { ArchiveAsk, day, km, PaperBadge, Period, VehicleAsk } from './FleetParts'

const FUEL = { filled_on: '', litres: '', amount: '', odometer_km: '', own_money: false, note: '' }
const local = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

/** One vehicle: what it cost and per kilometre, its papers with their end dates, and its fuel. */
export function VehiclePage({ id, onTitle }: { id: string; onTitle: (t: string) => void }) {
  const page = usePageStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [params, set] = useQueryParams()
  const query = serialize(params)
  const [d, setD] = useState<LogVehicleDetail | null>(null)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [edit, setEdit] = useState(false)
  const [archive, setArchive] = useState(false)
  const [paper, setPaper] = useState<{ id: string | null; v: Record<'kind' | 'number' | 'starts_on' | 'expires_on' | 'cost', string> } | null>(null)
  const [fuel, setFuel] = useState<typeof FUEL | null>(null)
  const load = useCallback(() => {
    api.logVehicle(id, query).then((x) => { setD(x); setError(''); onTitle(x.reg_no) }).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)))
  }, [id, query, onTitle])
  useEffect(load, [load])
  if (!d) return <div className={page.page}>{error ? <MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar> : <Spinner label="Opening the vehicle…" />}</div>
  const m = (x: number | null) => (x === null ? '—' : money(x, d.currency, d.exponent))
  const finish = (x: { message: string }) => { setEdit(false); setArchive(false); setPaper(null); setFuel(null); setDone(x.message); load() }
  const change = (p: LogPaper | null) => {
    setDone('')
    setPaper({ id: p?.id ?? null, v: p ? { kind: p.kind, number: p.number ?? '', starts_on: p.starts, expires_on: p.expires, cost: p.cost_text } : { kind: 'insurance', number: '', starts_on: local(new Date()), expires_on: '', cost: '' } })
  }
  const c = d.cost
  return (
    <div className={page.page}>
      <BackLink onClick={() => navigate('/office/logistics/vehicles')}>Vehicles</BackLink>
      <div className={s.head}>
        <h1 className={s.title}>{d.reg_no}{d.name && <Text className={s.muted}>{d.name}</Text>}</h1>
        <div className={s.actions}>
          {!d.archived && <Button appearance="primary" onClick={() => { setDone(''); setFuel({ ...FUEL, filled_on: local(new Date()) }) }}>Add fuel</Button>}
          {d.can_change && !d.archived && <Button onClick={() => { setDone(''); setEdit(true) }}>Change</Button>}
          {(d.can_archive || d.can_restore) && <Button onClick={() => { setDone(''); setArchive(true) }}>{d.archived ? 'Restore' : 'Archive'}</Button>}
        </div>
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {d.archived && <MessageBar intent="info" style={{ marginBottom: 12 }}><MessageBarBody>{d.archived_note}</MessageBarBody></MessageBar>}
      <div className={s.bar}><Period from={d.from} to={d.to} set={set} /></div>
      <Cards items={[{ label: 'Cost per km', value: m(c.per_km) }, { label: 'Driven', value: c.km ? km(c.km) : '—' }, { label: 'Litres per 100 km', value: c.per_100 ?? '—' }, { label: 'Deliveries', value: c.deliveries }]} />
      <Panel title="What it cost" about={c.km ? undefined : 'The cost per kilometre shows once there are two fuel entries, so the distance is known.'}>
        <div className={s.facts}>
          <Fact label="Fuel">{m(c.fuel)}</Fact>
          <Fact label="Papers, for these days">{m(c.papers)}</Fact>
          <Fact label="Servicing">{d.asset ? m(c.service) : 'Not linked'}{d.asset && <Text size={200} block className={s.muted}>{d.asset.name} ({d.asset.number})</Text>}</Fact>
          <Fact label="Total">{m(c.total)}</Fact>
          <Fact label="Branch">{d.branch}</Fact>
          <Fact label="What it is">{d.kind_label}, {d.fuel_label.toLowerCase()}</Fact>
          <Fact label="On the clock">{km(d.km)}</Fact>
        </div>
      </Panel>
      <div style={{ height: 18 }} />
      <Panel title="Papers" about="You are told 30 days before one ends, and when it has ended. Renewed? Add the new one; the old one stays on file."
        actions={d.can_change && !d.archived && <Button onClick={() => change(null)}>Add a paper</Button>}>
        <DataTable<LogPaper> label="Papers" rows={d.papers} sort="expires" dir="desc" loading={false} empty="No papers on file yet." onSort={() => undefined} onOpen={(p) => d.can_change && !d.archived && change(p)}
          columns={[
            { key: 'kind', label: 'Paper', render: (p) => <Text weight="semibold">{p.kind_label}</Text> },
            { key: 'number', label: 'Number', render: (p) => p.number ?? '—' },
            { key: 'starts', label: 'From', render: (p) => day(p.starts) },
            { key: 'expires', label: 'Ends', render: (p) => <PaperBadge state={p.state} on={p.expires} /> },
            { key: 'cost', label: 'Cost', end: true, render: (p) => (p.cost ? m(p.cost) : '—') },
          ]} />
      </Panel>
      <div style={{ height: 18 }} />
      <Panel title="Fuel">
        <DataTable<LogVehicleDetail['logs'][number]> label="Fuel" rows={d.logs} sort="day" dir="desc" loading={false} empty="No fuel in these days." onSort={() => undefined} onOpen={() => undefined}
          columns={[
            { key: 'day', label: 'Day', render: (l) => day(l.day) },
            { key: 'litres', label: 'Litres', end: true, render: (l) => l.litres },
            { key: 'amount', label: 'Amount', end: true, render: (l) => m(l.amount) },
            { key: 'km', label: 'On the clock', end: true, render: (l) => km(l.km) },
            { key: 'by', label: 'By', render: (l) => <>{l.by}{(l.own || l.note) && <Text size={200} block className={s.muted}>{[l.own ? 'own money, expense claim' : null, l.note].filter(Boolean).join(' · ')}</Text>}</> },
          ]} />
      </Panel>
      {edit && <VehicleAsk id={d.id} m={d} start={d.values} onClose={() => setEdit(false)} onDone={finish} />}
      {archive && <ArchiveAsk what="vehicles" row={d} name={d.reg_no} about="New runs can no longer use it and its papers are not watched. What it did and cost stays." onClose={() => setArchive(false)} onDone={finish} />}
      {paper && (
        <Ask title={paper.id ? 'Change the paper' : 'Add a paper'} go="Save" width={600} ready={!!paper.v.kind && !!paper.v.starts_on && !!paper.v.expires_on} onClose={() => setPaper(null)} run={() => api.saveLogPaper(d.id, paper.id, paper.v).then(finish)}>
          <div className={f.grid}>
            <Choose label="Paper" required options={d.paper_kinds} value={paper.v.kind} onChange={(x) => setPaper({ ...paper, v: { ...paper.v, kind: x } })} />
            <TextField label="Number" maxLength={80} value={paper.v.number} onChange={(x) => setPaper({ ...paper, v: { ...paper.v, number: x } })} />
            <TextField label="From" type="date" required value={paper.v.starts_on} onChange={(x) => setPaper({ ...paper, v: { ...paper.v, starts_on: x } })} />
            <TextField label="Ends on" type="date" required value={paper.v.expires_on} onChange={(x) => setPaper({ ...paper, v: { ...paper.v, expires_on: x } })} />
            <TextField label={`Cost (${d.currency})`} hint="Spread over the days it covers." value={paper.v.cost} onChange={(x) => setPaper({ ...paper, v: { ...paper.v, cost: x } })} />
          </div>
        </Ask>
      )}
      {fuel && (
        <Ask title={`Fuel for ${d.reg_no}`} go="Save" width={600} ready={!!fuel.filled_on && Number(fuel.litres) > 0 && !!fuel.amount && Number(fuel.odometer_km) > 0} onClose={() => setFuel(null)} run={() => api.saveLogFuel(d.id, fuel).then(finish)}>
          <div className={f.grid}>
            <TextField label="Day" type="date" required value={fuel.filled_on} onChange={(x) => setFuel({ ...fuel, filled_on: x })} />
            <TextField label="Litres" type="number" min={0} step="0.01" required value={fuel.litres} onChange={(x) => setFuel({ ...fuel, litres: x })} />
            <TextField label={`Amount (${d.currency})`} required value={fuel.amount} onChange={(x) => setFuel({ ...fuel, amount: x })} />
            <TextField label="Kilometres on the clock" type="number" min={1} step="1" required hint={d.km ? `Last reading: ${km(d.km)}` : undefined} value={fuel.odometer_km} onChange={(x) => setFuel({ ...fuel, odometer_km: x })} />
            <TextField className={f.spanAll} label="Note" maxLength={255} value={fuel.note} onChange={(x) => setFuel({ ...fuel, note: x })} />
            <Toggle className={f.spanAll} label="I paid with my own money" hint="Makes an expense claim, to be approved and paid back. Leave it off for company money: record that payment where you record your other payments." value={fuel.own_money} onChange={(x) => setFuel({ ...fuel, own_money: x })} />
          </div>
        </Ask>
      )}
    </div>
  )
}
