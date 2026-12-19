import { Text } from '@fluentui/react-components'
import { useState } from 'react'
import { api, type LogArchive } from '../../api'
import { Ask } from '../../form/Ask'
import { TextField } from '../../form/Fields'
import { useProcStyles } from '../../pages/ProcurementParts'

export type ToArchive = LogArchive & { id: string; name: string; archive_blockers: string[]; what: 'accounts' | 'tiers' | 'deals' | 'schemes' }
const ABOUT = {
  accounts: ['They buy on these trade terms again.', 'New quotations no longer get trade terms. The customer, their orders and what they owe stay.'],
  tiers: ['Customers can be put on it again.', 'Customers can no longer be put on it. Past orders keep their prices.'],
  deals: ['New quotations get it again.', 'New quotations no longer get it. Past orders keep their prices.'],
  schemes: ['Rebates are worked out on it again.', 'No more rebates are worked out on it. Rebates already issued stay.'],
}

/** Archive (with the reason, or what must happen first) or restore a trade account, tier, deal or rebate scheme. */
export function ArchiveAsk({ row, onClose, onDone }: { row: ToArchive; onClose: () => void; onDone: (x: { message: string }) => void }) {
  const s = useProcStyles()
  const [why, setWhy] = useState('')
  const blocked = !row.archived && row.archive_blockers.length > 0
  const name = row.what === 'accounts' ? `the trade account of ${row.name}` : row.name
  return (
    <Ask title={`${row.archived ? 'Restore' : 'Archive'} ${name}?`} go={row.archived ? 'Restore' : 'Archive'} ready={!blocked && (row.archived || why.trim().length >= 3)} onClose={onClose}
      run={() => (row.what === 'schemes' ? api.rebateSchemeArchive(row.id, row.archived, why) : api.tradeArchive(row.what, row.id, row.archived, why)).then(onDone)}>
      <div className={s.one}>
        <Text>{blocked ? row.archive_blockers.join(' ') : ABOUT[row.what][row.archived ? 0 : 1]}</Text>
        {!row.archived && !blocked && <TextField label="Why" required maxLength={255} value={why} onChange={setWhy} />}
      </div>
    </Ask>
  )
}
