import type { ModulePages } from '../../moduleKit'
import { RepairPage } from './RepairPage'
import { RepairsPage } from './RepairsPage'
import { SerialPage } from './SerialPage'
import { SerialsPage } from './SerialsPage'

/** Electronics's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'ele-repairs': () => <RepairsPage />,
  'ele-repair': ({ id, onTitle }) => <RepairPage id={id ?? ''} onTitle={onTitle} />,
  'ele-serials': () => <SerialsPage />,
  'ele-serial': ({ id, onTitle }) => <SerialPage id={id ?? ''} onTitle={onTitle} />,
}
