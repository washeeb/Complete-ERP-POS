import { Button, Link, MessageBar, MessageBarBody, Spinner, Text, tokens } from '@fluentui/react-components'
import { useCallback, useEffect, useState } from 'react'
import { api, type LogJobDetail } from '../../api'
import { Ask } from '../../form/Ask'
import { Choose, TextField, useFieldStyles } from '../../form/Fields'
import { money } from '../../home/format'
import { BackLink } from '../../list/BackLink'
import { usePageStyles, when } from '../../list/ListParts'
import { navigate } from '../../nav'
import { Fact, Panel, ToneBadge, useProcStyles } from '../../pages/ProcurementParts'

type Dialog = 'deliver' | 'fail' | 'retry' | 'cancel'

/**
 * One delivery: where it goes, what is in it, who took it, and the proof (the customer's code, photo, signature, place).
 * The office can finish it when a rider's phone is lost or flat; that still needs the customer's code.
 */
export function DeliveryPage({ id, onTitle }: { id: string; onTitle: (t: string) => void }) {
  const page = usePageStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [d, setD] = useState<LogJobDetail | null>(null)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [code, setCode] = useState('')
  const [dialog, setDialog] = useState<Dialog | null>(null)
  const [why, setWhy] = useState('')
  const [v, setV] = useState({ received_by: '', code: '', paid_method: '', paid_reference: '' })
  const load = useCallback(() => {
    api.logJob(id).then((x) => { setD(x); onTitle(`Delivery ${x.number}`) }).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)))
  }, [id, onTitle])
  useEffect(load, [load])
  if (error && !d) return <div className={page.page}><MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar></div>
  if (!d) return <div className={page.page}><Spinner label="Opening the delivery…" /></div>
  const m = (x: number) => money(x, d.currency, d.exponent)
  const run = (action: Dialog, body: Record<string, unknown> = {}) => api.logJobAction(d.id, action, body).then((x) => { setDialog(null); setDone(x.message); load() })
  const open = (x: Dialog) => { setDone(''); setWhy(''); setV({ received_by: d.contact, code: '', paid_method: '', paid_reference: '' }); setDialog(x) }
  return (
    <div className={page.page}>
      <BackLink onClick={() => (history.length > 1 ? history.back() : navigate('/office/logistics/deliveries'))}>Deliveries</BackLink>
      <div className={s.head}>
        <h1 className={s.title}><span style={{ fontFamily: tokens.fontFamilyMonospace }}>{d.number}</span>{d.contact}<ToneBadge tone={d.tone} label={d.status_label} /></h1>
        <div className={s.actions}>
          {d.actions.code && !code && <Button onClick={() => api.logCode(d.id).then((x) => setCode(x.code)).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)))}>Show the code</Button>}
          {d.actions.deliver && <Button appearance="primary" onClick={() => open('deliver')}>Mark delivered</Button>}
          {d.actions.fail && <Button onClick={() => open('fail')}>Not delivered</Button>}
          {d.actions.retry && <Button appearance="primary" onClick={() => open('retry')}>Send again</Button>}
          {d.actions.cancel && <Button onClick={() => open('cancel')}>Cancel</Button>}
        </div>
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {code && d.actions.code && <MessageBar intent="info" style={{ marginBottom: 12 }}><MessageBarBody>The customer's delivery code is <b>{code}</b>. Tell only the customer: whoever gives it has the goods. That you looked is recorded.</MessageBarBody></MessageBar>}
      <Panel title="Where it goes">
        <div className={s.facts}>
          <Fact label="Address">{d.address}{d.landmark && <Text size={200} block className={s.muted}>{d.landmark}</Text>}</Fact>
          <Fact label="Phone">{d.phone ?? '—'}</Fact>
          <Fact label="Zone">{d.zone ?? '—'}</Fact>
          <Fact label="For">{d.source_link ? <Link href={d.source_link} onClick={(e) => { e.preventDefault(); navigate(d.source_link!) }}>{d.source_label} {d.source}</Link> : `${d.source_label} ${d.source ?? ''}`}</Fact>
          <Fact label="Promised">{when(d.promised)}</Fact>
          <Fact label="Rider">{d.rider ?? '—'}{d.run && <Text size={200} block className={s.muted}>{d.run}</Text>}</Fact>
          <Fact label="To collect">{d.collect > 0 ? m(d.collect) : 'Nothing'}</Fact>
          <Fact label="Packages">{d.packages}</Fact>
        </div>
        {d.track && <Text block style={{ marginTop: 10 }}>The customer can follow it: <Link href={d.track} target="_blank" rel="noreferrer">open the tracking page</Link></Text>}
        {d.note && <Text block style={{ marginTop: 10 }}><b>Note:</b> {d.note}</Text>}
        {d.items.length > 0 && <ul>{d.items.map((i, k) => <li key={k}>{i.qty} {i.unit} · {i.name}</li>)}</ul>}
      </Panel>
      {(d.status === 'delivered' || d.reason) && (
        <Panel title={d.status === 'delivered' ? 'Proof of delivery' : 'What happened'}>
          <div className={s.facts}>
            {d.reason && <Fact label="Reason">{d.reason}</Fact>}
            <Fact label="When">{when(d.done)}</Fact>
            {d.received_by && <Fact label="Received by">{d.received_by}</Fact>}
            {d.status === 'delivered' && <Fact label="Customer's code">{d.code_ok ? 'Given and right' : 'Not used'}</Fact>}
            {d.collected > 0 && <Fact label="Collected">{m(d.collected)} · {d.paid_label}{d.paid_reference && <Text size={200} block className={s.muted}>{d.paid_reference}</Text>}</Fact>}
            {d.map && <Fact label="Place"><Link href={d.map} target="_blank" rel="noreferrer">Show on the map</Link></Fact>}
          </div>
          <div className={s.actions} style={{ marginTop: 12 }}>
            {d.photo && <img src={d.photo} alt="Photo of the delivery" style={{ maxWidth: 'min(320px, 100%)', borderRadius: 8 }} />}
            {d.signature && <img src={d.signature} alt="Signature" style={{ maxWidth: 'min(320px, 100%)', background: '#fff', borderRadius: 8 }} />}
          </div>
        </Panel>
      )}

      {dialog === 'deliver' && (
        <Ask title="Mark delivered" go="Delivered" width={600} onClose={() => setDialog(null)} run={() => run('deliver', v)}
          ready={v.received_by.trim() !== '' && v.code.trim() !== '' && (d.collect === 0 || (!!v.paid_method && (v.paid_method !== 'momo' || v.paid_reference.trim().length >= 4)))}>
          <div className={f.grid}>
            <Text className={f.spanAll}>Use this when the rider could not do it on their phone. Ask the rider or the customer for the delivery code.</Text>
            <TextField label="Received by" required maxLength={120} value={v.received_by} onChange={(x) => setV({ ...v, received_by: x })} />
            <TextField label="Customer's code" required maxLength={6} value={v.code} onChange={(x) => setV({ ...v, code: x })} />
            {d.collect > 0 && <Choose label={`Paid ${m(d.collect)} by`} required options={d.methods} value={v.paid_method} onChange={(x) => setV({ ...v, paid_method: x })} />}
            {d.collect > 0 && v.paid_method === 'momo' && <TextField label="Transaction ID" required maxLength={80} value={v.paid_reference} onChange={(x) => setV({ ...v, paid_reference: x })} />}
          </div>
        </Ask>
      )}
      {(dialog === 'fail' || dialog === 'cancel') && (
        <Ask title={dialog === 'fail' ? 'Not delivered' : 'Cancel this delivery?'} go={dialog === 'fail' ? 'Save' : 'Cancel delivery'} ready={why.trim() !== ''} onClose={() => setDialog(null)} run={() => run(dialog, { reason: why })}>
          <div className={s.one}>
            <Text>{dialog === 'fail' ? 'The goods come back. You can send them again or cancel the delivery.' : 'The order itself stays as it is: cancel that on its own page if needed.'}</Text>
            <TextField label="Reason" required maxLength={255} placeholder={dialog === 'fail' ? 'Nobody home' : ''} value={why} onChange={setWhy} />
          </div>
        </Ask>
      )}
      {dialog === 'retry' && <Ask title="Send it again?" go="Send again" ready onClose={() => setDialog(null)} run={() => run('retry')}><Text>It goes back to the list on Dispatch, ready for another run.</Text></Ask>}
    </div>
  )
}
