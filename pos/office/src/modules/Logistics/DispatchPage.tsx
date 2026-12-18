import { Button, Card, Checkbox, makeStyles, MessageBar, MessageBarBody, ProgressBar, Spinner, Text, tokens } from '@fluentui/react-components'
import { AddRegular, ArrowDownRegular, ArrowUpRegular, DismissRegular, SendRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type LogBoard, type LogJob, type LogRun } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, LongText, TextField, useFieldStyles } from '../../form/Fields'
import { SearchPicker, type Found } from '../../form/SearchPicker'
import { money } from '../../home/format'
import { Cards, PageHead, usePageStyles, when } from '../../list/ListParts'
import { serialize, useQueryParams } from '../../list/query'
import { useList } from '../../list/useList'
import { navigate } from '../../nav'
import { ToneBadge, useProcStyles } from '../../pages/ProcurementParts'
import { SettleAsk } from './RunParts'

const useStyles = makeStyles({
  board: { display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1fr)', gap: '16px', alignItems: 'start', '@media (max-width: 1000px)': { gridTemplateColumns: 'minmax(0, 1fr)' } },
  column: { display: 'grid', gap: '10px', minWidth: 0 },
  card: { padding: '12px 14px', border: `1px solid ${tokens.colorNeutralStroke2}`, gap: '6px' },
  late: { borderLeft: `4px solid ${tokens.colorPaletteRedBorderActive}` },
  row: { display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' },
  text: { flex: '1 1 180px', minWidth: 0, overflowWrap: 'anywhere' },
  stops: { margin: 0, paddingInlineStart: '20px', display: 'grid', gap: '4px' },
  empty: { color: tokens.colorNeutralForeground3, padding: '12px 2px' },
})

type Plan = { run: LogRun | null; rider: string; vehicleId: string; vehicle: string; note: string; jobs: LogJob[] }
type Errand = { contact_name: string; contact_phone: string; address: string; landmark: string; note: string; packages: string }
const ERRAND: Errand = { contact_name: '', contact_phone: '', address: '', landmark: '', note: '', packages: '1' }

/**
 * Logistics → Dispatch: what must go out today. Left, orders and deliveries not on a run yet; right, each rider's run
 * from planned to cash handed in. Tick deliveries, choose the rider and their order, and send them.
 */
export function DispatchPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const c = useStyles()
  const f = useFieldStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList<LogBoard>(api.logBoard, serialize(params), refresh)
  const [ticked, setTicked] = useState<string[]>([])
  const [plan, setPlan] = useState<Plan | null>(null)
  const [errand, setErrand] = useState<Errand | null>(null)
  const [send, setSend] = useState<{ row: LogBoard['orders'][number]; address: string; landmark: string; phone: string } | null>(null)
  const [note, setNote] = useState<{ found: Found | null; address: string } | null>(null)
  const [start, setStart] = useState<LogRun | null>(null)
  const [cancel, setCancel] = useState<LogRun | null>(null)
  const [settle, setSettle] = useState<LogRun | null>(null)
  const [why, setWhy] = useState('')
  const [route, setRoute] = useState('')
  const [done, setDone] = useState('')
  const finish = (message: string) => {
    setPlan(null); setErrand(null); setSend(null); setNote(null); setStart(null); setCancel(null); setSettle(null); setTicked([]); setDone(message); setRefresh((n) => n + 1)
  }
  if (!data) return <div className={page.page}><PageHead title="Dispatch" hint="Orders and deliveries to send, and each rider's run." />{error ? <MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar> : <Spinner label="Opening the board…" />}</div>
  const m = (x: number) => money(x, data.currency, data.exponent)
  const chosen = data.waiting.filter((j) => ticked.includes(j.id))
  const shift = (i: number, by: number) => plan && setPlan({ ...plan, jobs: plan.jobs.map((j, k, all) => (k === i ? all[i + by] : k === i + by ? all[i] : j)) })
  const carriers = [...data.riders, ...data.couriers.map((x) => ({ id: x.id, label: `${x.label} (courier)` }))]
  const openPlan = (p: Plan) => { setRoute(''); setPlan(p) }
  /** The shortest way round from what earlier deliveries taught; the person can still move a stop. */
  const suggest = (p: Plan) => api.logRoute(p.jobs.map((j) => j.id)).then((x) => {
    setPlan((now) => now && { ...now, jobs: [...now.jobs].sort((a, b) => x.ids.indexOf(a.id) - x.ids.indexOf(b.id)) })
    setRoute(x.known === p.jobs.length ? 'Nearest stops follow each other. The first stop stays first.' : x.known === 0 ? 'None of these addresses has been delivered to before, so only the zones could be used.'
      : `${x.known} of ${p.jobs.length} addresses are known from earlier deliveries. The others are next to stops of their zone.`)
  }).catch((e: unknown) => setRoute(e instanceof Error ? e.message : String(e)))
  const lapsed = data.vehicles.find((v) => v.id === plan?.vehicleId)?.expired ?? []
  const about = (j: LogJob) => (
    <div className={c.text}>
      <Text weight="semibold">{j.contact}</Text> <Text size={200} className={s.muted}>{j.source ?? j.number}</Text>
      <Text size={200} block>{j.address}{j.zone ? ` · ${j.zone}` : ''}</Text>
    </div>
  )
  return (
    <div className={page.page}>
      <PageHead title="Dispatch" hint="Orders and deliveries to send, and each rider's run." />
      <div className={s.bar}>
        {data.branches.length > 1 && <Choose label="Branch" options={data.branches} value={data.branch} onChange={(v) => { setTicked([]); set({ branch: v }) }} required />}
        <span className={s.grow} />
        {data.can.dispatch && <Button icon={<AddRegular />} onClick={() => setNote({ found: null, address: '' })}>From a delivery note</Button>}
        {data.can.dispatch && <Button icon={<AddRegular />} onClick={() => setErrand({ ...ERRAND })}>New errand</Button>}
        {data.can.dispatch && <Button appearance="primary" icon={<SendRegular />} disabled={chosen.length === 0} onClick={() => openPlan({ run: null, rider: '', vehicleId: '', vehicle: '', note: '', jobs: chosen })}>
          {chosen.length ? `Plan a run (${chosen.length})` : 'Plan a run'}</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {carriers.length === 0 && data.can.dispatch && <MessageBar intent="info" style={{ marginBottom: 12 }}><MessageBarBody>No riders at this branch yet: give someone the Delivery Rider role (Setup → Users), or add an outside courier (Logistics → Couriers).</MessageBarBody></MessageBar>}
      <Cards items={[{ label: 'To send', value: data.orders.length + data.waiting.length }, { label: 'Late', value: data.late, tone: data.late ? 'var(--zx-bad)' : undefined },
        { label: 'On the road', value: data.out }, { label: 'Runs with cash to count', value: data.cash, tone: data.cash ? 'var(--zx-warn)' : undefined }]} />
      <div style={{ height: 3, marginBottom: 8 }}>{loading && <ProgressBar aria-label="Refreshing" />}</div>
      <div className={c.board}>
        <section className={c.column} aria-label="To send">
          <h2 className={s.h2}>To send</h2>
          {data.orders.map((o) => (
            <Card key={o.id} className={c.card}>
              <div className={c.row}>
                <div className={c.text}><Text weight="semibold">{o.customer}</Text> <Text size={200} className={s.muted}>{o.number}</Text>
                  <Text size={200} block>{o.address || 'No address given'}</Text><Text size={200} block className={s.muted}>Ordered {when(o.placed)} · {o.paid ? 'paid' : `collect ${m(o.total)}`}</Text></div>
                {data.can.dispatch && <Button size="small" onClick={() => setSend({ row: o, address: o.address, landmark: '', phone: o.phone ?? '' })}>Deliver it</Button>}
              </div>
            </Card>
          ))}
          {data.waiting.map((j) => (
            <Card key={j.id} className={j.late ? `${c.card} ${c.late}` : c.card}>
              <div className={c.row}>
                {data.can.dispatch && <Checkbox aria-label={`Choose ${j.contact}`} checked={ticked.includes(j.id)} onChange={(_, d) => setTicked(d.checked ? [...ticked, j.id] : ticked.filter((x) => x !== j.id))} />}
                {about(j)}
                <Button size="small" appearance="subtle" onClick={() => navigate(`/office/logistics/deliveries/${j.id}`)}>Open</Button>
              </div>
              <Text size={200} className={s.muted}>{j.late ? 'Late: promised ' : j.promised ? 'Promised ' : 'No time promised'}{j.promised ? when(j.promised) : ''}{j.collect > 0 ? ` · collect ${m(j.collect)}` : ''}{j.attempts > 0 ? ` · tried ${j.attempts} time${j.attempts > 1 ? 's' : ''}` : ''}</Text>
            </Card>
          ))}
          {data.orders.length + data.waiting.length === 0 && <Text className={c.empty}>Nothing to send.</Text>}
        </section>
        <section className={c.column} aria-label="Runs">
          <h2 className={s.h2}>Runs</h2>
          {data.runs.map((r) => (
            <Card key={r.id} className={c.card}>
              <div className={c.row}><div className={c.text}><Text weight="semibold">{r.rider}</Text> <Text size={200} className={s.muted}>{r.number}{r.vehicle ? ` · ${r.vehicle}` : ''}{r.courier_id ? ` · courier${r.charge ? `, ${m(r.charge)}` : ''}` : ''}</Text></div><ToneBadge tone={r.tone} label={r.status_label} /></div>
              <ol className={c.stops}>
                {r.jobs.map((j) => <li key={j.id}><div className={c.row}>{about(j)}{j.status !== 'planned' && <ToneBadge tone={j.tone} label={j.status_label} />}</div></li>)}
              </ol>
              <div className={s.actions}>
                {r.status === 'planned' && data.can.dispatch && <Button size="small" appearance="primary" onClick={() => setStart(r)}>Send out</Button>}
                {r.status === 'planned' && data.can.dispatch && <Button size="small" onClick={() => openPlan({ run: r, rider: r.courier_id ?? r.rider_id ?? '', vehicleId: r.vehicle_id ?? '', vehicle: r.vehicle_id ? '' : r.vehicle ?? '', note: r.note ?? '', jobs: [...r.jobs, ...chosen] })}>
                  {chosen.length ? `Change (add ${chosen.length})` : 'Change'}</Button>}
                {r.status === 'planned' && data.can.dispatch && <Button size="small" onClick={() => { setWhy(''); setCancel(r) }}>Cancel run</Button>}
                {r.can_settle && <Button size="small" appearance="primary" onClick={() => setSettle(r)}>Count the cash</Button>}
              </div>
            </Card>
          ))}
          {data.runs.length === 0 && <Text className={c.empty}>No runs. Tick deliveries on the left and plan one.</Text>}
        </section>
      </div>

      {send && (
        <Ask title={`Deliver order ${send.row.number}`} go="Add to deliveries" width={600} ready={send.address.trim() !== ''} onClose={() => setSend(null)}
          run={() => api.saveLogJob({ source_type: 'sales_order', source_id: send.row.id, address: send.address, landmark: send.landmark, contact_phone: send.phone }).then((x) => finish(x.message))}>
          <div className={f.grid}>
            <TextField className={f.spanAll} label="Address" required maxLength={255} value={send.address} onChange={(v) => setSend({ ...send, address: v })} />
            <TextField label="Landmark" maxLength={255} placeholder="Opposite the Shell station" value={send.landmark} onChange={(v) => setSend({ ...send, landmark: v })} />
            <TextField label="Phone" maxLength={30} value={send.phone} onChange={(v) => setSend({ ...send, phone: v })} />
          </div>
        </Ask>
      )}
      {note && (
        <Ask title="Send a delivery note's goods" go="Add to deliveries" width={600} ready={!!note.found && note.address.trim() !== ''} onClose={() => setNote(null)}
          run={() => api.saveLogJob({ source_type: 'delivery', source_id: note.found?.id, address: note.address }).then((x) => finish(x.message))}>
          <div className={s.one}>
            <SearchPicker label="Delivery note" required value={note.found?.id ?? ''} text={note.found?.label ?? null} placeholder="Number or customer" search={api.logNotes}
              onChange={(x) => setNote({ found: x, address: x?.detail ?? '' })} />
            <TextField label="Address" required maxLength={255} value={note.address} onChange={(v) => setNote({ ...note, address: v })} />
          </div>
        </Ask>
      )}
      {errand && (
        <Ask title="New errand" go="Add" width={640} ready={errand.contact_name.trim() !== '' && errand.address.trim() !== ''} onClose={() => setErrand(null)}
          run={() => api.saveLogJob({ source_type: 'errand', branch_id: data.branch, ...errand, packages: Number(errand.packages) || 1 }).then((x) => finish(x.message))}>
          <div className={f.grid}>
            <Text className={f.spanAll}>Something to take to someone without an order, such as documents. No stock or money moves.</Text>
            <TextField label="Name" required maxLength={120} value={errand.contact_name} onChange={(v) => setErrand({ ...errand, contact_name: v })} />
            <TextField label="Phone" maxLength={30} value={errand.contact_phone} onChange={(v) => setErrand({ ...errand, contact_phone: v })} />
            <TextField className={f.spanAll} label="Address" required maxLength={255} value={errand.address} onChange={(v) => setErrand({ ...errand, address: v })} />
            <TextField label="Landmark" maxLength={255} value={errand.landmark} onChange={(v) => setErrand({ ...errand, landmark: v })} />
            <TextField label="Packages" type="number" min={1} step="1" value={errand.packages} onChange={(v) => setErrand({ ...errand, packages: v })} />
            <LongText className={f.spanAll} label="What to do" maxLength={500} value={errand.note} onChange={(v) => setErrand({ ...errand, note: v })} />
          </div>
        </Ask>
      )}
      {plan && (
        <Ask title={plan.run ? `Change run ${plan.run.number}` : 'Plan a run'} go="Save" width={680} ready={!!plan.rider && plan.jobs.length > 0} onClose={() => setPlan(null)}
          run={() => api.saveLogRun(plan.run?.id ?? null, { branch_id: data.branch, rider_id: data.couriers.some((x) => x.id === plan.rider) ? null : plan.rider, courier_id: data.couriers.some((x) => x.id === plan.rider) ? plan.rider : null,
            vehicle_id: plan.vehicleId || null, vehicle_no: plan.vehicle, note: plan.note, job_ids: plan.jobs.map((j) => j.id) }).then((x) => finish(x.message))}>
          <div className={f.grid}>
            <Choose label="Who takes it" required options={carriers} value={plan.rider} onChange={(v) => setPlan({ ...plan, rider: v })} />
            {data.vehicles.length > 0 && <Choose label="Vehicle" placeholder="Not one of ours" options={data.vehicles} value={plan.vehicleId} onChange={(v) => setPlan({ ...plan, vehicleId: v })} />}
            {lapsed.length > 0 && <MessageBar intent="warning" className={f.spanAll}><MessageBarBody>Not valid any more for this vehicle: {lapsed.join(', ')}. Choose another, or renew first.</MessageBarBody></MessageBar>}
            {!plan.vehicleId && <TextField label={data.vehicles.length > 0 ? 'Other vehicle' : 'Vehicle'} maxLength={30} placeholder="M-24-GR 1234" value={plan.vehicle} onChange={(v) => setPlan({ ...plan, vehicle: v })} />}
            <div className={f.spanAll}>
              <div className={c.row}><Text weight="semibold">Stops, in order</Text><span className={s.grow} />
                <Button size="small" disabled={plan.jobs.length < 3} onClick={() => suggest(plan)}>Suggest the order</Button></div>
              {route && <Text size={200} block className={s.muted}>{route}</Text>}
              {plan.jobs.map((j, i) => (
                <div key={j.id} className={c.row}>
                  <Text>{i + 1}.</Text>{about(j)}
                  <Button size="small" appearance="subtle" icon={<ArrowUpRegular />} disabled={i === 0} aria-label={`${j.contact} earlier`} onClick={() => shift(i, -1)} />
                  <Button size="small" appearance="subtle" icon={<ArrowDownRegular />} disabled={i === plan.jobs.length - 1} aria-label={`${j.contact} later`} onClick={() => shift(i, 1)} />
                  <Button size="small" appearance="subtle" icon={<DismissRegular />} aria-label={`Take ${j.contact} off`} onClick={() => setPlan({ ...plan, jobs: plan.jobs.filter((x) => x.id !== j.id) })} />
                </div>
              ))}
            </div>
            <LongText className={f.spanAll} label="Note for the rider" maxLength={500} value={plan.note} onChange={(v) => setPlan({ ...plan, note: v })} />
          </div>
        </Ask>
      )}
      {start && (
        <Ask title={`Send ${start.rider} out?`} go="Send out" ready onClose={() => setStart(null)} run={() => api.logRunAction(start.id, 'start').then((x) => finish(x.message))}>
          <Text>{start.jobs.length} deliver{start.jobs.length === 1 ? 'y' : 'ies'}, {m(start.jobs.reduce((t, j) => t + j.collect, 0))} to collect. The run cannot be changed once it leaves.</Text>
        </Ask>
      )}
      {cancel && (
        <Ask title={`Cancel run ${cancel.number}?`} go="Cancel run" ready={why.trim() !== ''} onClose={() => setCancel(null)} run={() => api.logRunAction(cancel.id, 'cancel', { reason: why }).then((x) => finish(x.message))}>
          <div className={s.one}><Text>Its deliveries go back to the list.</Text><TextField label="Reason" required maxLength={255} value={why} onChange={setWhy} /></div>
        </Ask>
      )}
      {settle && <SettleAsk run={settle} m={data} onClose={() => setSettle(null)} onDone={finish} />}
    </div>
  )
}
