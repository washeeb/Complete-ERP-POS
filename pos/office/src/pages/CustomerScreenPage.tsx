import { Button, Dropdown, Field, Input, makeStyles, MessageBar, MessageBarBody, Option, Spinner, Switch, Text, tokens } from '@fluentui/react-components'
import { ArrowDownRegular, ArrowUploadRegular, ArrowUpRegular, DeleteRegular } from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type DisplayPicture, type DisplayPictures } from '../api'
import { PageHead, usePageStyles } from '../list/ListParts'

const useStyles = makeStyles({
  grid: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(min(100%, 280px), 1fr))', gap: '12px', marginTop: '10px' },
  card: { border: `1px solid ${tokens.colorNeutralStroke2}`, borderRadius: tokens.borderRadiusLarge, padding: '10px', display: 'grid', gap: '8px', alignContent: 'start', backgroundColor: tokens.colorNeutralBackground1 },
  pic: { width: '100%', aspectRatio: '16 / 9', objectFit: 'cover', borderRadius: tokens.borderRadiusMedium, backgroundColor: '#101418' },
  qr: { width: '200px', height: '200px', objectFit: 'contain', backgroundColor: '#fff', borderRadius: tokens.borderRadiusMedium, padding: '8px' },
  row: { display: 'flex', gap: '8px', alignItems: 'center', flexWrap: 'wrap' },
  panel: { border: `1px solid ${tokens.colorNeutralStroke2}`, borderRadius: tokens.borderRadiusLarge, padding: '14px 16px', marginBottom: '14px', backgroundColor: tokens.colorNeutralBackground1 },
  muted: { color: tokens.colorNeutralForeground3 },
  off: { opacity: 0.45 },
})

/**
 * Sales → Customer screen (owner 2026-11-29): what the tills' customer screens show between sales (promotion slides)
 * and when the customer pays by mobile money (the merchant QR code), for every branch or one branch. A branch's tills
 * show its own slides first, then those for every branch; its own QR code, else the one for every branch.
 */
export function CustomerScreenPage() {
  const page = usePageStyles()
  const s = useStyles()
  const [branch, setBranch] = useState<string | null>(null)
  const [d, setD] = useState<DisplayPictures | null>(null)
  const [busy, setBusy] = useState('')
  const [error, setError] = useState('')
  const [done, setDone] = useState('')

  useEffect(() => { api.displayPictures(branch).then((x) => { setD(x); if (!branch && x.branch) setBranch(x.branch) }).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))) }, [branch])

  const act = (what: string, p: Promise<{ message: string } & Pick<DisplayPictures, 'slides' | 'momo_qr'>>) => {
    setBusy(what); setError(''); setDone('')
    p.then((x) => { setD((old) => (old ? { ...old, slides: x.slides, momo_qr: x.momo_qr } : old)); setDone(x.message) })
      .catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))).finally(() => setBusy(''))
  }
  const upload = (kind: 'slide' | 'momo_qr') => {
    const input = document.createElement('input')
    input.type = 'file'
    input.accept = 'image/jpeg,image/png,image/webp'
    input.onchange = () => { const f = input.files?.[0]; if (f) act(kind, api.uploadDisplayPicture(kind, f, branch, '')) }
    input.click()
  }

  if (!d) return <div className={page.page}>{error ? <MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar> : <Spinner label="Opening the customer screen…" />}</div>
  const where = branch ? d.branches.find((b) => b.id === branch)?.label ?? 'this branch' : 'every branch'

  return (
    <div className={page.page}>
      <PageHead title="Customer screen" hint="What the tills' customer screens show between sales and when the customer pays by mobile money. Switch the customer screen on at each till: ⚙ Settings → Customer screen." />
      <div className={s.row} style={{ marginBottom: 12 }}>
        <Field label="For">
          <Dropdown value={branch ? (d.branches.find((b) => b.id === branch)?.label ?? '') : 'Every branch'} selectedOptions={[branch ?? '']} style={{ minWidth: 300 }}
            onOptionSelect={(_, o) => { setDone(''); setError(''); setBranch(o.optionValue || null) }}>
            {d.every && <Option value="">Every branch</Option>}
            {d.branches.map((b) => <Option key={b.id} value={b.id}>{b.label}</Option>)}
          </Dropdown>
        </Field>
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}

      <section className={s.panel} aria-label="Promotion slides">
        <h2 style={{ margin: 0 }}>Promotion slides</h2>
        <Text block className={s.muted}>Shown one after another between sales, about 8 seconds each, on the customer screens of {where}. Landscape pictures (16:9, e.g. 1920×1080) fill the screen best. Up to {d.max_slides}.</Text>
        <div className={s.row} style={{ marginTop: 8 }}>
          <Button appearance="primary" icon={<ArrowUploadRegular />} disabled={!!busy || d.slides.length >= d.max_slides} onClick={() => upload('slide')}>{busy === 'slide' ? 'Uploading…' : 'Add a slide'}</Button>
        </div>
        {d.slides.length === 0 ? <Text block className={s.muted} style={{ marginTop: 8 }}>No slides yet: the screen shows your logo and a welcome between sales.</Text> : (
          <div className={s.grid}>
            {d.slides.map((p, i) => <Slide key={p.id} p={p} first={i === 0} last={i === d.slides.length - 1} busy={!!busy} act={act} />)}
          </div>
        )}
      </section>

      <section className={s.panel} aria-label="Mobile money QR code">
        <h2 style={{ margin: 0 }}>Mobile money QR code</h2>
        <Text block className={s.muted}>Your merchant QR code (MTN MoMo, Telecel Cash, AT or GhQR), as printed on the sticker from your network. When the cashier chooses mobile money, the customer screen shows it with the amount to pay; the customer scans it and types that amount. Branches without their own use the one for every branch.</Text>
        <div className={s.row} style={{ marginTop: 8, alignItems: 'flex-start' }}>
          {d.momo_qr && <img className={s.qr} src={d.momo_qr.url} alt="Mobile money QR code" />}
          <div style={{ display: 'grid', gap: 8 }}>
            {d.momo_qr && <Caption p={d.momo_qr} busy={!!busy} act={act} placeholder="e.g. MoMo merchant ID 123456" />}
            <div className={s.row}>
              <Button icon={<ArrowUploadRegular />} disabled={!!busy} onClick={() => upload('momo_qr')}>{busy === 'momo_qr' ? 'Uploading…' : d.momo_qr ? 'Replace' : 'Add the QR code'}</Button>
              {d.momo_qr && <Button appearance="subtle" icon={<DeleteRegular />} disabled={!!busy} onClick={() => { if (window.confirm('Remove the QR code?')) act('rm', api.removeDisplayPicture(d.momo_qr!.id)) }}>Remove</Button>}
            </div>
          </div>
        </div>
      </section>
    </div>
  )
}

