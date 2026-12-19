import { Button, Dialog, DialogActions, DialogBody, DialogContent, DialogSurface, DialogTitle, Input, MessageBar, MessageBarBody, Spinner, Text, tokens } from '@fluentui/react-components'
import { CopyRegular, PersonAddRegular } from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type TradePortalInfo } from '../../api'
import { Choose, TextField, Toggle, useFieldStyles } from '../../form/Fields'
import { when } from '../../list/ListParts'
import { useProcStyles } from '../../pages/ProcurementParts'

const BLANK = { name: '', phone: '', email: '', invite: true }

/**
 * The trade portal for one trade customer (paid add-on): its address, the warehouse their orders come from, and the
 * people who may sign in with a code to their phone or e-mail. Staff add and take off people; customers never do.
 */
export function PortalPeopleAsk({ account, onClose }: { account: { id: string; name: string }; onClose: (changed: boolean) => void }) {
  const s = useProcStyles()
  const f = useFieldStyles()
  const [info, setInfo] = useState<TradePortalInfo | null>(null)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [busy, setBusy] = useState(false)
  const [add, setAdd] = useState(BLANK)
  const [changed, setChanged] = useState(false)
  const load = () => api.tradePortal(account.id).then(setInfo).catch((e: Error) => setError(e.message))
  useEffect(() => { load() }, [account.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const act = (p: Promise<{ message: string }>, after?: () => void) => {
    setBusy(true)
    setError('')
    setDone('')
    p.then((r) => { setDone(r.message); setChanged(true); after?.(); return load() })
      .catch((e: Error) => setError(e.message)).finally(() => setBusy(false))
  }
  return (
    <Dialog open onOpenChange={(_, d) => !d.open && onClose(changed)}>
      <DialogSurface style={{ maxWidth: 720 }}>
        <DialogBody>
          <DialogTitle>Trade portal: {account.name}</DialogTitle>
          <DialogContent>
            {!info && !error && <Spinner size="small" label="Loading…" />}
            {info && (
              <div className={s.one}>
                <Text>They order at their prices, follow orders and deliveries, see their statement{info.payments ? ' and pay by mobile money' : ''}.
                  {' '}Each person signs in with a code sent to their phone or e-mail; no password.</Text>
                <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                  <Input readOnly value={info.link} aria-label="The portal's address" style={{ flex: '1 1 260px' }} />
                  <Button icon={<CopyRegular />} onClick={() => { void navigator.clipboard?.writeText(info.link); setDone('Address copied.') }}>Copy</Button>
                </div>
                {!info.payments && <Text size={200} className={s.muted}>Paying by mobile money shows once a payment provider is set up (System → Mobile money).</Text>}
                <Choose label="Orders come from" hint={info.warehouse_id ? undefined : `Now: ${info.supplied_from ?? 'nowhere yet'} (their home branch, else head office).`}
                  options={info.warehouses} value={info.warehouse_id} placeholder="Their home branch" disabled={!info.can_change || busy}
                  onChange={(v) => act(api.saveTradePortal(account.id, v))} />
                <Text weight="semibold">Who may sign in</Text>
                {info.people.length === 0 ? <Text className={s.muted}>Nobody yet.</Text> : (
                  <div style={{ display: 'grid', gap: 6 }}>
                    {info.people.map((p) => (
                      <div key={p.id} style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap', borderTop: `1px solid ${tokens.colorNeutralStroke2}`, paddingTop: 6 }}>
                        <div style={{ flex: '1 1 240px' }}>
                          <Text block>{p.name}</Text>
                          <Text size={200} block className={s.muted}>{[p.phone, p.email].filter(Boolean).join(' · ')}{' · '}{p.last ? `last in ${when(p.last)}` : 'not signed in yet'}</Text>
                        </div>
                        {info.can_change && <>
                          <Button size="small" disabled={busy} onClick={() => act(api.tradePortalPersonAction(account.id, p.id, 'invite'))}>Send the address</Button>
                          <Button size="small" appearance="subtle" disabled={busy} onClick={() => act(api.tradePortalPersonAction(account.id, p.id, 'remove'))}>Take off</Button>
                        </>}
                      </div>
                    ))}
                  </div>
                )}
                {info.can_change && (
                  <div className={f.grid} style={{ borderTop: `1px solid ${tokens.colorNeutralStroke2}`, paddingTop: 10 }}>
                    <TextField label="Name" required maxLength={120} value={add.name} onChange={(v) => setAdd({ ...add, name: v })} />
                    <TextField label="Phone" hint="For codes by WhatsApp or SMS." maxLength={20} value={add.phone} onChange={(v) => setAdd({ ...add, phone: v })} />
                    <TextField label="E-mail" hint="For codes by e-mail." maxLength={160} value={add.email} onChange={(v) => setAdd({ ...add, email: v })} />
                    <Toggle label="Send them the address now" value={add.invite} onChange={(v) => setAdd({ ...add, invite: v })} />
                    <div style={{ display: 'flex', alignItems: 'flex-end' }}>
                      <Button appearance="primary" icon={<PersonAddRegular />} disabled={busy || add.name.trim() === '' || (add.phone.trim() === '' && add.email.trim() === '')}
                        onClick={() => act(api.saveTradePortalPerson(account.id, null, add), () => setAdd(BLANK))}>Add</Button>
                    </div>
                  </div>
                )}
              </div>
            )}
            {error && <MessageBar intent="error" style={{ marginTop: 10 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
            {done && <MessageBar intent="success" style={{ marginTop: 10 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
          </DialogContent>
          <DialogActions>
            <Button onClick={() => onClose(changed)}>Close</Button>
          </DialogActions>
        </DialogBody>
      </DialogSurface>
    </Dialog>
  )
}
