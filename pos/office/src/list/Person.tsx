import { makeStyles, tokens, Tooltip } from '@fluentui/react-components'
import { PersonEditRegular } from '@fluentui/react-icons'
import type { ReactNode } from 'react'

const useStyles = makeStyles({
  icon: { marginInlineStart: '4px', verticalAlign: 'middle', color: tokens.colorNeutralForeground3, fontSize: '14px', cursor: 'help' },
})

/** Today's name of each person on a row whose account was renamed since: field => name now (the server's `renamed`). */
export type Renamed = Record<string, string> | string[] | undefined

/** The name now for a field, when that person's account has been renamed since the record was made. */
export function renamedNow(row: unknown, field: string): string | undefined {
  const r = (row as { renamed?: Renamed } | null)?.renamed
  return r && !Array.isArray(r) ? r[field] : undefined
}

/**
 * The hint on a renamed person (restored 2026-12-03): records keep the name the person had then, and a small icon gives
 * today's name, so an account renamed several times never makes a record longer. People → Users → Name history lists
 * every rename.
 */
export function RenamedHint({ now }: { now?: string | null }) {
  const s = useStyles()
  if (!now) return null
  const text = `Account now named ${now}`
  return (
    <Tooltip content={text} relationship="description" withArrow>
      <PersonEditRegular className={s.icon} aria-label={text} role="img" tabIndex={0} onClick={(e) => e.stopPropagation()} />
    </Tooltip>
  )
}

/** A person's name as recorded, with the hint when the account has been renamed since. */
export function Person({ name, now, empty = '—' }: { name?: string | null; now?: string | null; empty?: ReactNode }) {
  if (!name) return <>{empty}</>
  return <>{name}<RenamedHint now={now} /></>
}
