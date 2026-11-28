import { Button, makeStyles } from '@fluentui/react-components'
import { ArrowLeftRegular } from '@fluentui/react-icons'
import type { ReactNode } from 'react'

const useStyles = makeStyles({
  // Its own size at the start of the line, in a column, a row or a grid alike (owner 2026-11-28: it showed centred).
  link: { alignSelf: 'flex-start', justifySelf: 'start', width: 'fit-content', maxWidth: '100%', minWidth: 0, marginLeft: '-8px', flexShrink: 0 },
})

/** The way back at the top of a page ("← Stock adjustments"): one look and place on every page. */
export function BackLink({ onClick, children }: { onClick: () => void; children: ReactNode }) {
  const s = useStyles()
  return <Button appearance="transparent" icon={<ArrowLeftRegular />} className={s.link} onClick={onClick} data-back="">{children}</Button>
}
