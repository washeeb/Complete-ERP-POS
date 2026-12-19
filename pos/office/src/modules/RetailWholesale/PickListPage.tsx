import {
  Button, Input, Link, makeStyles, MessageBar, MessageBarBody, Spinner, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, Text, tokens,
} from '@fluentui/react-components'
import { AddRegular, BoxMultipleRegular, DeleteRegular, DismissCircleRegular, PrintRegular, TagRegular, VehicleTruckProfileRegular } from '@fluentui/react-icons'
import { useCallback, useEffect, useState } from 'react'
import { api, type PickListDetail, type PickPackage } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, TextField, useFieldStyles } from '../../form/Fields'
import { BackLink } from '../../list/BackLink'
import { usePageStyles, when } from '../../list/ListParts'
import { navigate } from '../../nav'
import { END, Fact, Panel, ToneBadge, useProcStyles } from '../../pages/ProcurementParts'

const useStyles = makeStyles({
  order: { padding: '12px 0', borderTop: `1px solid ${tokens.colorNeutralStroke2}`, ':first-of-type': { borderTop: 'none', paddingTop: 0 } },
  pkg: { display: 'grid', gridTemplateColumns: '140px 110px minmax(0, 1fr) auto', gap: '8px 12px', alignItems: 'end', padding: '10px 12px', marginTop: '8px',
    borderRadius: tokens.borderRadiusLarge, border: `1px solid ${tokens.colorNeutralStroke2}`, backgroundColor: tokens.colorNeutralBackground2,
    '@media (max-width: 760px)': { gridTemplateColumns: '1fr 1fr' } },
  items: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(200px, 1fr))', gap: '6px 12px', '@media (max-width: 760px)': { gridColumn: '1 / -1' } },
  item: { display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) 80px', gap: '6px', alignItems: 'center' },
  bad: { color: 'var(--zx-bad)' },
  num: { width: '90px', textAlign: 'right' },
})

type Dialog = 'picked' | 'dispatch' | 'cancel' | null

const n = (v: string | undefined) => Number(v || 0)
const fmt = (v: number) => String(Math.round(v * 1000) / 1000)

/**
 * One pick list: walk it in bin order and write what was found; pack each order's goods into cartons or pallets (labels
 * print from here); then deliver, which makes each order's delivery note and invoice. What was not found stays a back-order.
 */
