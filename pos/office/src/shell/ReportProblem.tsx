import {
  Button, Checkbox, Dialog, DialogActions, DialogBody, DialogContent, DialogSurface, DialogTitle, Field, MessageBar, MessageBarBody, Text, Textarea,
} from '@fluentui/react-components'
import { SendRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api } from '../api'
import { useFrame } from './Frame'

/**
 * "Report a problem", from the person's menu (as in the classic back office's top bar): what they were doing and what
 * happened, with the page and browser they were on, and a picture of the screen (Win+Shift+S, then Ctrl+V here, or a
 * file). Someone who may give support access can let SyncLytics support connect until the problem is solved.
 */
export function ReportProblem({ open, onClose }: { open: boolean; onClose: () => void }) {
  const frame = useFrame()
  const [message, setMessage] = useState('')
  const [picture, setPicture] = useState<File | null>(null)
  const [connect, setConnect] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')

  const close = () => {
    setMessage(''); setPicture(null); setConnect(false); setError(''); setDone('')
    onClose()
  }
  const send = () => {
    const form = new FormData()
    form.append('message', message)
    form.append('page', location.pathname + location.search)
    form.append('browser', `${navigator.userAgent} · ${window.innerWidth}×${window.innerHeight}`)
    if (picture) form.append('screenshot', picture)
    if (connect) form.append('let_support_connect', '1')
    setBusy(true)
    setError('')
    api.reportProblem(form).then((r) => setDone(r.message)).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))).finally(() => setBusy(false))
  }

  return (
    <Dialog open={open} onOpenChange={(_, d) => { if (!d.open) close() }}>
      <DialogSurface>
        <DialogBody>
          <DialogTitle>Report a problem</DialogTitle>
          <DialogContent>
            {done ? <MessageBar intent="success"><MessageBarBody>{done}</MessageBarBody></MessageBar> : (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}
                onPaste={(e) => {
                  const f = [...(e.clipboardData?.files ?? [])].find((x) => x.type.startsWith('image/'))
                  if (f) { e.preventDefault(); setPicture(f) }
                }}>
                <Text>What were you doing, and what happened? Support gets this with the page you are on.</Text>
                <Field label="What happened" required validationMessage={error || undefined}>
                  <Textarea rows={5} maxLength={5000} value={message} onChange={(_, d) => setMessage(d.value)}
                    placeholder="e.g. I pressed Post on the stock count and it said “Something went wrong”." />
                </Field>
                <Field label="Picture of the screen (optional)" hint="Press Win+Shift+S, then Ctrl+V here — or choose a file.">
                  <input type="file" accept="image/*" onChange={(e) => setPicture(e.target.files?.[0] ?? null)} />
                </Field>
                {picture && <Text size={200}>Picture added ✓ ({picture.name || 'pasted'})</Text>}
                {frame?.can_let_support_connect && (
                  <Checkbox checked={connect} onChange={(_, d) => setConnect(!!d.checked)}
                    label="Let SyncLytics support connect to the tills and computers until this problem is solved (free; you can withdraw it under Setup → Support access)" />
                )}
              </div>
            )}
          </DialogContent>
          <DialogActions>
            {done ? <Button appearance="primary" onClick={close}>Close</Button> : <>
              <Button onClick={close}>Cancel</Button>
              <Button appearance="primary" icon={<SendRegular />} disabled={busy || message.trim().length === 0} onClick={send}>{busy ? 'Sending…' : 'Send'}</Button>
            </>}
          </DialogActions>
        </DialogBody>
      </DialogSurface>
    </Dialog>
  )
}
