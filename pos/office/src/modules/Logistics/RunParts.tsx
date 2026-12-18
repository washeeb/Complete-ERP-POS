import { Text } from '@fluentui/react-components'
import { useState } from 'react'
import { api, type LogRun } from '../../api'
import { Ask } from '../../form/Ask'
import { LongText, TextField } from '../../form/Fields'
import { useProcStyles } from '../../pages/ProcurementParts'

export type Money = { currency: string; exponent: number }

/** Count the rider's cash in. The server does not say what it expects, only that the count differs: whoever counts, counts. */
export function SettleAsk({ run, m, onClose, onDone }: { run: LogRun; m: Money; onClose: () => void; onDone: (message: string) => void }) {
  const s = useProcStyles()
  const [amount, setAmount] = useState('')
  const [note, setNote] = useState('')
  const minor = Math.round(Number(amount) * 10 ** m.exponent)
  return (
    <Ask title={`Cash from ${run.rider}`} go="Count in" ready={amount.trim() !== '' && Number.isFinite(minor) && minor >= 0} onClose={onClose}
      run={() => api.logRunAction(run.id, 'settle', { counted_minor: minor, note }).then((x) => onDone(x.message))}>
      <div className={s.one}>
        <Text>Run {run.number}: count the cash {run.rider} brought back and enter it.</Text>
        <TextField label={`Cash counted (${m.currency})`} required type="number" min={0} step="0.01" value={amount} onChange={setAmount} />
        <LongText label="Note" hint="Needed only when the count differs from what was collected; it then goes on the review list." maxLength={500} value={note} onChange={setNote} />
      </div>
    </Ask>
  )
}