type Act = (what: string, p: Promise<{ message: string } & Pick<DisplayPictures, 'slides' | 'momo_qr'>>) => void

function Slide({ p, first, last, busy, act }: { p: DisplayPicture; first: boolean; last: boolean; busy: boolean; act: Act }) {
  const s = useStyles()
  return (
    <div className={s.card} role="group" aria-label={p.caption ? `Slide: ${p.caption}` : 'Slide'}>
      <img className={`${s.pic} ${p.active ? '' : s.off}`} src={p.url} alt={p.caption ?? 'Promotion slide'} />
      <Caption p={p} busy={busy} act={act} placeholder="Caption under the picture (optional)" />
      <Text size={200} className={s.muted}>{p.about}</Text>
      <div className={s.row}>
        <Switch checked={p.active} disabled={busy} label={p.active ? 'Shown' : 'Hidden'} onChange={(_, d) => act('on', api.changeDisplayPicture(p.id, { is_active: d.checked }))} />
        <Button size="small" icon={<ArrowUpRegular />} aria-label="Earlier" disabled={busy || first} onClick={() => act('mv', api.changeDisplayPicture(p.id, { move: 'up' }))} />
        <Button size="small" icon={<ArrowDownRegular />} aria-label="Later" disabled={busy || last} onClick={() => act('mv', api.changeDisplayPicture(p.id, { move: 'down' }))} />
        <Button size="small" appearance="subtle" icon={<DeleteRegular />} disabled={busy} onClick={() => { if (window.confirm('Remove this slide?')) act('rm', api.removeDisplayPicture(p.id)) }}>Remove</Button>
      </div>
    </div>
  )
}

function Caption({ p, busy, act, placeholder }: { p: DisplayPicture; busy: boolean; act: Act; placeholder: string }) {
  const [text, setText] = useState(p.caption ?? '')
  useEffect(() => setText(p.caption ?? ''), [p.caption])
  return (
    <Input value={text} maxLength={160} placeholder={placeholder} aria-label="Caption" disabled={busy}
      onChange={(_, d) => setText(d.value)} onBlur={() => { if (text !== (p.caption ?? '')) act('cap', api.changeDisplayPicture(p.id, { caption: text })) }} />
  )
}