export function PickListPage({ id, onTitle }: { id: string; onTitle: (t: string) => void }) {
  const page = usePageStyles()
  const s = useProcStyles()
  const k = useStyles()
  const f = useFieldStyles()
  const [d, setD] = useState<PickListDetail | null>(null)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [dialog, setDialog] = useState<Dialog>(null)
  const [found, setFound] = useState<Record<string, string>>({})
  const [packs, setPacks] = useState<PickPackage[]>([])
  const [dirty, setDirty] = useState(false)
  const [why, setWhy] = useState('')
  const [to, setTo] = useState({ delivered_to: '', vehicle: '' })
  const show = useCallback((x: PickListDetail) => {
    setD(x)
    onTitle(`Pick list ${x.number}`)
    setFound(Object.fromEntries(x.lines.map((l) => [l.id, l.picked ?? l.qty])))
    setPacks(x.packages)
    setDirty(false)
  }, [onTitle])
  const load = useCallback(() => { api.pickList(id).then(show).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))) }, [id, show])
  useEffect(load, [load])
  if (error && !d) return <div className={page.page}><MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar></div>
  if (!d) return <div className={page.page}><Spinner label="Opening the pick list…" /></div>
  const a = d.actions
  const run = (action: 'picked' | 'pack' | 'dispatch' | 'cancel', body: Record<string, unknown> = {}) =>
    api.pickListAction(d.id, action, body).then((r) => { setDialog(null); setDone(r.message); show(r.list) })
  const open = (x: Dialog) => { setDone(''); setWhy(''); setTo({ delivered_to: '', vehicle: '' }); setDialog(x) }
  const change = (next: PickPackage[]) => { setPacks(next); setDirty(true) }
  const packedOf = (orderId: string, lineId: string) => packs.filter((p) => p.order_id === orderId).reduce((t, p) => t + n(p.lines[lineId]), 0)
  const add = (orderId: string, kind: string) => {
    const o = d.orders.find((x) => x.id === orderId)!
    const rest = Object.fromEntries(o.lines.map((l) => [l.id, fmt(Math.max(0, n(l.picked) - packedOf(orderId, l.id)))]).filter(([, q]) => n(q) > 0))
    change([...packs, { kind, order_id: orderId, weight: '', lines: rest }])
  }
  const packing = a.pack || packs.length > 0
  return (
    <div className={page.page}>
      <BackLink onClick={() => (history.length > 1 ? history.back() : navigate('/office/wholesale/picking'))}>Pick lists</BackLink>
      <div className={s.head}>
        <h1 className={s.title}><span style={{ fontFamily: tokens.fontFamilyMonospace }}>{d.number}</span><ToneBadge tone={d.tone} label={d.status_label} /></h1>
        <div className={s.actions}>
          {a.pick && <Button appearance="primary" icon={<BoxMultipleRegular />} onClick={() => open('picked')}>Picking done</Button>}
          {a.dispatch && <Button appearance="primary" icon={<VehicleTruckProfileRegular />} disabled={dirty} onClick={() => open('dispatch')}>Deliver</Button>}
          <Button icon={<PrintRegular />} onClick={() => window.open(a.print, '_blank', 'noopener')}>Pick sheet</Button>
          {a.labels && <Button icon={<TagRegular />} disabled={dirty} onClick={() => window.open(a.labels!, '_blank', 'noopener')}>Package labels</Button>}
          {a.cancel && <Button icon={<DismissCircleRegular />} onClick={() => open('cancel')}>Cancel</Button>}
        </div>
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {dirty && a.dispatch && <MessageBar intent="warning" style={{ marginBottom: 12 }}><MessageBarBody>Save the packing before delivering or printing labels.</MessageBarBody></MessageBar>}

      <Panel title="About">
        <div className={s.facts}>
          <Fact label="Store">{d.store}</Fact>
          <Fact label="Made by">{d.created_by}<Text size={200} block className={s.muted}>{when(d.created_at)}</Text></Fact>
          {d.picked_by && <Fact label="Picked by">{d.picked_by}<Text size={200} block className={s.muted}>{when(d.picked_at)}</Text></Fact>}
          {d.done_by && <Fact label="Delivered by">{d.done_by}<Text size={200} block className={s.muted}>{when(d.done_at)}</Text></Fact>}
          {d.deliveries.length > 0 && <Fact label="Delivery notes">{d.deliveries.map((x, i) => <span key={x.number}>{i > 0 && ', '}
            {x.open ? <Link href={x.open} onClick={(e) => { e.preventDefault(); navigate(x.open!) }}>{x.number}</Link> : x.number}</span>)}</Fact>}
          {d.note && <Fact label="Note">{d.note}</Fact>}
          {d.cancel_reason && <Fact label="Cancelled because">{d.cancel_reason}</Fact>}
        </div>
      </Panel>

      <Panel title="Walk" about={d.uses_bins ? 'In the order to walk the store. Write what you find; what is not found stays on its order.' : 'Write what you find; what is not found stays on its order.'}>
        <Table aria-label="Lines to pick" size="small" style={{ minWidth: 640 }}>
          <TableHeader><TableRow>
            {d.uses_bins && <TableHeaderCell>Bin</TableHeaderCell>}<TableHeaderCell>Item</TableHeaderCell><TableHeaderCell button={END}>Take</TableHeaderCell>
            <TableHeaderCell>For</TableHeaderCell><TableHeaderCell button={END}>Found</TableHeaderCell>
          </TableRow></TableHeader>
          <TableBody>
            {d.lines.map((l) => (
              <TableRow key={l.id}>
                {d.uses_bins && <TableCell><b style={{ fontFamily: tokens.fontFamilyMonospace }}>{l.bin ?? '—'}</b></TableCell>}
                <TableCell>{l.name}<Text block size={200} className={s.muted}>{l.sku}</Text></TableCell>
                <TableCell className={s.end}>{l.qty} {l.unit}</TableCell>
                <TableCell>{l.order}<Text block size={200} className={s.muted}>{l.customer}</Text></TableCell>
                <TableCell className={s.end}>{a.pick
                  ? <Input aria-label={`Found of ${l.name}`} className={k.num} inputMode="decimal" value={found[l.id] ?? ''} onChange={(_, x) => setFound({ ...found, [l.id]: x.value })} />
                  : l.picked === null ? '—' : <span className={n(l.picked) < n(l.qty) ? k.bad : undefined}>{l.picked}</span>}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </Panel>

      {packing && (
        <Panel title="Packing" about="Each order's goods in its own cartons, pallets, bags or crates. An order left unpacked goes loose."
          actions={a.pack && <Button appearance="primary" disabled={!dirty} onClick={() => run('pack', { packages: packs }).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)))}>Save packing</Button>}>
          {d.orders.map((o) => {
            const mine = packs.map((p, i) => [p, i] as const).filter(([p]) => p.order_id === o.id)
            return (
              <div key={o.id} className={k.order}>
                <div className={s.lineHead}>
                  <Link onClick={() => navigate(o.open)}><b>{o.order}</b></Link><span>{o.customer}</span><span className={s.grow} />
                  {a.pack && <><Button size="small" icon={<AddRegular />} onClick={() => add(o.id, 'carton')}>Carton</Button>
                    <Button size="small" icon={<AddRegular />} onClick={() => add(o.id, 'pallet')}>Pallet</Button></>}
                </div>
                <Text size={200} block className={s.muted}>{o.lines.map((l) => {
                  const left = n(l.picked) - packedOf(o.id, l.id)
                  return `${l.item}: ${l.picked} ${l.unit} picked${mine.length && left !== 0 ? `, ${fmt(left)} not packed` : ''}`
                }).join(' · ')}</Text>
                {mine.map(([p, i], j) => (
                  <div key={i} className={k.pkg}>
                    <Choose label={`Package ${j + 1}`} required disabled={!a.pack} options={d.kinds} value={p.kind}
                      onChange={(v) => change(packs.map((x, y) => (y === i ? { ...x, kind: v } : x)))} />
                    <TextField label="Weight (kg)" disabled={!a.pack} value={p.weight} onChange={(v) => change(packs.map((x, y) => (y === i ? { ...x, weight: v } : x)))} />
                    <div className={k.items}>{o.lines.map((l) => (
                      <label key={l.id} className={k.item}><Text size={200}>{l.item} ({l.unit})</Text>
                        <Input size="small" inputMode="decimal" disabled={!a.pack} aria-label={`${l.item} in package ${j + 1}`} value={p.lines[l.id] ?? ''}
                          onChange={(_, x) => change(packs.map((q, y) => (y === i ? { ...q, lines: { ...q.lines, [l.id]: x.value } } : q)))} /></label>))}
                    </div>
                    {a.pack && <Button appearance="subtle" icon={<DeleteRegular />} aria-label={`Remove package ${j + 1}`} onClick={() => change(packs.filter((_, y) => y !== i))} />}
                  </div>
                ))}
              </div>
            )
          })}
        </Panel>
      )}

      {dialog === 'picked' && (
        <Ask title="Picking done?" go="Picking done" ready onClose={() => setDialog(null)} run={() => run('picked', { found })}>
          <Text block>{((short) => (short === 0 ? 'Everything was found. Pack it next.'
            : `${short === 1 ? 'One line is' : `${short} lines are`} short. What was not found stays on its order as a back-order.`))(d.lines.filter((l) => n(found[l.id]) < n(l.qty)).length)}</Text>
        </Ask>
      )}
      {dialog === 'dispatch' && (
        <Ask title="Deliver these orders?" go="Deliver" width={560} ready onClose={() => setDialog(null)} run={() => run('dispatch', to)}>
          <Text block style={{ marginBottom: 8 }}>Takes the goods out of {d.uses_bins ? 'the bins they were picked from' : 'stock'}, and makes each order's delivery note and invoice.</Text>
          <div className={f.grid}>
            <TextField label="Received by" maxLength={255} value={to.delivered_to} onChange={(x) => setTo({ ...to, delivered_to: x })} />
            <TextField label="Vehicle" maxLength={40} value={to.vehicle} onChange={(x) => setTo({ ...to, vehicle: x })} placeholder="e.g. GR 1234-24" />
          </div>
        </Ask>
      )}
      {dialog === 'cancel' && (
        <Ask title="Cancel this pick list?" go="Cancel pick list" ready={why.trim() !== ''} onClose={() => setDialog(null)} run={() => run('cancel', { reason: why })}>
          <Text block style={{ marginBottom: 8 }}>The goods go back on the shelves and the orders wait for them again. Nothing has been delivered from it.</Text>
          <TextField label="Reason" required maxLength={255} value={why} onChange={setWhy} />
        </Ask>
      )}
    </div>
  )
}
